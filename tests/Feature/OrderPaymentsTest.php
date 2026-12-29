<?php

use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Payments\PaymentFlag;
use Hata\Support\Settings\SiteSettings;
use HataShop\Models\Order;
use HataShop\Payment\OrderPayments;
use HataShop\Payment\OrderPaymentState;
use Illuminate\Support\Str;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->gateway = PaymentGateway::factory()->create();
});

/**
 * An order of 240 hryvnia.
 */
function orderPaidBy(string $method): Order
{
    app(SiteSettings::class)->put(['shop_payment' => [$method]]);

    return placedOrder(['paymentMethod' => $method]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function paymentOf(Order $order, PaymentGateway $gateway, array $attributes): Payment
{
    return $order->payments()->create([
        'token' => Str::random(26),
        'gateway_id' => $gateway->id,
        'mode' => 'charge',
        'amount' => 24000,
        'currency' => 'UAH',
        'description' => 'Order',
        'locale' => 'en',
        ...$attributes,
    ]);
}

it('tells where an order stands with its money', function (array $payments, ?OrderPaymentState $state, int $paid, int $owed) {
    $order = orderPaidBy("online-{$this->gateway->id}");
    $order->payments()->delete();

    foreach ($payments as $payment) {
        paymentOf($order, $this->gateway, $payment);
    }

    $order = Order::query()->findOrFail($order->id);
    $of = app(OrderPayments::class);

    expect($of->state($order))->toBe($state)
        ->and($of->paid($order))->toBe($paid)
        ->and($of->owed($order))->toBe($owed);
})->with([
    'nothing yet' => [[], OrderPaymentState::Awaiting, 0, 24000],
    'another currency' => [[['currency' => 'USD', 'captured_amount' => 24000]], OrderPaymentState::Awaiting, 0, 24000],
    'a part' => [[['captured_amount' => 10000]], OrderPaymentState::PartlyPaid, 10000, 14000],
    'all' => [[['captured_amount' => 10000], ['captured_amount' => 14000]], OrderPaymentState::Paid, 24000, 0],
    'twice' => [[['captured_amount' => 24000], ['captured_amount' => 24000]], OrderPaymentState::Overpaid, 48000, 0],
    'all given back' => [[['captured_amount' => 24000, 'refunded_amount' => 24000]], OrderPaymentState::Refunded, 0, 0],
    'a part given back' => [[['captured_amount' => 24000, 'refunded_amount' => 4000]], OrderPaymentState::PartlyRefunded, 20000, 0],
    'a doubled payment given back' => [[['captured_amount' => 24000], ['captured_amount' => 24000, 'refunded_amount' => 24000]], OrderPaymentState::Paid, 24000, 0],
    'flagged' => [[['captured_amount' => 24000, 'flag' => PaymentFlag::Mismatch]], OrderPaymentState::NeedsCheck, 24000, 0],
]);

it('says nothing of an order paid in another way', function () {
    $order = orderPaidBy('card');

    expect(app(OrderPayments::class)->state($order))->toBeNull()
        ->and(app(OrderPayments::class)->owed($order))->toBe(0)
        ->and(app(OrderPayments::class)->request($order))->toBeNull();
});

it('asks for nothing after a refund', function () {
    $order = orderPaidBy("online-{$this->gateway->id}");
    $order->payments()->delete();
    paymentOf($order, $this->gateway, ['captured_amount' => 24000, 'refunded_amount' => 24000, 'state' => 'paid']);
    $order = Order::query()->findOrFail($order->id);

    expect(app(OrderPayments::class)->request($order))->toBeNull()
        ->and($order->payments()->count())->toBe(1);
});
