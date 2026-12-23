<?php

use HataShop\Actions\PlaceOrder;
use HataShop\Cart\OrderRefused;
use HataShop\Cart\OrderRequest;
use HataShop\Enums\OrderStatus;
use HataShop\Events\OrderPlaced;
use HataShop\Models\Order;
use HataShop\Models\Variant;
use HataShop\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * @param  array<string, mixed>  $changes
 */
function orderOf(Variant $variant, int $quantity = 1, array $changes = []): OrderRequest
{
    return new OrderRequest(...[
        'key' => (string) Str::uuid(),
        'source' => OrderRequest::CART,
        'locale' => 'en',
        'items' => [['id' => $variant->id, 'qty' => $quantity]],
        'seenTotal' => $variant->price()->times($quantity),
        'name' => 'Ann Buyer',
        'phone' => '+380671234567',
        'deliveryMethod' => 'nova-poshta',
        ...$changes,
    ]);
}

function place(OrderRequest $request): Order
{
    return app(PlaceOrder::class)->handle($request);
}

function refusal(OrderRequest $request): OrderRefused
{
    try {
        place($request);
    } catch (OrderRefused $refused) {
        return $refused;
    }

    throw new LogicException('The order was not refused.');
}

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->product = product('Oats', category('Food'), [], [['price' => '120.50', 'units' => 10, 'sku' => 'OAT-10']]);
    $this->variant = $this->product->variants[0];
});

it('stores the order with a snapshot of its goods', function () {
    $order = place(orderOf($this->variant, 2, [
        'delivery' => ['city' => 'Kyiv', 'branch' => null, 'admin' => 'x'],
        'comment' => 'Ring twice',
        'ip' => '203.0.113.77',
    ]));

    $this->product->update(['title' => 'Renamed']);
    $this->variant->delete();
    $order = $order->fresh(['items', 'events']);

    expect($order->only(['number', 'name', 'phone', 'total', 'currency', 'delivery_method', 'delivery', 'comment', 'ip']))->toBe([
        'number' => 1, 'name' => 'Ann Buyer', 'phone' => '+380671234567', 'total' => '241.00', 'currency' => 'UAH',
        'delivery_method' => 'nova-poshta', 'delivery' => ['city' => 'Kyiv'], 'comment' => 'Ring twice', 'ip' => '203.0.113.0',
    ])
        ->and($order->status)->toBe(OrderStatus::New)
        ->and($order->token)->toMatch('/^[0-9a-z]{26}$/')
        ->and($order->events->pluck('type')->all())->toBe(['placed'])
        ->and($order->items)->toHaveCount(1)
        ->and($order->items[0]->only(['variant_id', 'title', 'variant_name', 'sku', 'unit_price', 'quantity', 'total']))->toBe([
            'variant_id' => null, 'title' => 'Oats', 'variant_name' => 'Box of 10 packs', 'sku' => 'OAT-10',
            'unit_price' => '120.50', 'quantity' => 2, 'total' => '241.00',
        ]);
});

it('stores the largest order there can be', function () {
    $this->variant->update(['price' => '9999999999.99']);

    expect(place(orderOf($this->variant->fresh(), 999))->fresh()->total)->toBe('9989999999990.01');
})->skip(fn (): bool => DB::getDriverName() === 'sqlite', 'SQLite keeps a decimal as a float of 15 digits.');

it('refuses a total that is not the current one, with a new quote', function () {
    $refused = refusal(orderOf($this->variant, 2, ['seenTotal' => new Money(100)]));

    expect($refused->reason)->toBe('changed')
        ->and($refused->quote->total()->toDecimal())->toBe('241.00')
        ->and(Order::query()->count())->toBe(0);
});

it('refuses an order with something no longer sold, or with nothing', function () {
    $partly = orderOf($this->variant, 1, ['items' => [['id' => $this->variant->id, 'qty' => 1], ['id' => 999999, 'qty' => 1]]]);

    expect(refusal($partly)->quote->gone)->toBe([999999])
        ->and(refusal(orderOf($this->variant, 1, ['items' => [], 'seenTotal' => new Money(0)]))->reason)->toBe('changed')
        ->and(Order::query()->count())->toBe(0);
});

it('makes one order of a repeated key, whatever changed since', function () {
    Event::fake([OrderPlaced::class]);
    $request = orderOf($this->variant);
    $first = place($request);

    $this->variant->update(['price' => '500']);
    expect(place($request)->id)->toBe($first->id);

    $this->variant->update(['is_active' => false]);
    expect(place($request)->id)->toBe($first->id)
        ->and(Order::query()->count())->toBe(1);

    Event::assertDispatchedTimes(OrderPlaced::class, 1);
});

it('numbers orders without gaps', function () {
    $request = orderOf($this->variant);
    $numbers = [place($request)->number];
    refusal(orderOf($this->variant, 1, ['seenTotal' => new Money(1)]));
    refusal(orderOf($this->variant, 1, ['deliveryMethod' => 'pigeon']));
    place($request);
    $numbers[] = place(orderOf($this->variant))->number;

    expect($numbers)->toBe([1, 2]);
});

it('keeps the order when a listener fails', function () {
    Event::listen(OrderPlaced::class, fn () => throw new RuntimeException('The mail server is down.'));

    expect(place(orderOf($this->variant))->number)->toBe(1)
        ->and(Order::query()->withCount('events')->sole()->events_count)->toBe(1);
});

it('refuses a delivery method that is not offered', function () {
    expect(refusal(orderOf($this->variant, 1, ['deliveryMethod' => 'pigeon']))->reason)->toBe('delivery')
        ->and(refusal(orderOf($this->variant, 1, ['deliveryMethod' => null]))->reason)->toBe('delivery');

    config(['hata-shop.delivery' => ['ukrposhta']]);
    expect(refusal(orderOf($this->variant))->reason)->toBe('delivery');

    config(['hata-shop.delivery' => []]);
    expect(place(orderOf($this->variant, 1, ['deliveryMethod' => null]))->delivery_method)->toBeNull();
});
