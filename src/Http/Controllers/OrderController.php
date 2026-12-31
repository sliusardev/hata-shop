<?php

namespace HataShop\Http\Controllers;

use Hata\Contracts\BotCheck;
use Hata\Hata;
use Hata\Inbox\Contacts;
use Hata\Inbox\MaskedIp;
use Hata\Security\SecurityEventType;
use Hata\Security\SecurityLog;
use HataShop\Actions\PlaceOrder;
use HataShop\Cart\CartItems;
use HataShop\Cart\InvalidCart;
use HataShop\Cart\OrderRefused;
use HataShop\Cart\OrderRequest;
use HataShop\Cart\QuoteAnswer;
use HataShop\Enums\OrderStatus;
use HataShop\Http\Middleware\KnowsBuyer;
use HataShop\Models\Order;
use HataShop\Payment\OrderPayments;
use HataShop\Payment\PaymentMoment;
use HataShop\Shop;
use HataShop\Support\Money;
use HataShop\Support\Phone;
use HataShop\Support\ShopEvents;
use HataShop\Support\ShopPages;
use HataShop\Support\Terms;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Takes an order from the checkout page or from "Buy now".
 */
class OrderController
{
    /**
     * Orders one visitor may place in ten minutes. An attempt that is refused does not count.
     */
    private const int LIMIT = 5;

    private const int LIMIT_SECONDS = 600;

    /**
     * Refusals by the check for robots that one visitor gets in the same ten minutes; further ones are not asked about.
     */
    private const int REFUSALS = 20;

    /**
     * The count of every visitor's orders together.
     */
    private const string EVERYONE = 'hata-shop-orders';

    public function __construct(private readonly PlaceOrder $place, private readonly RateLimiter $limiter, private readonly ShopPages $pages, private readonly OrderPayments $payments, private readonly BotCheck $botCheck, private readonly SecurityLog $log) {}

    public function __invoke(Request $request): JsonResponse
    {
        // no address for the thank-you page: nothing can be ordered in this language
        abort_if($this->pages->cartUrl(app()->getLocale()) === null, 404);

        $data = self::clean($request->json()->all());

        // an answer was lost on the way and the browser sends again: the order is made, whatever has changed since; only
        // the contacts and the delivery may still be corrected, until somebody works on it
        $key = $data['key'] ?? null;
        $placed = is_string($key) && Str::isUuid($key) ? $this->place->placed($key) : null;

        if ($placed !== null && $placed->status !== OrderStatus::New) {
            return $this->thanks($placed);
        }

        $source = ($data['source'] ?? null) === OrderRequest::QUICK ? OrderRequest::QUICK : OrderRequest::CART;
        abort_if($placed === null && Hata::features()->inactive($source === OrderRequest::QUICK ? 'quick-order' : 'cart'), 404);

        $visitor = 'hata-shop-orders:'.hash_hmac('sha256', MaskedIp::visitor($request->ip()), (string) config('app.key'));

        $limited = rescue(fn (): bool => $this->limiter->tooManyAttempts($visitor, self::LIMIT), false);

        if ($limited && $placed === null) {
            return $this->limited();
        }

        if ($placed === null && $this->full()) {
            return $this->limited('busy');
        }

        try {
            $wanted = $this->read($data, $source, $request, $placed);

            if ($limited) {
                return $this->place->corrections($placed, $wanted) === [] ? $this->thanks($placed) : $this->limited();
            }

            // after the fields, since an answer is good for one question; a repeat of a placed order was asked then, unless it
            // says something else, which the team is told of again
            if (($placed === null || $this->place->corrections($placed, $wanted) !== []) && Shop::asksBotCheck() && ($refused = $this->refuseRobot($request, $visitor)) !== null) {
                return $refused;
            }

            $order = $this->place->handle($wanted);
        } catch (ValidationException $exception) {
            return $this->invalid(array_map(fn (array $messages): string => (string) reset($messages), $exception->errors()));
        } catch (InvalidCart) {
            return $this->invalid(['items' => (string) __('hata-shop::shop.errors.items')]);
        } catch (OrderRefused $refused) {
            return $refused->quote === null
                ? $this->invalid(["{$refused->reason}_method" => (string) __("hata-shop::shop.errors.{$refused->reason}")])
                : response()->json(['error' => $refused->reason, 'message' => __('hata-shop::shop.errors.changed'), 'quote' => QuoteAnswer::of($refused->quote)], 409);
        }

        if ($order->wasRecentlyCreated || $order->wasChanged()) {
            rescue(fn () => $this->limiter->hit($visitor, self::LIMIT_SECONDS));
        }

        if ($order->wasRecentlyCreated) {
            rescue(fn () => $this->limiter->hit(self::EVERYONE, 60));
        }

        // to pay, else to the thank-you page, which leads there too
        $pay = PaymentMoment::tryFrom((string) $order->payment_moment)?->isAtCheckout() ? $this->payments->start($order) : null;

        return $pay === null ? $this->thanks($order) : $this->taken($order, $pay);
    }

