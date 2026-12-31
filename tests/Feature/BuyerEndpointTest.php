<?php

use App\Models\User;
use Hata\Hata;
use Hata\Support\Settings\SiteSettings;
use HataShop\Models\Customer;
use HataShop\Shop;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    useLanguages('en', 'uk', 'ru');
    $this->variant = product('Oats', category('Food'), [], [['price' => '120.50']])->variants[0];
});

function askBuyer(): TestResponse
{
    app('auth')->forgetGuards();

    return test()->getJson('/_shop/en/buyer', ['X-Requested-With' => 'XMLHttpRequest']);
}

it('gives a signed-in buyer their details', function () {
    $user = buyer();
    Customer::of($user)->fill(['phone' => '+380671234567', 'delivery_method' => 'nova-poshta', 'delivery' => ['city' => 'Kyiv', 'branch' => '4']])->save();

    askBuyer()->assertOk()->assertHeaderMissing('Set-Cookie')->assertExactJson([
        'name' => 'Vira Buyer', 'phone' => '+380671234567', 'email' => 'vira@example.com', 'delivery_method' => 'nova-poshta', 'delivery' => ['city' => 'Kyiv', 'branch' => '4'],
    ]);
});

it('gives a buyer without an order yet their name and email', function () {
    buyer();

    askBuyer()->assertExactJson(['name' => 'Vira Buyer', 'phone' => null, 'email' => 'vira@example.com', 'delivery_method' => null, 'delivery' => null]);
});

it('gives a guest nothing', function () {
    Hata::features()->switch(['customer-accounts' => true]);

    expect(askBuyer()->assertOk()->assertHeaderMissing('Set-Cookie')->getContent())->toBe('{}');
});

it('remembers the phone and delivery of the first order, and no later one', function () {
    $user = buyer();
    $send = function (array $changes): void {
        app('auth')->forgetGuards();
        ask('orders', orderForm($this->variant, 1, $changes))->assertCreated();
    };

    $send(['phone' => '0671234567', 'delivery' => ['city' => '', 'branch' => '']]);
    expect(Customer::of($user)->only(['phone', 'delivery_method', 'delivery']))->toBe(['phone' => '+380671234567', 'delivery_method' => null, 'delivery' => null]);

    $send(['phone' => '0501112233', 'delivery' => ['city' => 'Kyiv', 'branch' => '4']]);
    $send(['delivery' => ['city' => 'Lviv', 'branch' => '1']]);
    expect(Customer::of($user))->phone->toBe('+380671234567')->delivery_method->toBe('nova-poshta')->delivery->toEqual(['city' => 'Kyiv', 'branch' => '4']);
});

it('leaves out a delivery method the shop has switched off', function () {
    Customer::of(buyer())->fill(['phone' => '+380671234567', 'delivery_method' => 'nova-poshta', 'delivery' => ['city' => 'Kyiv']])->save();
    app(SiteSettings::class)->put(['shop_delivery' => ['ukrposhta']]);

    askBuyer()->assertJsonPath('delivery_method', null)->assertJsonPath('delivery', null)->assertJsonPath('phone', '+380671234567');
});

it('names the address only to a signed-in buyer', function () {
    expect((string) Shop::scripts())->not->toContain('buyer');

    $this->actingAs($user = User::factory()->create());
    expect((string) Shop::scripts())->not->toContain('buyer');

    Hata::features()->switch(['customer-accounts' => true]);
    expect((string) Shop::scripts())->toContain('buyer');

    app('auth')->forgetGuards();
    expect((string) Shop::scripts())->not->toContain('buyer');
});

it('fills in the form for a manager only once they saved details of their own', function () {
    $manager = shopUser(['view']);
    Hata::features()->switch(['customer-accounts' => true]);
    signIn($manager);

    expect(askBuyer()->getContent())->toBe('{}')
        ->and((string) Shop::scripts())->not->toContain('buyer');

    Customer::of($manager)->fill(['phone' => '+380671234567', 'delivery_method' => 'nova-poshta', 'delivery' => ['city' => 'Kyiv']])->save();
    signIn($manager);

    askBuyer()->assertJsonPath('phone', '+380671234567')->assertJsonPath('delivery.city', 'Kyiv');

    $this->actingAs($manager);
    expect((string) Shop::scripts())->toContain('buyer');
});
