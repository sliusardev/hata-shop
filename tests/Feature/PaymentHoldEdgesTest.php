<?php

use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\Notice;
use Hata\Payments\PaymentState;
use HataShop\Actions\MoveOrder;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Payment\OrderPayments;
use Illuminate\Support\Facades\Mail;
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
 * One more payment beside the order's held one, with the money given.
 */
function paidBeside(Order $order, array $money): void
{
    $order->payments()->firstOrFail()->replicate()->forceFill(['token' => str()->random(26), 'state' => 'paid', ...$money])->save();
}

it('warns when the money arrives while the order is being cancelled', function () {
    $order = onlineOrder('hold');
    app(OrderPayments::class)->start($order);
    $landed = false;
    Order::updating(function (Order $saving) use (&$landed) {
        if (! $landed && $saving->status === OrderStatus::Cancelled) {
            $landed = true;
            hears($saving, AttemptState::Held);
        }
    });

    [$moved, $warning] = app(MoveOrder::class)->handle($order, OrderStatus::Cancelled, null);

    expect($moved)->toBeTrue()->and($warning)->toBe(__('hata-shop::orders.money.hold_left'));
});

it('captures a sound hold before an older one that needs a check', function () {
    $order = onlineOrder('hold');
    app(OrderPayments::class)->start($order);
    $old = Payment::query()->sole();
    $late = $old->attempts()->firstOrFail();
    app(Cashier::class)->cancel($old, null);
    $order = Order::query()->findOrFail($order->id);
    app(OrderPayments::class)->start($order);
    $order = hears($order, AttemptState::Held);
    app(Cashier::class)->apply(PaymentGateway::query()->firstOrFail(), new Notice($late->reference, null, AttemptState::Held, $late->amount, 'UAH'));
    expect($old->refresh()->flag)->not->toBeNull()->and($old->state)->toBe(PaymentState::Held);

    app(MoveOrder::class)->handle($order, OrderStatus::Confirmed, null);

    expect(Payment::query()->latest('id')->firstOrFail()->captured_amount)->toBe(24000)
        ->and($old->refresh()->captured_amount)->toBe(0);
});

it('leaves a paid or refunded order with a spare hold out of the reserved ones', function () {
    shopUser(['view']);
    paidBeside(reserved(), ['captured_amount' => 24000]);
    paidBeside(reserved(), ['captured_amount' => 24000, 'refunded_amount' => 24000]);

    adminList()->set('filters.payment_state', 'held')->assertDontSee('Ann Buyer');
    reserved();
    adminList()->set('filters.payment_state', 'held')->assertSee('Ann Buyer');
});
