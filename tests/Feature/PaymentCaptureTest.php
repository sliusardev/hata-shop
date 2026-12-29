<?php

use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\Notice;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentMode;
use Hata\Payments\PaymentOperation;
use Hata\Payments\PaymentState;
use HataShop\Actions\ChangeOrderGoods;
use HataShop\Actions\ChangeOrderStatus;
use HataShop\Actions\MoveOrder;
use HataShop\Actions\SendPaymentLink;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Payment\OrderPayments;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\FakeHoldProvider;

beforeEach(function () {
    useLanguages('en', 'uk');
    Mail::fake();
    $this->withoutDefer();
    Hata::payments()->add(FakeHoldProvider::class);
    FakeHoldProvider::reset();
    $this->gateway = PaymentGateway::factory()->create(['type' => 'fake-hold']);
});

/**
 * @return array{bool, string|null}
 */
function moveFrom(Order $order, OrderStatus $to, ?OrderStatus $expected = null): array
{
    return app(MoveOrder::class)->handle($order, $to, null, $expected);
}

it('captures the order total when a held order is confirmed', function () {
    $order = reserved();

    expect(moveFrom($order, OrderStatus::Confirmed))->toBe([true, null])
        ->and(Payment::query()->sole()->state)->toBe(PaymentState::Paid)
        ->and(Payment::query()->sole()->captured_amount)->toBe(24000)
        ->and(FakeHoldProvider::$calls)->toBe([['capture', 24000]])
        ->and($order->status)->toBe(OrderStatus::Confirmed)
        ->and($order->events()->where('type', OrderEvent::PAYMENT_LINK)->count())->toBe(0);
});

it('captures the smaller total when the goods shrank', function () {
    $order = reserved();
    $goods = app(ChangeOrderGoods::class);
    $goods->handle($order, [['item' => (string) $order->items()->value('variant_id'), 'qty' => 1]], null, $goods->fingerprint($order));
    $order = Order::query()->findOrFail($order->id);

    moveFrom($order, OrderStatus::Confirmed);

    expect(Payment::query()->sole()->captured_amount)->toBe(12000);
});

it('asks the manager to send a link for what the goods grew by', function () {
    $order = reserved();
    $goods = app(ChangeOrderGoods::class);
    $goods->handle($order, [['item' => (string) $order->items()->value('variant_id'), 'qty' => 3]], null, $goods->fingerprint($order));
    $order = Order::query()->findOrFail($order->id);

    [, $warning] = moveFrom($order, OrderStatus::Confirmed);

    expect(Payment::query()->sole()->captured_amount)->toBe(24000)->and($warning)->toContain('120');
});

it('releases the hold when the order is cancelled', function () {
    $order = reserved();

    expect(moveFrom($order, OrderStatus::Cancelled))->toBe([true, null])
        ->and(Payment::query()->sole()->state)->toBe(PaymentState::Released)
        ->and(FakeHoldProvider::$calls)->toBe([['release', 24000]]);
});

it('leaves the status when the service refuses', function (OrderStatus $to) {
    $order = reserved();
    FakeHoldProvider::$answer = 'refuse';

    expect(fn () => moveFrom($order, $to))->toThrow(PaymentFailed::class)
        ->and($order->fresh()->status)->toBe(OrderStatus::New)
        ->and(Payment::query()->sole()->state)->toBe(PaymentState::Held);
})->with([OrderStatus::Confirmed, OrderStatus::Cancelled]);

it('changes the status and says the capture is being checked', function () {
    $order = reserved();
    FakeHoldProvider::$answer = 'silent';

    [$moved, $warning] = moveFrom($order, OrderStatus::Confirmed);

    expect($moved)->toBeTrue()
        ->and($warning)->toBe(__('hata-shop::orders.money.capture_checking'))
        ->and($order->status)->toBe(OrderStatus::Confirmed)
        ->and(Payment::query()->sole()->operation)->toBe(PaymentOperation::Capture);
});

it('captures nothing from a page that is behind', function () {
    $order = reserved();
    app(ChangeOrderStatus::class)->handle(Order::query()->findOrFail($order->id), OrderStatus::Cancelled);

    expect(moveFrom($order, OrderStatus::Confirmed, OrderStatus::New))->toBe([false, null])
        ->and(FakeHoldProvider::$calls)->toBe([]);
});

it('sends the link when the hold ended before the confirmation', function () {
    $order = hears(reserved(), AttemptState::Released);

    moveFrom($order, OrderStatus::Confirmed);

    expect($order->events()->where('type', OrderEvent::PAYMENT_LINK)->count())->toBe(1)
        ->and(Payment::query()->latest('id')->firstOrFail()->mode)->toBe(PaymentMode::Charge)
        ->and(FakeHoldProvider::$calls)->toBe([]);
});

