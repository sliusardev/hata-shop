<?php

use Hata\Support\Settings\SiteSettings;
use HataShop\Cart\OrderRefused;
use HataShop\Models\Order;
use HataShop\Shop;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->variant = product('Oats', category('Food'), [], [['price' => '100']])->variants()->firstOrFail();
});

/**
 * @param  list<string>  $methods
 */
function payBy(array $methods): void
{
    app(SiteSettings::class)->put(['shop_payment' => $methods]);
}

it('offers nothing until a method is switched on', function () {
    expect(Shop::paymentMethods()->enabled())->toBe([])
        ->and(placedOrder()->payment_method)->toBeNull();
});

it('takes the only method without being told, and refuses another', function () {
    payBy(['card']);

    expect(placedOrder()->payment_method)->toBe('card')
        ->and(fn () => placedOrder(['paymentMethod' => 'bank']))->toThrow(OrderRefused::class);
});

it('wants one of several', function () {
    payBy(['on-delivery', 'bank']);

    expect(fn () => placedOrder())->toThrow(OrderRefused::class)
        ->and(placedOrder(['paymentMethod' => 'bank'])->payment_method)->toBe('bank');
});

it('says so at the payment field', function () {
    payBy(['on-delivery', 'bank']);

    ask('orders', orderForm($this->variant))->assertStatus(422)->assertJsonPath('errors.payment_method', 'Choose how you will pay');
    ask('orders', orderForm($this->variant, changes: ['payment_method' => 'bank']))->assertCreated();
});

it('lets the buyer correct the method of a new order', function () {
    payBy(['on-delivery', 'bank']);
    $form = orderForm($this->variant, changes: ['payment_method' => 'bank']);

    ask('orders', $form)->assertCreated();
    ask('orders', [...$form, 'payment_method' => 'on-delivery'])->assertCreated();

    expect(Order::query()->sole()->payment_method)->toBe('on-delivery');
});

it('tells the owner\'s words in the order\'s language, else the shop\'s own', function () {
    payBy(['card']);
    app(SiteSettings::class)->put(['shop_payment_card' => ['uk' => 'Картка 0000']]);
    $card = Shop::paymentMethods()->find('card');

    expect($card->instructions('uk'))->toBe('Картка 0000')
        ->and($card->instructions('en'))->toBe('The manager sends the card number after confirming the order.');

    $token = placedOrder(['locale' => 'uk'])->token;
    $this->get("/uk/koshyk/{$token}")->assertOk()->assertSee('Переказ на картку')->assertSee('Картка 0000');
});

it('takes the phones from the settings when the site gives none in code', function () {
    app(SiteSettings::class)->put(['shop_phones' => "+380 50 000 00 00\r\n\n +380 67 000 00 00 "]);

    expect(Shop::phones())->toBe(['+380 50 000 00 00', '+380 67 000 00 00']);
});

it('leaves the method of an order alone when a repeat names none', function (array $before, array $after, ?string $stored) {
    payBy($before);
    $form = orderForm($this->variant);
    ask('orders', $form)->assertCreated();

    payBy($after);
    ask('orders', $form)->assertCreated();

    $order = Order::query()->sole();
    expect($order->payment_method)->toBe($stored)
        ->and($order->events()->pluck('type')->all())->toBe(['placed']);
})->with([
    'methods switched on since' => [[], ['card', 'bank'], null],
    'one switched on since' => [[], ['card'], null],
    'another one instead' => [['card'], ['bank'], 'card'],
    'all switched off since' => [['card'], [], 'card'],
]);
