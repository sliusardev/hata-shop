<?php

use Hata\Hata;
use HataShop\Models\Order;
use HataShop\Shop;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->variant = product('Oats', category('Food'), [], [['price' => '120.50', 'units' => 10]])->variants[0];
});

it('opens the cart and the checkout, out of search and caches', function (string $path, string $view, string $title) {
    $response = $this->get($path)->assertOk()->assertViewIs($view)->assertSee($title)->assertHeader('X-Robots-Tag', 'noindex')->assertSee('noindex', false);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
})->with([
    ['/cart', 'hata-shop::site.cart', 'Your cart is empty.'],
    ['/uk/koshyk', 'hata-shop::site.cart', 'Оформити замовлення'],
    ['/cart/checkout', 'hata-shop::site.checkout', 'Branch or parcel locker'],
    ['/uk/koshyk/oformlennia', 'hata-shop::site.checkout', 'Відділення або поштомат'],
]);

it('has no other page there', function (string $path) {
    $this->get($path)->assertNotFound();
})->with(['/cart/oformlennia', '/cart/checkout/x', '/cart/01jfzzzzzzzzzzzzzzzzzzzzzz', '/koshyk', '/uk/cart']);

it('links the same page in the other languages', function () {
    $this->get('/cart/checkout')->assertSee('/uk/koshyk/oformlennia', false);
});

it('stays out of the sitemap', function () {
    expect($this->get('/sitemap.xml')->assertOk()->streamedContent())->toContain('/catalog/food/oats')->not->toContain('/cart');
});

it('shows the order and nothing of who made it', function () {
    $url = ask('orders', orderForm($this->variant, 2, [
        'name' => 'Ann Secret', 'email' => 'ann@example.com', 'comment' => 'Hidden words', 'delivery' => ['city' => 'Lviv', 'branch' => 'Branch 77'],
    ]))->assertCreated()->json('url');

    $this->get($url)->assertOk()->assertViewIs('hata-shop::site.thanks')
        ->assertSee('Order No. 1 is placed')->assertSee('Oats')->assertSee('Box of 10 packs')->assertSee('241')
        ->assertDontSee('Secret')->assertDontSee('671234567')->assertDontSee('ann@example.com')->assertDontSee('Hidden words')->assertDontSee('Lviv')->assertDontSee('Branch 77');

    // the address in the other language opens too
    $this->get('/uk/koshyk/'.Order::query()->sole()->token)->assertOk()->assertSee('Замовлення № 1 прийнято');
});

it('closes the cart with its feature, but not an order that is made', function () {
    $url = ask('orders', orderForm($this->variant))->json('url');
    expect(Shop::cartUrl())->toEndWith('/cart')->and(Shop::checkoutUrl())->toEndWith('/cart/checkout');

    Hata::features()->switch(['cart' => false]);

    $this->get('/cart')->assertNotFound();
    $this->get('/cart/checkout')->assertNotFound();
    $this->get($url)->assertOk();
    expect(Shop::cartUrl())->toBeNull()->and(Shop::checkoutUrl())->toBeNull();
});

it('prints the phones to a buyer without JavaScript', function () {
    Shop::phonesUsing(fn (): array => ['+380 44 123 45 67', '', '(050) 765-43-21']);

    $this->get('/cart/checkout')->assertSee('href="tel:+380441234567"', false)->assertSee('href="tel:0507654321"', false);
    expect(Shop::phones())->toHaveCount(2);
});

it('shows the choice of delivery only when there is one', function () {
    $this->get('/cart/checkout')->assertSee('type="radio"', false)->assertSee('Postcode or address');

    config(['hata-shop.delivery' => ['nova-poshta']]);
    $this->get('/cart/checkout')->assertDontSee('type="radio"', false)->assertSee('Delivery: Nova Poshta')->assertDontSee('Postcode or address');

    config(['hata-shop.delivery' => []]);
    $this->get('/cart/checkout')->assertDontSee('fieldset', false);
});

it('lets a theme draw every page', function () {
    useShopTheme([
        'shop/cart.blade.php' => 'theme cart',
        'shop/checkout.blade.php' => 'theme checkout {{ count($methods) }}',
        'shop/thanks.blade.php' => 'theme thanks {{ $order->number }}',
        'shop/lines.blade.php' => 'theme lines {{ $quote->count() }}',
    ]);

    $this->get('/cart')->assertSee('theme cart');
    $this->get('/cart/checkout')->assertSee('theme checkout 2');
    expect(ask('quote', ['items' => [['id' => $this->variant->id, 'qty' => 3]]])->json('html'))->toBe('theme lines 3');
    $this->get(ask('orders', orderForm($this->variant))->json('url'))->assertSee('theme thanks 1');
});
