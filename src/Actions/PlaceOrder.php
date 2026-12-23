<?php

namespace HataShop\Actions;

use Hata\Inbox\MaskedIp;
use HataShop\Cart\OrderRefused;
use HataShop\Cart\OrderRequest;
use HataShop\Cart\Quote;
use HataShop\Cart\QuoteLine;
use HataShop\Delivery\DeliveryMethod;
use HataShop\Enums\OrderStatus;
use HataShop\Events\OrderPlaced;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Shop;
use HataShop\Support\OrderNumbers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores one order at the server's prices, whichever entrance it came by.
 */
final class PlaceOrder
{
    public function __construct(private readonly OrderNumbers $numbers) {}

    /**
     * The numbers are locked first, so two sendings of one key wait for each other: the second finds the first's order
     * and returns it, whatever has changed since.
     *
     * @throws OrderRefused when nothing is stored
     */
    public function handle(OrderRequest $request): Order
    {
        $order = DB::transaction(function () use ($request): Order {
            $this->numbers->lock();

            return $this->placed($request->key) ?? $this->store($request);
        }, attempts: 3);

        if ($order->wasRecentlyCreated) {
            rescue(fn () => OrderPlaced::dispatch($order));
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

    private function store(OrderRequest $request): Order
    {
        $quote = Quote::of($request->items, $request->locale);

        if ($quote->lines->isEmpty() || $quote->gone !== [] || $quote->total()->minor !== $request->seenTotal->minor) {
            throw new OrderRefused(OrderRefused::CHANGED, $quote);
        }

        $method = $this->deliveryMethod($request->deliveryMethod);

        $order = Order::query()->create([
            'number' => $this->numbers->take(),
            'token' => strtolower((string) Str::ulid()),
            'idempotency_key' => strtolower($request->key),
            'status' => OrderStatus::New,
            'source' => $request->source,
            'locale' => $request->locale,
            'name' => $request->name,
            'phone' => $request->phone,
            'email' => $request->email,
            'delivery_method' => $method?->key,
            'delivery' => $method === null ? null : array_filter(array_intersect_key($request->delivery, array_flip($method->fields())), filled(...)),
            'comment' => $request->comment,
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
}