    /**
     * The answer for who does not pass the check for robots, null for who does. Refusals are counted apart from orders,
     * so a buyer's own orders are not held by them, and a flood of them stops costing a question each.
     */
    private function refuseRobot(Request $request, string $visitor): ?JsonResponse
    {
        $refusals = "{$visitor}:bot";

        // counted before the question, so requests sent at once cannot all be asked about; given back to who passes
        if (rescue(fn (): int => $this->limiter->hit($refusals, self::LIMIT_SECONDS), 0) > self::REFUSALS) {
            return $this->limited();
        }

        if ($this->botCheck->passes($request)) {
            rescue(fn () => $this->limiter->decrement($refusals, self::LIMIT_SECONDS));

            return null;
        }

        $this->log->count(SecurityEventType::BotCheck, $request->ip());

        return $this->invalid(['_bot_check' => (string) __('hata-shop::shop.errors.bot_check')]);
    }

    /**
     * @param  Order|null  $placed  the order this key already made
     * @param  array<mixed>  $data
     * @param  OrderRequest::CART|OrderRequest::QUICK  $source
     *
     * @throws ValidationException|InvalidCart
     */
    private function read(array $data, string $source, Request $request, ?Order $placed): OrderRequest
    {
        $items = CartItems::read($data['items'] ?? null);
        $named = $data['delivery_method'] ?? null;
        // a repeat may keep the method its order has, though the site has stopped offering it
        $method = $named !== null && $named === $placed?->delivery_method
            ? Shop::deliveryMethods()->find($named)
            : array_find(Shop::deliveryMethods()->enabled(), fn ($method): bool => $method->key === $named);
        $phone = is_string($data['phone'] ?? null) ? Phone::normalize($data['phone']) : null;
        $lines = 'hata-shop::shop.errors.';

        $rules = [
            'key' => ['required', 'uuid'],
            'total' => ['required', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/D'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', fn (string $attribute, mixed $value, callable $fail) => $phone === null ? $fail(__("{$lines}phone_wrong")) : null],
            'email' => ['nullable', 'string', 'max:160', fn (string $attribute, mixed $value, callable $fail) => is_string($value) && Contacts::isEmail($value) ? null : $fail(__("{$lines}email"))],
            'comment' => ['nullable', 'string', 'max:2000'],
            'delivery' => ['nullable', 'array'],
            // a repeat of a placed order was asked then
            'accept' => $placed === null && Terms::needsTick(app()->getLocale()) ? ['accepted'] : ['nullable'],
        ];
        $links = Terms::links(app()->getLocale());

        foreach ($method?->rules() ?? [] as $field => $of) {
            $rules["delivery.{$field}"] = $of;
        }

        /** @var array{key: string, total: string, name: string, phone: string, email?: string|null, comment?: string|null} $valid */
        $valid = Validator::make($data, $rules, [
            'name.required' => __("{$lines}name"),
            'accept.accepted' => __("{$lines}accept"),
            'phone.required' => __("{$lines}phone"),
            'required' => __("{$lines}required"),
            'max' => __("{$lines}long"),
            'string' => __("{$lines}invalid"),
            'array' => __("{$lines}invalid"),
            'uuid' => __("{$lines}invalid"),
            'regex' => __("{$lines}invalid"),
        ])->validate();

        return new OrderRequest(
            key: $valid['key'],
            source: $source,
            locale: app()->getLocale(),
            items: $items,
            seenTotal: Money::fromDecimal($valid['total']),
            name: Str::squish($valid['name']),
            phone: (string) $phone,
            email: $valid['email'] ?? null,
            deliveryMethod: is_string($data['delivery_method'] ?? null) ? $data['delivery_method'] : null,
            delivery: array_filter((array) ($data['delivery'] ?? []), is_string(...)),
            comment: $valid['comment'] ?? null,
            pageUrl: self::pageUrl($request),
            ip: $request->ip(),
            paymentMethod: is_string($data['payment_method'] ?? null) ? $data['payment_method'] : null,
            // a browser's autofill may fill it in too, so the order is kept and marked, never dropped
            suspect: filled($data['_gotcha'] ?? null),
            userId: KnowsBuyer::user($request)?->getKey(),
            terms: array_filter($links) === [] || ! (($data['terms_shown'] ?? false) || ($data['accept'] ?? false)) ? null : [...$links, 'tick' => Terms::needsTick(app()->getLocale())],
        );
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function invalid(array $errors): JsonResponse
    {
        return response()->json(['error' => 'invalid', 'errors' => $errors], 422);
    }

    /**
     * Whether the whole site has taken all the new orders of this minute. Buyers are turned away then, so the shop is told:
     * once a minute, in the log.
     */
    private function full(): bool
    {
        $ceiling = (int) config('hata-shop.max_orders_per_minute');

        if ($ceiling < 1 || ! rescue(fn (): bool => $this->limiter->tooManyAttempts(self::EVERYONE, $ceiling), false)) {
            return false;
        }

        rescue(fn () => $this->limiter->attempt('hata-shop-full', 1, fn () => Log::warning("Orders are refused: the site has taken {$ceiling} in a minute (hata-shop.max_orders_per_minute).")));

        return true;
    }

    /**
     * @param  'limit'|'busy'  $why
     */
    private function limited(string $why = 'limit'): JsonResponse
    {
        return response()->json(['error' => 'limit', 'message' => __("hata-shop::shop.errors.{$why}")], 429);
    }

    private function thanks(Order $order): JsonResponse
    {
        return $this->taken($order, $this->pages->thanksUrl($order->token, app()->getLocale()));
    }

    /**
     * Where the browser goes, and what was bought for the trackers to be told of.
     */
    private function taken(Order $order, string $url): JsonResponse
    {
        return response()->json(['ok' => true, 'url' => $url, 'purchase' => ShopEvents::purchase($order)], 201);
    }

    /**
     * Without the control characters no field has (PostgreSQL stores no zero byte), a line break aside; empty text is
     * none.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function clean(array $data): array
    {
        return array_map(fn (mixed $value): mixed => match (true) {
            is_array($value) => self::clean($value),
            is_string($value) => trim((string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', str_replace("\r\n", "\n", $value))) ?: ($value === '0' ? '0' : null),
            default => $value,
        }, $data);
    }

    /**
     * The page of this site the order was made on, without its query.
     */
    private static function pageUrl(Request $request): ?string
    {
        $referer = (string) $request->headers->get('Referer');

        return parse_url($referer, PHP_URL_HOST) === $request->getHost() && mb_check_encoding($referer, 'UTF-8') ? Str::limit(strtok($referer, '?#') ?: '', 2048, '') : null;
    }
}
