<?php

namespace HataShop\Actions;

use Hata\Inbox\MaskedIp;
use HataShop\Cart\OrderRefused;
use HataShop\Cart\OrderRequest;
use HataShop\Cart\Quote;
use HataShop\Cart\QuoteLine;
use HataShop\Delivery\DeliveryMethod;
use HataShop\Enums\OrderStatus;
use HataShop\Events\OrderCorrected;
use HataShop\Events\OrderPlaced;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Payment\OnlineMethod;
use HataShop\Payment\OrderPayments;
use HataShop\Payment\PaymentMethod;
use HataShop\Payment\PaymentMoment;
use HataShop\Shop;
use HataShop\Support\OrderNumbers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores one order at the server's prices, whichever entrance it came by.
 */
final class PlaceOrder
{
    public function __construct(private readonly OrderNumbers $numbers, private readonly RememberBuyer $remember, private readonly OrderPayments $payments) {}

    /**
     * The numbers are locked first, so two sendings of one key wait for each other: the second finds the first's order
     * and returns it, whatever has changed since. Its contacts and delivery are taken while nobody works on the order: the
     * buyer who never saw the answer may have corrected the phone.
     *
     * @throws OrderRefused when nothing is stored
     */
    public function handle(OrderRequest $request): Order
    {
        $order = DB::transaction(function () use ($request): Order {
            $this->numbers->lock();

            $placed = Order::query()->where('idempotency_key', strtolower($request->key))->lockForUpdate()->first();

            return $placed === null ? $this->store($request) : $this->correct($placed, $request);
        }, attempts: 3);

        if ($order->wasRecentlyCreated) {
            rescue(fn () => $this->remember->handle($order));
            // before the announcement: the buyer's letter may lead to it
            rescue(fn () => $this->askForMoney($order));
            rescue(fn () => OrderPlaced::dispatch($order));
        } elseif ($order->wasChanged()) {
            if ($order->wasChanged('payment_method')) {
                rescue(fn () => $this->payments->sync($order));
                rescue(fn () => $this->askForMoney($order));
            }

            rescue(fn () => OrderCorrected::dispatch($order));
        }

        return $order;
    }

    /**
     * The order this key already made.
     */
    public function placed(string $key): ?Order
    {
        return Order::query()->where('idempotency_key', strtolower($key))->first();
    }

