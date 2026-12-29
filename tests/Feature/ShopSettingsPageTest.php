<?php

use App\Models\User;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Support\Settings\SiteSettings;
use HataShop\Delivery\DeliveryMethod;
use HataShop\Pages\ShopDeliverySettingsPage;
use HataShop\Pages\ShopOrderSettingsPage;
use HataShop\Pages\ShopPaymentSettingsPage;
use HataShop\Shop;
use Livewire\Livewire;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'shop-settings.edit'])->create());
});

it('is closed to a user without its permission', function () {
    $this->get(route('admin.pages.shop-payment-settings'))->assertOk()->assertSee('Payment methods');
    $this->get('/admin/shop-settings')->assertRedirect(route('admin.pages.shop-delivery-settings'));

    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    $this->get(route('admin.pages.shop-payment-settings'))->assertForbidden();
    $this->get(route('admin.pages.shop-delivery-settings'))->assertForbidden();
    $this->get(route('admin.pages.shop-contacts-settings'))->assertForbidden();
});

it('has its own entry in the shop\'s menu, with a tab for each part', function () {
    $this->get(route('admin.pages.shop-delivery-settings'))->assertOk()
        ->assertSeeInOrder(['Shop', 'Settings'])
        ->assertSee(['cluster-tab-shop-delivery-settings', 'cluster-tab-shop-payment-settings', 'cluster-tab-shop-contacts-settings'], false);
    expect(route('admin.pages.shop-payment-settings', absolute: false))->toBe('/admin/shop-settings/payment');
});

it('saves the delivery methods and a method\'s key', function () {
    Livewire::test(ShopDeliverySettingsPage::class)
        ->set('data.shop_delivery', ['ukrposhta'])
        ->set('data.shop_delivery_nova-poshta_key', 'secret-key')
        ->call('save')
        ->assertHasNoErrors();

    expect(config('hata-shop.delivery'))->toBe(['ukrposhta'])
        ->and(Shop::deliveryMethods()->find('nova-poshta')->setting('key'))->toBe('secret-key')
        ->and(app(SiteSettings::class)->stored()['shop_delivery_nova-poshta_key'])->not->toBe('secret-key');
});

it('saves the payment methods and their words', function () {
    Livewire::test(ShopPaymentSettingsPage::class)
        ->set('data.shop_payment', ['bank', 'on-delivery'])
        ->set('data.shop_payment_bank.uk', 'IBAN UA00')
        ->call('save')
        ->assertHasNoErrors();

    // as the page lists them, however they were ticked
    expect(config('hata-shop.payment'))->toBe(['on-delivery', 'bank'])
        ->and(Shop::paymentMethods()->find('bank')->instructions('uk'))->toBe('IBAN UA00');
});

it('switches every method off', function () {
    Livewire::test(ShopDeliverySettingsPage::class)->set('data.shop_delivery', [])->call('save')->assertHasNoErrors();

    expect(Shop::deliveryMethods()->enabled())->toBe([]);
});

it('stores nothing when a site\'s own order of methods is saved untouched', function () {
    config(['hata-shop.delivery' => ['ukrposhta', 'nova-poshta']]);

    Livewire::test(ShopDeliverySettingsPage::class)->call('save')->assertHasNoErrors();

    expect(app(SiteSettings::class)->stored())->not->toHaveKey('shop_delivery');
});

it('only shows the phones a site gives in code', function () {
    Shop::phonesUsing(fn (): array => ['+380 50 111 11 11']);

    $this->get(route('admin.pages.shop-contacts-settings'))->assertOk()->assertSee('+380 50 111 11 11')->assertDontSee('data.shop_phones', false);
});

class SelfPickup extends DeliveryMethod
{
    public function label(?string $locale = null): string
    {
        return 'Pickup';
    }

    public function fields(): array
    {
        return [];
    }

    public function fieldLabel(string $field, ?string $locale = null): string
    {
        return $field;
    }

    public function settings(): array
    {
        return [
            TextInput::make('address')->label('Pickup address'),
            TextInput::make('token')->label('Pickup token')->password(),
            Toggle::make('weekends')->label('Open at weekends'),
        ];
    }
}

it('asks for what a method added by a site declares, and keeps its secret encrypted', function () {
    Shop::deliveryMethods()->add(new SelfPickup('pickup'));

    $this->get(route('admin.pages.shop-delivery-settings'))->assertOk()->assertSee('Pickup address')->assertSee('Open at weekends');

    Livewire::test(ShopDeliverySettingsPage::class)
        ->set('data.shop_delivery', ['pickup'])
        ->set('data.shop_delivery_pickup_address', 'Main 1')
        ->set('data.shop_delivery_pickup_token', 'hidden-token')
        ->set('data.shop_delivery_pickup_weekends', true)
        ->call('save')
        ->assertHasNoErrors();

    $pickup = Shop::deliveryMethods()->find('pickup');

    expect([$pickup->setting('address'), $pickup->setting('token'), $pickup->setting('weekends')])->toBe(['Main 1', 'hidden-token', true])
        ->and(app(SiteSettings::class)->stored()['shop_delivery_pickup_token'])->not->toBe('hidden-token')
        ->and(Shop::deliveryMethods()->enabled())->toHaveCount(1);
});

it('switches the check for robots at checkout on, on a tab of its own', function () {
    expect(config('hata-shop.bot_check'))->toBeFalse();

    Livewire::test(ShopOrderSettingsPage::class)
        ->assertSee(__('hata-shop::panel.settings.bot_check_off'))
        ->set('data.shop_bot_check', true)
        ->call('save')
        ->assertHasNoErrors();

    expect(config('hata-shop.bot_check'))->toBeTrue();

    config(['hata.security.turnstile' => ['site_key' => 'site-key', 'secret' => 'secret-key']]);
    Livewire::test(ShopOrderSettingsPage::class)->assertSee(__('hata-shop::panel.settings.bot_check_help'));
});
