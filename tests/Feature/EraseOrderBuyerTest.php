<?php

use App\Models\User;
use Hata\Models\ChannelDelivery;
use Hata\Support\Permissions\PermissionRegistry;
use HataShop\Actions\EraseOrderBuyer;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(fn () => useLanguages('en', 'uk'));

function closedOrder(): Order
{
    $order = placedOrder(['email' => 'ann@example.com', 'ip' => '203.0.113.7', 'pageUrl' => 'https://shop.test/cart']);
    $order->events()->create(['type' => OrderEvent::CORRECTED, 'data' => ['name' => 'Ann Older', 'phone' => '+380671110000']]);
    $order->update(['status' => OrderStatus::Completed, 'manager_note' => 'Ann asks to call late']);
    ChannelDelivery::query()->forceCreate(['subject_type' => $order->getMorphClass(), 'subject_id' => $order->id, 'type' => 'email', 'target' => 'ann@example.com', 'status' => 'sent']);

    return $order;
}

it('erases who the buyer is and keeps what was sold', function () {
    $user = shopUser(['view']);
    $order = closedOrder();

    expect(app(EraseOrderBuyer::class)->handle($order, $user->id))->toBeTrue();

    $kept = json_encode([DB::table('shop_orders')->get(), DB::table('shop_order_events')->get(), DB::table('channel_deliveries')->get()]);
    expect(strtolower((string) $kept))->not->toContain('ann')->not->toContain('38067')->not->toContain('kyiv')->not->toContain('203.0.113')->not->toContain('call after')
        ->and($order->fresh()->only(['email', 'delivery', 'comment', 'manager_note', 'ip', 'page_url']))->each->toBeNull()
        ->and($order->fresh()->total)->toBe('240.00')
        ->and($order->items()->count())->toBe(1)
        ->and(json_encode($order->items->toArray()))->not->toContain('idempotency_key')
        ->and($order->events()->get()->last()->only(['type', 'user_id']))->toBe(['type' => 'erased', 'user_id' => $user->id]);
});

it('leaves an order in work alone, and one already erased', function () {
    $order = closedOrder();
    $order->update(['status' => OrderStatus::Shipped]);
    expect(app(EraseOrderBuyer::class)->handle($order, null))->toBeFalse()->and($order->fresh()->name)->toBe('Ann Buyer');

    $order->update(['status' => OrderStatus::Cancelled]);
    expect(app(EraseOrderBuyer::class)->handle($order, null))->toBeTrue()
        ->and(app(EraseOrderBuyer::class)->handle($order, null))->toBeFalse()
        ->and($order->events()->where('type', 'erased')->count())->toBe(1);
});

it('takes no contacts back from a repeated sending', function () {
    $order = closedOrder();
    app(EraseOrderBuyer::class)->handle($order, null);
    $order->update(['status' => OrderStatus::New]);

    placedOrder(['key' => $order->idempotency_key]);

    expect($order->fresh()->name)->not->toBe('Ann Buyer')->and(Order::query()->count())->toBe(1);
});

it('is offered on a closed order to who has the permission', function () {
    expect(app(PermissionRegistry::class)->all())->toContain('shop-order-buyers.erase');
    shopUser(['view']);
    $order = closedOrder();
    $page = fn () => Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-orders', 'record' => $order->id]);

    $page()->assertDontSee(__('hata-shop::orders.actions.erase'));
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'shop-orders.view', 'shop-order-buyers.erase'])->create());
    $page()->assertSee(__('hata-shop::orders.actions.erase'))
        ->callAction('erase')
        ->assertDispatched('hata-relations-refresh')
        ->assertSee(__('hata-shop::orders.history.erased'))->assertDontSee('Ann Buyer')->assertDontSeeHtml('href="tel:');

    expect($order->fresh()->name)->not->toBe('Ann Buyer');
});
