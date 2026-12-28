<?php

use App\Models\User;
use Hata\Support\Settings\SiteSettings;
use HataShop\Pages\ShopCatalogueSettingsPage;
use HataShop\Shop;
use Livewire\Livewire;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->food = category('Food');
    product('Oat', $this->food, variants: [['units' => 10, 'price' => '100', 'old_price' => '120']]);
    product('Corn', $this->food, variants: [['units' => 5, 'price' => '300']]);
    product('Gone', $this->food);
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'shop-settings.edit'])->create());
});

/**
 * @return list<string>
 */
function offeredKeys(): array
{
    return array_column(test()->get(test()->food->publicUrl())->viewData('filter')->offered(), 'key');
}

it('has a tab of its own, filled with what is in use', function () {
    $this->get(route('admin.pages.shop-catalogue-settings'))->assertOk()->assertSee('Catalogue');

    $rows = Livewire::test(ShopCatalogueSettingsPage::class)->get('data.shop_filters');
    expect(array_column($rows, 'filter'))->toBe(['kind', 'price', 'units', 'sale']);
});

it('stores nothing when it is saved untouched', function () {
    Livewire::test(ShopCatalogueSettingsPage::class)->call('save')->assertHasNoErrors();

    expect(array_filter(array_keys(app(SiteSettings::class)->stored()), fn (string $key): bool => str_starts_with($key, 'shop_')))->toBe([]);
});

it('switches the filters off, puts them in order, names and draws them', function () {
    expect(offeredKeys())->toBe(['price', 'units', 'sale']);

    Livewire::test(ShopCatalogueSettingsPage::class)->set('data.shop_filters', [
        ['_key' => 'a', 'filter' => 'units', 'on' => true, 'look' => 'buttons', 'open' => false, 'title_en' => 'Box', 'title_uk' => ''],
        ['_key' => 'b', 'filter' => 'sale', 'on' => false, 'look' => 'list', 'open' => true, 'title_en' => '', 'title_uk' => ''],
        ['_key' => 'c', 'filter' => 'price', 'on' => true, 'look' => 'list', 'open' => true, 'title_en' => '', 'title_uk' => ''],
    ])->call('save')->assertHasNoErrors();

    expect(offeredKeys())->toBe(['units', 'price']);
    $units = $this->get($this->food->publicUrl())->assertSee('Box')->viewData('filter')->offered()[0];
    expect([$units->label, $units->look, $units->open])->toBe(['Box', 'buttons', false])
        // switched off, it does not narrow either
        ->and(shownTitles($this->get($this->food->publicUrl().'?sale=1')))->toBe(['Oat', 'Corn', 'Gone']);
});

it('puts a filter that has appeared since at the end', function () {
    config(['hata-shop.catalogue.filters' => [['filter' => 'sale', 'on' => false], ['filter' => 'gone'], ['filter' => 'units']]]);

    $rows = Livewire::test(ShopCatalogueSettingsPage::class)->get('data.shop_filters');
    expect(array_column($rows, 'filter'))->toBe(['sale', 'units', 'kind', 'price'])->and(array_column($rows, 'on'))->toBe([false, true, true, true]);
});

it('refuses a filter named twice', function () {
    $row = ['filter' => 'price', 'on' => true, 'look' => 'list', 'open' => true, 'title_en' => '', 'title_uk' => ''];

    Livewire::test(ShopCatalogueSettingsPage::class)->set('data.shop_filters', [['_key' => 'a', ...$row], ['_key' => 'b', ...$row]])->call('save')->assertHasErrors();
});

it('sets the orders, the page, the numbers and what is not sold', function () {
    Livewire::test(ShopCatalogueSettingsPage::class)
        ->set('data.shop_sorts', ['cheap', 'dear'])->set('data.shop_sort', 'dear')->set('data.shop_per_page', 1)
        ->set('data.shop_unsold', false)->set('data.shop_filter_counts', false)
        ->call('save')->assertHasNoErrors();

    $page = $this->get($this->food->publicUrl())->assertOk()->assertDontSee('noindex');
    expect(shownTitles($page))->toBe(['Corn'])
        ->and($page->viewData('records')->total())->toBe(2)
        ->and(array_keys($page->viewData('filter')->sorts()))->toBe(['dear', 'cheap'])
        ->and($page->viewData('filter')->counts)->toBeFalse()
        // an order the shop does not offer is not taken from the address
        ->and(shownTitles($this->get($this->food->publicUrl().'?sort=name')))->toBe(['Corn'])
        ->and(Shop::catalogue()->count($this->food))->toBe(2);
});
