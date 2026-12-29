<?php

use Hata\Models\ChannelDelivery;
use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Support\Settings\SiteSettings;
use HataShop\Exports\OrderExporter;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    useLanguages('en', 'uk');
    Mail::fake();
    $this->withoutDefer();
    $this->key = 'online-'.PaymentGateway::factory()->create()->id;
    app(SiteSettings::class)->put(['shop_payment' => [$this->key, 'card']]);
});

/**
 * @param  array<string, mixed>  $money  of the order's payment; empty leaves it unpaid
 * @param  array<string, mixed>  $changes
 */
function orderWith(array $money = [], array $changes = []): Order
{
    $order = placedOrder(['paymentMethod' => 'online-'.PaymentGateway::query()->value('id'), 'email' => 'ann@example.com', ...$changes]);

    if ($money !== []) {
        $order->payments()->update($money);
    }

    return $order;
}

function adminCard(Order $order)
{
    return Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-orders', 'record' => $order->id]);
}

function adminList()
{
    return Livewire::test('hata::admin.resources.index', ['resource' => 'shop-orders']);
}

it('shows where the money stands on the card, with the link to copy', function () {
    shopUser(['view']);
    $order = orderWith(['captured_amount' => 10000]);

    adminCard($order)->assertSee('Partly paid')->assertSee('100')->assertSee('140')->assertSee(hata_payment_url(Payment::query()->sole()));
});

it('shows no payment block for an order paid another way', function () {
    shopUser(['view']);

    adminCard(placedOrder(['paymentMethod' => 'card']))->assertDontSee('data-test="order-money"', false);
});

it('sends the payment link a press at a time, to who may change orders', function () {
    shopUser(['view']);
    $order = orderWith();
    adminCard($order)->assertActionHidden('paymentLink');

    auth()->user()->givePermissionTo(Permission::findOrCreate('shop-order-changes.edit'));
    adminCard($order)->assertActionVisible('paymentLink')->callAction('paymentLink');

    expect($order->events()->where('type', OrderEvent::PAYMENT_LINK)->count())->toBe(1)
        ->and(ChannelDelivery::query()->count())->toBe(1);

    adminCard($order)->callAction('paymentLink');

    expect(ChannelDelivery::query()->count())->toBe(2)->and(Payment::query()->count())->toBe(1);
});

it('offers no link for a paid order, a cancelled one or one paid another way', function (Closure $make) {
    shopUser();
    auth()->user()->givePermissionTo(Permission::findOrCreate('shop-order-changes.edit'));

    adminCard($make())->assertActionHidden('paymentLink');
})->with([
    'paid' => [fn () => orderWith(['captured_amount' => 24000])],
    'cancelled' => [fn () => tap(orderWith(), fn (Order $order) => $order->update(['status' => 'cancelled']))],
    'another way' => [fn () => placedOrder(['paymentMethod' => 'card'])],
]);

it('picks the orders of each payment filter', function () {
    shopUser(['view']);
    $numbers = fn (array $orders): array => array_map(fn (Order $order): int => $order->number, $orders);
    $waiting = orderWith(changes: ['name' => 'Waiting Buyer']);
    $part = orderWith(['captured_amount' => 100], ['name' => 'Part Buyer']);
    $paid = orderWith(['captured_amount' => 24000], ['name' => 'Paid Buyer']);
    orderWith(['captured_amount' => 24000, 'refunded_amount' => 24000], ['name' => 'Refunded Buyer']);
    $flagged = orderWith(['captured_amount' => 24000, 'flag' => 'mismatch'], ['name' => 'Flagged Buyer']);
    tap(orderWith(changes: ['name' => 'Cancelled Buyer']), fn (Order $order) => $order->update(['status' => 'cancelled']));
    placedOrder(['paymentMethod' => 'card', 'name' => 'Card Buyer']);

    $shown = function (string $value): array {
        $list = adminList()->set('filters.payment_state', $value);

        return array_values(array_filter(['Waiting', 'Part', 'Paid', 'Refunded', 'Flagged', 'Cancelled', 'Card'],
            fn (string $name): bool => str_contains($list->html(), "{$name} Buyer")));
    };

    expect($shown('awaiting'))->toBe(['Waiting', 'Part'])
        ->and($shown('paid'))->toBe(['Paid'])
        ->and($shown('check'))->toBe(['Flagged']);
});

it('costs the list the same however many orders there are', function () {
    shopUser(['view']);
    orderWith();
    adminList();
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        adminList()->assertSee('Ann Buyer');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $one = $count();

    foreach (range(1, 5) as $i) {
        orderWith(['captured_amount' => 100]);
    }

    expect($count())->toBe($one);
});

it('exports the payment\'s state and what was paid, off at the start', function () {
    $order = orderWith(['captured_amount' => 10000]);
    $columns = collect(OrderExporter::getColumns())->keyBy('name');
    $record = OrderExporter::modifyQuery(Order::query())->findOrFail($order->id);

    expect($columns['payment_state']->valueFor($record))->toBe('Partly paid')
        ->and($columns['paid']->valueFor($record))->toBe(100.0)
        ->and($columns['payment_state']->isEnabledByDefault())->toBeFalse()
        ->and($columns['paid']->isEnabledByDefault())->toBeFalse();
});
