<?php

use App\Models\User;
use HataShop\Enums\OrderStatus;
use HataShop\Exports\OrderExporter;
use HataShop\Models\Order;
use HataShop\Widgets\LatestOrdersWidget;
use HataShop\Widgets\OrdersChartWidget;
use HataShop\Widgets\OrderStatsWidget;
use Livewire\Livewire;

beforeEach(function () {
    useLanguages('en', 'uk');
});

it('has a permission of its own for the export', function () {
    $list = fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'shop-orders']);

    shopUser(['view']);
    $list()->assertActionHidden('export');

    shopUser(['view', 'export']);
    $list()->assertActionVisible('export')->callAction('export', ['format' => 'csv', 'columns' => ['number', 'goods']])->assertHasNoErrors();
});

it('writes an order as a row with its goods', function () {
    $order = placedOrder(['email' => 'ann@example.com']);
    $query = OrderExporter::modifyQuery(Order::query());
    $row = [];

    foreach (OrderExporter::getColumns() as $column) {
        $row[$column->name] = $column->valueFor($query->firstOrFail());
    }

    expect($row['number'])->toBe($order->number)
        ->and($row['goods'])->toBe('Crackers × 2')
        ->and($row['total'])->toBe(240.0)
        ->and($row['delivery'])->toBe('Nova Poshta: Kyiv, 4')
        ->and($row['phone'])->toBe('+380671234567');
});

it('counts what waits and what the month brought, cancelled orders aside', function () {
    $this->travelTo('2026-12-15 12:00');
    shopUser(['view']);
    placedOrder();
    placedOrder()->update(['status' => OrderStatus::Cancelled]);
    $old = placedOrder();
    $old->forceFill(['created_at' => now()->subMonths(2)])->save();

    // two wait, one of them of October; the month has one that is not cancelled
    Livewire::test(OrderStatsWidget::class)->assertSeeInOrder(['New orders', '2', 'Orders this month', '1', 'Sales this month', '240']);
});

it('draws thirty days in the site\'s timezone', function () {
    $this->travelTo('2026-12-15 12:00');
    config(['hata.panel.timezone' => 'Europe/Kyiv']);
    shopUser(['view']);
    // half past midnight in Kyiv is the 15th there
    placedOrder()->forceFill(['created_at' => '2026-12-14 22:30:00'])->save();

    $data = (fn (): array => $this->getData())->call(new OrdersChartWidget);

    expect($data['labels'])->toHaveCount(30)->and(end($data['labels']))->toBe('15 Dec')
        ->and(end($data['datasets'][0]['data']))->toBe(1);
});

it('lists the newest orders, and only for who may see orders', function () {
    shopUser(['view']);
    $order = placedOrder();

    Livewire::test(LatestOrdersWidget::class)->assertSee("№ {$order->number}")->assertSee('Ann Buyer');

    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    expect(LatestOrdersWidget::canView())->toBeFalse()
        ->and(OrderStatsWidget::canView())->toBeFalse()
        ->and(OrdersChartWidget::canView())->toBeFalse();
});

it('narrows the list by delivery, payment, payment state and source', function () {
    shopUser(['view']);

    expect(array_map(fn ($filter) => $filter->name ?? null, shopResource('shop-orders')->filters()))->toHaveCount(5);
    $this->get(shopResource('shop-orders')->getUrl())->assertOk()->assertSee('Payment');
});

it('sums the month in the shop\'s currency alone', function () {
    shopUser(['view']);
    placedOrder();
    config(['hata-shop.currency' => 'EUR']);
    placedOrder();

    Livewire::test(OrderStatsWidget::class)->assertSee('€240')->assertDontSee('€480');
});

it('can name the currency of each order in the export', function () {
    $column = collect(OrderExporter::getColumns())->first(fn ($column): bool => $column->name === 'currency');

    expect($column)->not->toBeNull()->and($column->isEnabledByDefault())->toBeFalse();
});
