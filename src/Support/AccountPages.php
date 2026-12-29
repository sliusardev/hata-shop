<?php

namespace HataShop\Support;

use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\Seo\PageMeta;
use Hata\Themes\ThemeViews;
use HataShop\Cart\Quote;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Customer;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Models\OrderItem;
use HataShop\Payment\OrderPayments;
use HataShop\Shop;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * The buyer's account: their orders (`/account`), an order by its number (`/account/1024`) and their details
 * (`/account/details`). The forms are `AccountController`'s.
 */
final class AccountPages extends PrivatePages
{
    private const int PER_PAGE = 20;

    public function __construct()
    {
        parent::__construct('shop-account');
    }

    protected function basesKey(): string
    {
        return 'account_bases';
    }

    /**
     * Null while the shop has no accounts, and in a language without an address for them; so are the other two.
     */
    public function ordersUrl(string $locale): ?string
    {
        return $this->address($locale);
    }

    public function orderUrl(Order $order, string $locale): ?string
    {
        return $this->address($locale, (string) $order->number);
    }

    public function detailsUrl(string $locale): ?string
    {
        return $this->address($locale, $this->details($locale));
    }

    /**
     * Before the session: only what the address looks like, so it tells nobody which orders there are.
     */
    public function lookup(string $locale, string $base, string $rest): ?PublicLookup
    {
        $known = $rest === '' || $rest === $this->details($locale) || preg_match('/^[1-9]\d{0,17}$/D', $rest) === 1;

        return $known && Hata::features()->active('customer-accounts') ? new PublicLookup($this, null, false, $rest === '' ? 'orders' : $rest) : null;
    }

    public function resolve(PublicLookup $lookup, string $locale, ?HataUser $viewer): PublicMatch
    {
        return PublicMatch::list($this, $lookup->list);
    }

    public function respond(PublicMatch $match, Request $request): Response
    {
        $user = $request->user();

        if (! $user instanceof HataUser) {
            return self::unshared(redirect()->guest(route('login')));
        }

        if (! $user->hasVerifiedEmail()) {
            return self::unshared(redirect()->guest(route('verification.notice')));
        }

        $page = (string) $match->list;

        return match (true) {
            $page === 'orders' => $this->orders($user),
            ctype_digit($page) => $this->order($user, (int) $page),
            default => $this->draw('details', $user, $this->detailsUrl(...), (string) __('hata-shop::shop.account.details'), [
                'customer' => Customer::of($user),
                'methods' => Shop::deliveryMethods()->enabled(),
            ]),
        };
    }

    private function orders(HataUser $user): Response
    {
        $orders = Order::query()->ofBuyer($user)->orderByDesc('id')->paginate(self::PER_PAGE);
        abort_if($orders->isEmpty() && $orders->currentPage() > 1, 404);

        $items = OrderItem::query()->whereIn('order_id', array_column($orders->items(), 'id'))->orderBy('id')->get(['id', 'order_id', 'variant_id', 'quantity'])->groupBy('order_id');
        $again = [];

        foreach ($orders as $order) {
            $order->setAttribute('pieces', (int) $items->get($order->id)?->sum('quantity'));
            $again[$order->id] = self::again($items->get($order->id) ?? []);
        }

        return $this->draw('orders', $user, $this->ordersUrl(...), (string) __('hata-shop::shop.account.orders'), [
            'orders' => $orders,
            'again' => $again,
            'askToConfirm' => ! $user->hasConfirmedEmail(),
        ]);
    }

    private function order(HataUser $user, int $number): Response
    {
        $order = Order::query()->ofBuyer($user)->where('number', $number)->with(['items.variant', 'events'])->firstOrFail();
        $products = Quote::sold(array_values(array_unique(array_filter($order->items->map(fn (OrderItem $item): ?string => $item->variant?->product_group)->all()))), app()->getLocale());
        [$pictures, $links] = [[], []];

        foreach ($order->items as $item) {
            [$product, $url] = $products[$item->variant->product_group ?? ''] ?? [null, null];

            if ($product !== null) {
                $pictures[$item->id] = $product->getRelationValue('publicImage');
                $links[$item->id] = "{$url}?variant={$item->variant_id}";
            }
        }

        return $this->draw('order', $user, fn (string $code): ?string => $this->orderUrl($order, $code), (string) __('hata-shop::shop.account.order', ['number' => $order->number]), [
            'order' => $order,
            'money' => app(OrderPayments::class)->forBuyer($order),
            'steps' => self::steps($order),
            'pictures' => $pictures,
            'links' => $links,
            'again' => self::again($order->items),
        ]);
    }

    /**
     * What the cart is to be given to order the same; nothing without the cart.
     *
     * @param  iterable<OrderItem>  $items
     * @return list<array{int, int}>
     */
    private static function again(iterable $items): array
    {
        $again = [];

        foreach (Shop::cartUrl() === null ? [] : $items as $item) {
            if ($item->variant_id !== null) {
                $again[] = [$item->variant_id, $item->quantity];
            }
        }

        return $again;
    }

    /**
     * The statuses the order went through and when. One taken back by the manager is no step.
     *
     * @return list<array{OrderStatus, Carbon}>
     */
    private static function steps(Order $order): array
    {
        $rank = fn (OrderStatus $status): int => (int) array_search($status, OrderStatus::cases(), true);
        $steps = $order->created_at === null ? [] : [[OrderStatus::New, $order->created_at]];

        foreach ($order->events as $event) {
            $to = $event->type === OrderEvent::STATUS ? OrderStatus::tryFrom((string) ($event->data['to'] ?? '')) : null;

            if ($to !== null && $event->created_at !== null) {
                $before = array_find($steps, fn (array $step): bool => $step[0] === $to);
                $steps = [...array_filter($steps, fn (array $step): bool => $rank($step[0]) < $rank($to)), $before ?? [$to, $event->created_at]];
            }
        }

        return $steps;
    }

    /**
     * @param  callable(string): ?string  $urlIn  the page's address in a language
     * @param  array<string, mixed>  $data
     */
    private function draw(string $page, HataUser $user, callable $urlIn, string $title, array $data): Response
    {
        $locale = app()->getLocale();
        app(ContentLocales::class)->useAlternates($this->alternatesIn($urlIn(...)));
        app(PageMeta::class)->setTitle("{$title} - ".site_name())->setNoindex();

        $views = app(ThemeViews::class);
        $own = "hata-shop::site.account.{$page}";

        return self::unshared($views->response($views->page("shop.account.{$page}", $own), $own, [
            'user' => $user,
            'ordersUrl' => $this->ordersUrl($locale),
            'detailsUrl' => $this->detailsUrl($locale),
            ...$data,
        ]));
    }

    private function details(string $locale): string
    {
        return (string) (config('hata-shop.account_segments')[$locale] ?? 'details');
    }

    private function address(string $locale, string $rest = ''): ?string
    {
        return Hata::features()->active('customer-accounts') ? $this->url($locale, $rest) : null;
    }
}
