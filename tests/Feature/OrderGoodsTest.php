<?php

use Hata\Models\ChannelDelivery;
use HataShop\Actions\ChangeOrderGoods;
use HataShop\Enums\OrderStatus;
use HataShop\Events\OrderCorrected;
use HataShop\Events\OrderPlaced;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Models\Variant;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => useLanguages('en', 'uk'));

/**
 * @param  list<array{item: string|int, qty: mixed}>  $rows
 */
function changeGoods(Order $order, array $rows, ?string $expected = null, ?int $userId = null): bool
{
    $action = app(ChangeOrderGoods::class);

    return $action->handle($order, $rows, $userId, $expected ?? $action->fingerprint($order));
}

/** @return array{item: string, qty: int} */
function goodsRow(Variant|string $item, int $qty = 1): array
{
    return ['item' => $item instanceof Variant ? (string) $item->id : $item, 'qty' => $qty];
}

/** A second thing on sale, at 50. */
function wafers(array $variant = []): Variant
{
    return product('Wafers', category('Sweets'), variants: [['price' => '50', 'sku' => 'WF-1', ...$variant]])->variants()->firstOrFail();
}

/** @return list<array{string, int, string, string}> */
function goodsOf(Order $order): array
{
    return $order->items()->get()->map(fn ($item): array => [$item->title, $item->quantity, $item->unit_price, $item->total])->all();
}

it('keeps the price a line was sold at, whatever its quantity, and gives a new one today\'s', function () {
    $order = placedOrder();
    $crackers = Variant::query()->firstOrFail();
    $crackers->update(['price' => '999']);
    $wafers = wafers();
    $user = shopUser();

    expect(app(ChangeOrderGoods::class)->rows($order))->toBe([['item' => (string) $crackers->id, 'qty' => 2]])
        ->and(changeGoods($order, [goodsRow($crackers, 3), goodsRow($wafers, 2)], userId: $user->id))->toBeTrue()
        ->and(goodsOf($order))->toBe([['Crackers', 3, '120.00', '360.00'], ['Wafers', 2, '50.00', '100.00']])
        ->and($order->total)->toBe('460.00');

    $event = $order->events()->where('type', OrderEvent::GOODS)->sole();

    expect($event->user_id)->toBe($user->id)
        ->and($event->data['total'])->toBe('240.00')
        ->and($event->data['new_total'])->toBe('460.00')
        ->and($event->data['lines'][0])->toMatchArray(['title' => 'Crackers', 'quantity' => 2, 'unit_price' => '120.00']);
});

it('makes one line of a variant named twice, and removes a line that is not named', function () {
    $order = placedOrder();
    $wafers = wafers();

    expect(changeGoods($order, [goodsRow($wafers, 1), goodsRow($wafers, 4)]))->toBeTrue()
        ->and(goodsOf($order))->toBe([['Wafers', 5, '50.00', '250.00']])
        ->and($order->total)->toBe('250.00');
});

it('names a new line in the order\'s language', function () {
    $order = placedOrder(['locale' => 'uk']);
    $wafers = wafers(['units' => 25]);

    changeGoods($order, [...app(ChangeOrderGoods::class)->rows($order), goodsRow($wafers)]);

    expect($order->items()->get()->last()->variant_name)->toBe(trans_choice('hata-shop::shop.box', 25, [], 'uk'));
});

it('keeps a line whose variant was switched off or deleted, and lets it be recounted', function () {
    $order = placedOrder();
    $crackers = Variant::query()->firstOrFail();
    $crackers->update(['is_active' => false]);

    expect(changeGoods($order, [goodsRow($crackers, 5)]))->toBeTrue()->and($order->total)->toBe('600.00');

    $crackers->delete();
    $line = 'line:'.$order->items()->firstOrFail()->id;

    expect(app(ChangeOrderGoods::class)->rows($order->refresh()))->toBe([['item' => $line, 'qty' => 5]])
        ->and(changeGoods($order, [goodsRow($line, 2)]))->toBeTrue()
        ->and(goodsOf($order))->toBe([['Crackers', 2, '120.00', '240.00']]);
});

it('writes nothing for another status, a stale dialog or unchanged goods', function () {
    $order = placedOrder();
    $action = app(ChangeOrderGoods::class);
    $rows = $action->rows($order);
    $seen = $action->fingerprint($order);
    $wafers = wafers();

    expect(changeGoods($order, $rows))->toBeTrue();

    $order->items()->firstOrFail()->update(['quantity' => 7]);
    expect(changeGoods($order, [goodsRow($wafers)], $seen))->toBeFalse();

    $order->update(['status' => OrderStatus::Shipped]);
    expect(changeGoods($order, [goodsRow($wafers)]))->toBeFalse()
        ->and($order->items()->count())->toBe(1)
        ->and($order->events()->where('type', OrderEvent::GOODS)->count())->toBe(0);
});

it('changes a confirmed order and tells nobody', function () {
    $order = placedOrder();
    $order->update(['status' => OrderStatus::Confirmed]);
    Event::fake([OrderPlaced::class, OrderCorrected::class]);
    $deliveries = ChannelDelivery::query()->count();

    expect(changeGoods($order, [goodsRow(wafers())]))->toBeTrue();

    Event::assertNothingDispatched();
    expect(ChannelDelivery::query()->count())->toBe($deliveries);
});

it('refuses rows that make no order, and writes nothing', function (Closure $rows, string $message) {
    $order = placedOrder();

    try {
        changeGoods($order, $rows(wafers()));
        $this->fail('nothing was refused');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('lines')
            ->and($exception->errors()['lines'][0])->toBe(__("hata-shop::orders.goods.errors.{$message}"));
    }

    expect($order->refresh()->total)->toBe('240.00')->and($order->items()->count())->toBe(1);
})->with([
    'no rows' => [fn (Variant $v): array => [], 'empty'],
    'an empty quantity' => [fn (Variant $v): array => [['item' => (string) $v->id, 'qty' => '']], 'quantity'],
    'a part of one' => [fn (Variant $v): array => [['item' => (string) $v->id, 'qty' => '1.5']], 'quantity'],
    'none of one' => [fn (Variant $v): array => [['item' => (string) $v->id, 'qty' => 0]], 'quantity'],
    'over 999 in two rows' => [fn (Variant $v): array => [goodsRow($v, 999), goodsRow($v, 1)], 'quantity'],
    'a variant that is not sold' => [function (Variant $v): array {
        $v->update(['is_active' => false]);

        return [goodsRow($v)];
    }, 'gone'],
    'a line of another order' => [fn (Variant $v): array => [goodsRow('line:999999')], 'gone'],
]);