    /**
     * What a repeated sending says otherwise than the order: the new values by column. Empty once the order is in work.
     *
     * @return array<string, mixed>
     */
    public function corrections(Order $order, OrderRequest $request): array
    {
        if ($order->status !== OrderStatus::New || $order->buyerErased()) {
            return [];
        }

        // a repeat that names no method says nothing of it, and the one the order has stays valid, though the site may have
        // stopped offering it since
        $method = match ($request->deliveryMethod) {
            null, $order->delivery_method => Shop::deliveryMethods()->find((string) $order->delivery_method),
            default => $this->deliveryMethod($request->deliveryMethod),
        };
        $payment = match ($request->paymentMethod) {
            null, $order->payment_method => $order->payment_method,
            // money taken or reserved stays with the method that has it
            default => $this->payments->paid($order) + $this->payments->held($order) > 0 ? $order->payment_method : $this->paymentMethod($request->paymentMethod),
        };

        $said = self::contacts($request, $method, $payment);

        if ($request->deliveryMethod === null) {
            unset($said['delivery_method'], $said['delivery']);
        }

        return array_filter(
            $said,
            fn (mixed $value, string $column): bool => self::sorted($value) !== self::sorted($order->getAttribute($column)),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private function correct(Order $order, OrderRequest $request): Order
    {
        $corrections = $this->corrections($order, $request);

        if ($corrections !== []) {
            $before = $order->only(array_keys($corrections));
            // when to pay is fixed as the method is chosen, and is no part of what the buyer corrected
            $order->update([...$corrections, ...array_key_exists('payment_method', $corrections) ? ['payment_moment' => $this->moment($corrections['payment_method'])] : []]);
            $order->events()->create(['type' => OrderEvent::CORRECTED, 'data' => $before]);
        }

        return $order;
    }

    /**
     * The payment of an order to be paid as it is placed; one that looks like spam waits for a person.
     */
    private function askForMoney(Order $order): void
    {
        if (PaymentMoment::tryFrom((string) $order->payment_moment)?->isAtCheckout() && ! $order->looksLikeSpam()) {
            $this->payments->request($order);
        }
    }

    private function moment(?string $payment): ?string
    {
        $method = $payment === null ? null : Shop::paymentMethods()->find($payment);

        return $method instanceof OnlineMethod ? $method->when()->value : null;
    }

    /**
     * MySQL keeps the keys of a JSON column in an order of its own.
     */
    private static function sorted(mixed $value): mixed
    {
        if (is_array($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private static function contacts(OrderRequest $request, ?DeliveryMethod $method, ?string $payment): array
    {
        return [
            'name' => $request->name,
            'phone' => $request->phone,
            // compared with a buyer's own (`Order::scopeOfBuyer()`)
            'email' => $request->email === null ? null : Str::lower($request->email),
            'delivery_method' => $method?->key,
            'delivery' => $method === null ? null : array_filter(array_intersect_key($request->delivery, array_flip($method->fields())), filled(...)),
            'payment_method' => $payment,
            'comment' => $request->comment,
        ];
    }

    private function store(OrderRequest $request): Order
    {
        $quote = Quote::of($request->items, $request->locale);

        if ($quote->lines->isEmpty() || $quote->gone !== [] || $quote->total()->minor !== $request->seenTotal->minor) {
            throw new OrderRefused(OrderRefused::CHANGED, $quote);
        }

        $method = $this->deliveryMethod($request->deliveryMethod);
        $payment = $this->paymentMethod($request->paymentMethod);

        $order = Order::query()->create([
            'number' => $this->numbers->take(),
            'token' => strtolower((string) Str::ulid()),
            'idempotency_key' => strtolower($request->key),
            'status' => OrderStatus::New,
            'user_id' => $request->userId,
            'source' => $request->source,
            'is_suspect' => $request->suspect,
            'locale' => $request->locale,
            ...self::contacts($request, $method, $payment),
            'terms' => $request->terms,
            'terms_accepted_at' => $request->terms === null ? null : now(),
            'payment_moment' => $this->moment($payment),
            'currency' => Shop::currency(),
            'total' => $quote->total()->toDecimal(),
            'page_url' => $request->pageUrl,
            'ip' => MaskedIp::of($request->ip),
        ]);

        $order->items()->createMany($quote->lines->map(fn (QuoteLine $line): array => [
            'variant_id' => $line->variant->id,
            'title' => $line->title(),
            'variant_name' => $line->variantName(),
            'sku' => $line->variant->sku,
            'url' => $line->url(),
            'unit_price' => $line->price()->toDecimal(),
            'quantity' => $line->quantity,
            'total' => $line->total()->toDecimal(),
        ])->all());

        $order->events()->create(['type' => OrderEvent::PLACED]);

        return $order;
    }

    /**
     * Null only where the site offers no method at all.
     */
    private function deliveryMethod(?string $key): ?DeliveryMethod
    {
        $enabled = Shop::deliveryMethods()->enabled();

        if ($enabled === [] && $key === null) {
            return null;
        }

        return array_find($enabled, fn (DeliveryMethod $method): bool => $method->key === $key) ?? throw new OrderRefused(OrderRefused::DELIVERY);
    }

    /**
     * Null only where the site offers no method at all; the only one there is needs no naming.
     */
    private function paymentMethod(?string $key): ?string
    {
        $enabled = array_map(fn (PaymentMethod $method): string => $method->key, Shop::paymentMethods()->enabled());

        if ($key === null && count($enabled) < 2) {
            return $enabled[0] ?? null;
        }

        return in_array($key, $enabled, true) ? $key : throw new OrderRefused(OrderRefused::PAYMENT);
    }
}
