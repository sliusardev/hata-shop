<?php

use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Payments\PaymentState;
use Hata\Support\Settings\SiteSettings;
use HataShop\Events\OrderPlaced;
use HataShop\Models\Order;
use HataShop\Shop;
use Illuminate\Support\Facades\Event;
use Tests\Fixtures\FakeProvider;

beforeEach(function () {
    useLanguages('en', 'uk');
    Hata::payments()->add(FakeProvider::class);
    FakeProvider::$down = false;
    $this->variant = product('Oats', category('Food'), [], [['price' => '100']])->variants()->firstOrFail();
});

function online(string $type = 'test', string $when = 'checkout'): string
{
    $key = 'online-'.PaymentGateway::factory()->create(['type' => $type])->id;
    app(SiteSettings::class)->put(['shop_payment' => [$key, 'card']]);
    Shop::paymentMethods()->all();
    app(SiteSettings::class)->put(["shop_payment_{$key}_when" => $when]);

    return $key;
}

it('sends the buyer to the payment\'s page', function () {
    $key = online();

    $url = ask('orders', orderForm($this->variant, 2, ['payment_method' => $key]))->assertCreated()->json('url');
    $payment = Payment::query()->sole();

    expect($url)->toBe(hata_payment_url($payment))
        ->and($payment->amount)->toBe(20000)
        ->and($payment->currency)->toBe('UAH')
        ->and($payment->description)->toBe('Order 1')
        ->and($payment->subject_type)->toBe('shop_order')
        ->and(Order::query()->sole()->payment_moment)->toBe('checkout');
});

it('sends the buyer straight to a service that has an address', function () {
    $url = ask('orders', orderForm($this->variant, changes: ['payment_method' => online('fake')]))->json('url');

    expect($url)->toStartWith('https://pay.example/');
});

it('keeps the order when the service fails', function () {
    FakeProvider::$down = true;

    $url = ask('orders', orderForm($this->variant, changes: ['payment_method' => online('fake')]))->assertCreated()->json('url');

    expect($url)->toEndWith('/cart/'.Order::query()->sole()->token);
});

it('keeps one payment for a repeated order', function () {
    $form = orderForm($this->variant, changes: ['payment_method' => online()]);

    $first = ask('orders', $form)->assertCreated()->json('url');
    $second = ask('orders', $form)->assertCreated()->json('url');

    expect($second)->toBe($first)->and(Payment::query()->count())->toBe(1)->and(Order::query()->count())->toBe(1);
});

it('cancels the old payment when the method is corrected', function () {
    $form = orderForm($this->variant, changes: ['payment_method' => online()]);
    ask('orders', $form)->assertCreated();

    $url = ask('orders', [...$form, 'payment_method' => 'card'])->assertCreated()->json('url');
    $order = Order::query()->sole();

    expect($url)->toEndWith("/cart/{$order->token}")
        ->and(Payment::query()->sole()->state)->toBe(PaymentState::Cancelled)
        ->and($order->payment_moment)->toBeNull();
});

it('asks nothing of a suspect order, nor of one paid after confirmation', function (array $changes, string $when) {
    $url = ask('orders', orderForm($this->variant, changes: ['payment_method' => online(when: $when), ...$changes]))->assertCreated()->json('url');

    expect($url)->toEndWith('/cart/'.Order::query()->sole()->token)->and(Payment::query()->count())->toBe(0);
})->with([
    'suspect' => [['_gotcha' => 'x'], 'checkout'],
    'after confirmation' => [[], 'confirmation'],
]);

it('has the payment when the order is announced', function () {
    $key = online();
    $seen = null;
    Event::listen(OrderPlaced::class, function (OrderPlaced $event) use (&$seen) {
        $seen = Payment::query()->count();
    });

    ask('orders', orderForm($this->variant, changes: ['payment_method' => $key]))->assertCreated();

    expect($seen)->toBe(1);
});
