<?php

use Hata\Hata;
use Hata\Models\PaymentGateway;
use Hata\Support\Settings\SiteSettings;
use HataShop\Pages\ShopPaymentSettingsPage;
use HataShop\Payment\OnlineMethod;
use HataShop\Payment\PaymentMoment;
use HataShop\Shop;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\FakeProvider;

beforeEach(function () {
    useLanguages('en', 'uk');
    Hata::payments()->add(FakeProvider::class);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function gateway(array $attributes = []): PaymentGateway
{
    $gateway = PaymentGateway::factory()->create($attributes);
    app(SiteSettings::class)->put(['shop_payment' => ["online-{$gateway->id}"]]);

    return $gateway;
}

/**
 * @return list<string>
 */
function offered(): array
{
    return array_map(fn ($method): string => $method->key, Shop::paymentMethods()->enabled());
}

it('lists a gateway as a method with the service\'s name', function () {
    $gateway = gateway(['type' => 'fake', 'name' => 'Our account']);
    $method = Shop::paymentMethods()->find("online-{$gateway->id}");

    expect($method)->toBeInstanceOf(OnlineMethod::class)
        ->and($method->label('en'))->toBe('Pay online (Fake Pay)')
        ->and($method->label('uk'))->toBe('Оплатити онлайн (Fake Pay)')
        ->and($method->when())->toBe(PaymentMoment::AtCheckout)
        ->and(offered())->toBe(["online-{$gateway->id}"]);
});

it('takes the name, the words and the moment the owner gave', function () {
    $key = 'online-'.gateway(['type' => 'fake'])->id;
    Shop::paymentMethods()->all();
    app(SiteSettings::class)->put([
        "shop_payment_{$key}_name" => ['uk' => 'Картою'],
        "shop_payment_{$key}" => ['uk' => 'Без комісії'],
        "shop_payment_{$key}_when" => 'confirmation',
    ]);
    $method = Shop::paymentMethods()->find($key);

    expect($method->label('uk'))->toBe('Картою')
        ->and($method->label('en'))->toBe('Pay online (Fake Pay)')
        ->and($method->instructions('uk'))->toBe('Без комісії')
        ->and($method->instructions('en'))->toBe('We will confirm the order and send you a link to pay.')
        ->and($method->when())->toBe(PaymentMoment::AfterConfirmation);
});

it('offers it only when it can take money', function (Closure $break) {
    $gateway = gateway(['type' => 'fake']);
    $break($gateway);

    expect(offered())->toBe([]);
})->with([
    'switched off' => [fn (PaymentGateway $gateway) => $gateway->update(['is_active' => false])],
    'a service that is gone' => [fn (PaymentGateway $gateway) => $gateway->update(['type' => 'nobody'])],
    'a currency it does not take' => [fn () => config(['hata-shop.currency' => 'USD'])],
    'payments switched off' => [fn () => Hata::features()->switch(['payments' => false])],
    'a test gateway in production' => [function (PaymentGateway $gateway) {
        $gateway->update(['test_mode' => true]);
        app()->detectEnvironment(fn () => 'production');
    }],
    'not ticked' => [fn () => app(SiteSettings::class)->put(['shop_payment' => []])],
    'deleted' => [fn (PaymentGateway $gateway) => $gateway->delete()],
]);

it('keeps an order\'s method readable once the gateway is gone', function () {
    expect(Shop::paymentMethods()->labelOf('online-99', 'en'))->toBe('Online payment')
        ->and(Shop::paymentMethods()->labelOf('online-99', 'uk'))->toBe('Оплата онлайн');
});

it('asks the database for the gateways once', function () {
    gateway(['type' => 'fake']);
    offered();

    DB::enableQueryLog();
    offered();
    Shop::paymentMethods()->all();

    expect(DB::getQueryLog())->toBe([]);
});

it('saves a gateway\'s card of the settings page', function () {
    $gateway = gateway(['type' => 'fake']);
    $key = "online-{$gateway->id}";
    shopUser();
    auth()->user()->givePermissionTo(Permission::findOrCreate('shop-settings.edit'));

    Livewire::test(ShopPaymentSettingsPage::class)
        ->assertSee('Pay online (Fake Pay)')
        ->set("data.shop_payment_{$key}_name.uk", 'Картою')
        ->set("data.shop_payment_{$key}_when", 'confirmation')
        ->call('save')
        ->assertHasNoErrors();

    $method = Shop::paymentMethods()->find($key);

    expect($method->label('uk'))->toBe('Картою')
        ->and($method->when())->toBe(PaymentMoment::AfterConfirmation);
});
