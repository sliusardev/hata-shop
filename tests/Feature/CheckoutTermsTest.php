<?php

use App\Models\User;
use Hata\Support\Settings\SiteSettings;
use HataShop\Models\Order;
use HataShop\Pages\ShopOrderSettingsPage;
use HataShop\Shop;
use Livewire\Livewire;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->variant = product('Oats', category('Food'), [], [['price' => '120', 'units' => 10]])->variants[0];
});

function terms(array $settings): void
{
    app(SiteSettings::class)->put($settings);
}

it('shows nothing and keeps nothing while no page is set', function () {
    $this->get(Shop::checkoutUrl())->assertOk()->assertDontSee('name="accept"', false)->assertDontSee('shop-terms', false);

    ask('orders', orderForm($this->variant))->assertCreated();

    expect(Order::query()->sole()->only('terms', 'terms_accepted_at'))->toBe(['terms' => null, 'terms_accepted_at' => null]);
});

it('names the pages under the button and keeps what the buyer agreed to', function () {
    terms(['shop_terms_link' => ['en' => '/terms'], 'shop_privacy_link' => ['en' => 'https://example.com/privacy']]);

    $this->get(Shop::checkoutUrl())->assertOk()
        ->assertSee('By placing the order you accept', false)
        ->assertSee('href="'.url('/terms').'"', false)
        ->assertSee('href="https://example.com/privacy"', false)
        ->assertDontSee('name="accept"', false);

    ask('orders', orderForm($this->variant, 1, ['terms_shown' => true]))->assertCreated();
    $order = Order::query()->sole();

    expect($order->terms)->toEqual(['terms' => url('/terms'), 'privacy' => 'https://example.com/privacy', 'tick' => false])
        ->and($order->terms_accepted_at)->not->toBeNull();
});

it('keeps no agreement of a form that did not show the pages', function () {
    terms(['shop_terms_link' => ['en' => '/terms']]);
    $this->get(Shop::checkoutUrl())->assertSee('name="terms_shown"', false);

    ask('orders', orderForm($this->variant))->assertCreated();

    expect(Order::query()->sole()->only('terms', 'terms_accepted_at'))->toBe(['terms' => null, 'terms_accepted_at' => null]);
});

it('takes the default language\'s page where a language has none, and the privacy page of analytics where the shop has none', function () {
    terms(['shop_terms_link' => ['en' => '/terms'], 'analytics_privacy_link' => ['en' => '/privacy']]);

    ask('orders', orderForm($this->variant, 1, ['terms_shown' => true]), 'uk')->assertCreated();

    expect(Order::query()->sole()->terms)->toEqual(['terms' => url('/terms'), 'privacy' => url('/privacy'), 'tick' => false]);
});

it('takes no order without the tick while one is asked for', function () {
    terms(['shop_terms_link' => ['en' => '/terms'], 'shop_terms_tick' => true]);
    $this->get(Shop::checkoutUrl())->assertSee('name="accept"', false);

    ask('orders', orderForm($this->variant))->assertUnprocessable()->assertJsonValidationErrorFor('accept');
    ask('orders', orderForm($this->variant, 1, ['accept' => false]))->assertUnprocessable()->assertJsonValidationErrorFor('accept');
    expect(Order::query()->count())->toBe(0);

    $form = orderForm($this->variant, 1, ['accept' => true]);
    ask('orders', $form)->assertCreated();
    // the answer was lost and the browser sends again: the order is made, whatever is ticked now
    ask('orders', [...$form, 'accept' => false])->assertCreated();

    expect(Order::query()->sole()->terms['tick'])->toBeTrue();
});

it('asks for no tick when there is nothing to agree to', function () {
    terms(['shop_terms_tick' => true]);

    ask('orders', orderForm($this->variant))->assertCreated();
});

it('saves the pages per language on the order settings', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'shop-settings.edit'])->create());

    Livewire::test(ShopOrderSettingsPage::class)
        ->set('data.shop_terms_link.uk', '/umovy')
        ->set('data.shop_terms_tick', true)
        ->call('save')->assertHasNoErrors();
    Livewire::test(ShopOrderSettingsPage::class)
        ->set('data.shop_privacy_link.en', 'javascript:alert(1)')
        ->call('save')->assertHasErrors(['data.shop_privacy_link.en']);

    expect(config('hata-shop.terms.terms'))->toBe(['uk' => '/umovy'])
        ->and(config('hata-shop.terms.tick'))->toBeTrue();
});
