<?php

use App\Models\User;
use Hata\Support\Settings\SiteSettings;
use HataShop\Pages\ShopSettingsPage;
use HataShop\Shop;
use Livewire\Livewire;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'shop-settings.edit'])->create());
});

it('is closed to a user without its permission', function () {
    $this->get(route('admin.pages.shop-settings'))->assertOk()->assertSee('Payment methods');

    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    $this->get(route('admin.pages.shop-settings'))->assertForbidden();
});

it('saves the methods, their words and the key', function () {
    Livewire::test(ShopSettingsPage::class)
        ->set('data.shop_delivery', ['ukrposhta'])
        ->set('data.shop_payment', ['on-delivery', 'card'])
        ->set('data.shop_payment_card.uk', 'Картка 0000')
        ->set('data.shop_nova_poshta_key', 'secret-key')
        ->call('save')
        ->assertHasNoErrors();

    expect(config('hata-shop.delivery'))->toBe(['ukrposhta'])
        ->and(config('hata-shop.payment'))->toBe(['on-delivery', 'card'])
        ->and(Shop::paymentMethods()->find('card')->instructions('uk'))->toBe('Картка 0000')
        ->and(config('hata-shop.nova_poshta.key'))->toBe('secret-key')
        ->and(app(SiteSettings::class)->stored()['shop_nova_poshta_key'])->not->toBe('secret-key');
});

it('switches every method off', function () {
    Livewire::test(ShopSettingsPage::class)->set('data.shop_delivery', [])->call('save')->assertHasNoErrors();

    expect(Shop::deliveryMethods()->enabled())->toBe([]);
});

it('does not ask for the phones a site gives in code', function () {
    Shop::phonesUsing(fn (): array => ['+380 50 111 11 11']);

    $this->get(route('admin.pages.shop-settings'))->assertOk()->assertDontSee('Shop phones');
    expect((new ShopSettingsPage)->form())->toHaveCount(2);
});

it('keeps the methods in the order the page lists them, however they are ticked', function () {
    Livewire::test(ShopSettingsPage::class)
        ->set('data.shop_payment', ['bank', 'on-delivery'])
        ->call('save')
        ->assertHasNoErrors();

    expect(config('hata-shop.payment'))->toBe(['on-delivery', 'bank']);
});

it('stores nothing when a site\'s own order of methods is saved untouched', function () {
    config(['hata-shop.delivery' => ['ukrposhta', 'nova-poshta']]);

    Livewire::test(ShopSettingsPage::class)->call('save')->assertHasNoErrors();

    expect(app(SiteSettings::class)->stored())->not->toHaveKey('shop_delivery');
});