it('closes an unpaid hold payment when the order is confirmed', function () {
    // placed by hand, past the controller, so nothing was started
    $order = onlineOrder('hold');

    moveFrom($order, OrderStatus::Confirmed);
    [$hold, $charge] = Payment::query()->oldest('id')->get()->all();

    expect($hold->state)->toBe(PaymentState::Cancelled)
        ->and($charge->mode)->toBe(PaymentMode::Charge)
        ->and($order->events()->where('type', OrderEvent::PAYMENT_LINK)->count())->toBe(1);
});

it('keeps a payment to pay for a buyer who was sent and did not pay, without a letter', function () {
    $order = onlineOrder('hold');
    app(OrderPayments::class)->start($order);

    moveFrom($order, OrderStatus::Confirmed);
    [$hold, $charge] = Payment::query()->oldest('id')->get()->all();

    expect($hold->state)->toBe(PaymentState::Cancelled)
        ->and($charge->isOpen())->toBeTrue()
        ->and($charge->mode)->toBe(PaymentMode::Charge)
        ->and($order->events()->where('type', OrderEvent::PAYMENT_LINK)->count())->toBe(0);
});

it('confirms an order whose hold has the wrong sum, with a warning', function () {
    $order = reserved(100);
    expect(Payment::query()->sole()->flag)->not->toBeNull();

    [$moved, $warning] = moveFrom($order, OrderStatus::Confirmed);

    expect($moved)->toBeTrue()->and($warning)->not->toBeNull();
});

it('shows why in the admin and keeps the status when the service refuses', function () {
    shopUser();
    auth()->user()->givePermissionTo(Permission::findOrCreate('shop-order-changes.edit'));
    $order = reserved();
    FakeHoldProvider::$answer = 'refuse';

    Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-orders', 'record' => $order->id])
        ->callAction('confirm')
        ->assertNotified('The service refused.')
        ->assertNotNotified(__('hata-shop::orders.actions.changed'));

    expect($order->fresh()->status)->toBe(OrderStatus::New);
});

/**
 * The buyer opened the service twice, and both times the money was reserved.
 */
function reservedTwice(): Order
{
    $order = onlineOrder('hold');
    app(OrderPayments::class)->start($order);
    $order = hears($order, AttemptState::Expired);
    app(Cashier::class)->start(Payment::query()->sole());

    foreach (Payment::query()->sole()->attempts()->oldest('id')->get() as $attempt) {
        app(Cashier::class)->apply(PaymentGateway::query()->firstOrFail(), new Notice($attempt->reference, null, AttemptState::Held, $attempt->amount, 'UAH'));
    }

    return Order::query()->findOrFail($order->id);
}

it('releases every hold of a payment when the order is cancelled', function () {
    $order = reservedTwice();

    moveFrom($order, OrderStatus::Cancelled);

    expect(FakeHoldProvider::$calls)->toBe([['release', 24000], ['release', 24000]])
        ->and(Payment::query()->sole()->attempts()->where('state', AttemptState::Held)->count())->toBe(0);
});

it('sends a new link when confirming closes or finds dead the one sent', function (bool $expired) {
    $order = onlineOrder('hold');
    app(SendPaymentLink::class)->handle($order, null);

    if ($expired) {
        app(Cashier::class)->start(Payment::query()->sole());
        $order = hears(hears($order, AttemptState::Held), AttemptState::Released);
    }

    moveFrom($order, OrderStatus::Confirmed);
    $last = $order->events()->where('type', OrderEvent::PAYMENT_LINK)->get()->last();

    expect($order->events()->where('type', OrderEvent::PAYMENT_LINK)->count())->toBe(2)
        ->and(Payment::query()->findOrFail($last->data['payment'])->isOpen())->toBeTrue();
})->with(['not paid' => false, 'the hold ended' => true]);

it('does not keep an order where it is when the gateway cannot be used', function (Closure $break, OrderStatus $to) {
    $order = reserved();
    $break();

    [$moved, $warning] = moveFrom($order, $to);

    expect($moved)->toBeTrue()->and($order->status)->toBe($to)->and($warning)->not->toBeNull();
})->with([
    'the service is gone' => [fn () => PaymentGateway::query()->update(['type' => 'nobody'])],
    'the keys are refused' => [fn () => FakeHoldProvider::$answer = 'keys'],
    'the hold is past its time' => [function () {
        test()->travel(40)->days();
        FakeHoldProvider::$answer = 'refuse';
    }],
])->with([OrderStatus::Confirmed, OrderStatus::Cancelled]);

it('tells a buyer of a cancelled order nothing of a confirmation', function () {
    $order = reserved();
    FakeHoldProvider::$answer = 'silent';

    moveFrom($order, OrderStatus::Cancelled);

    expect(app(OrderPayments::class)->forBuyer($order->load('payments.attempts')))->toBeNull();
});
