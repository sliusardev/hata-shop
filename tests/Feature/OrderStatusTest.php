<?php

use App\Models\User;
use HataShop\Actions\ChangeOrderStatus;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use Illuminate\Support\Str;

beforeEach(fn () => useLanguages('en', 'uk'));

function changeStatus(Order $order, OrderStatus $to, ?int $userId = null): bool
{
    return app(ChangeOrderStatus::class)->handle($order, $to, $userId);
}

it('changes the status and records from, to and who', function () {
    $user = User::factory()->create();
    $order = placedOrder();

    expect(changeStatus($order, OrderStatus::Confirmed, $user->id))->toBeTrue()
        ->and($order->status)->toBe(OrderStatus::Confirmed)
        ->and($order->fresh()->status)->toBe(OrderStatus::Confirmed);

    $event = $order->events()->where('type', OrderEvent::STATUS)->sole();
    expect($event->data)->toEqual(['from' => 'new', 'to' => 'confirmed'])->and($event->user_id)->toBe($user->id);
});

it('records nothing for the status the order already has', function () {
    $order = placedOrder();

    expect(changeStatus($order, OrderStatus::New))->toBeFalse()
        ->and($order->events()->where('type', OrderEvent::STATUS)->count())->toBe(0);
});

it('starts from what is stored, not from what the caller holds', function () {
    $order = placedOrder();
    $stale = Order::query()->findOrFail($order->id);

    changeStatus($order, OrderStatus::Cancelled);
    changeStatus($stale, OrderStatus::Confirmed);

    expect($order->events()->where('type', OrderEvent::STATUS)->get()->last()->data)->toEqual(['from' => 'cancelled', 'to' => 'confirmed']);
});

it('offers the next step', function (OrderStatus $from, ?OrderStatus $next) {
    expect($from->next())->toBe($next);
})->with([
    [OrderStatus::New, OrderStatus::Confirmed],
    [OrderStatus::Confirmed, OrderStatus::Shipped],
    [OrderStatus::Shipped, OrderStatus::Completed],
    [OrderStatus::Completed, null],
    [OrderStatus::Cancelled, null],
]);

it('does not correct an order that was confirmed meanwhile', function () {
    $key = (string) Str::uuid();
    $order = placedOrder(['key' => $key]);
    changeStatus($order, OrderStatus::Confirmed);

    placedOrder(['key' => $key, 'phone' => '+380509998877']);

    expect($order->fresh()->phone)->toBe('+380671234567');
});

it('takes a step only from the status it was offered in', function () {
    $order = placedOrder();
    $stale = Order::query()->findOrFail($order->id);
    changeStatus($order, OrderStatus::Cancelled);

    expect(app(ChangeOrderStatus::class)->handle($stale, OrderStatus::Confirmed, expected: OrderStatus::New))->toBeFalse()
        ->and($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->events()->where('type', OrderEvent::STATUS)->count())->toBe(1);
});
