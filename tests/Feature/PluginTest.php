<?php

use App\Hata\ShopAdminPanelProvider;
use App\Models\User;
use Hata\Hata;
use Hata\Panels\AdminPanelProvider;
use Hata\Resources\Resources;
use Hata\Support\Permissions\PermissionRegistry;
use HataShop\Models\Category;
use HataShop\Resources\CategoryResource;
use HataShop\Shop;

class SiteCategoryResource extends CategoryResource
{
    public function navigationIcon(): string
    {
        return 'star';
    }
}

it('shows nothing in a panel that does not list the plugin', function () {
    $this->useAdminPanel(AdminPanelProvider::class);

    expect(array_filter(array_keys(app(Resources::class)->all()), fn (string $key): bool => str_starts_with($key, 'shop-')))->toBe([])
        ->and(Hata::panel('admin')->hasPlugin('shop'))->toBeFalse()
        ->and(array_filter(app(PermissionRegistry::class)->all(), fn (string $permission): bool => str_starts_with($permission, 'shop-')))->toBe([]);
});

it('adds the group and the categories to a panel that does', function () {
    useLanguages('en', 'uk');
    shopUser();

    $this->get(route('admin.dashboard'))->assertOk()->assertSeeInOrder(['Shop', 'Products', 'Categories']);
    $this->get(shopResource('shop-categories')->getUrl())->assertOk()->assertSee('Categories');
    expect(app(PermissionRegistry::class)->all())->toContain('shop-categories.view', 'shop-categories.delete', 'shop-products.view', 'shop-products.delete');

    $this->actingAs(User::factory()->withPermissions(['admin.access'])->create());
    $this->get(shopResource('shop-categories')->getUrl())->assertForbidden();
});

it('replaces a resource by the site\'s subclass', function () {
    config(['hata-shop.resources.categories' => SiteCategoryResource::class]);
    $this->useAdminPanel(ShopAdminPanelProvider::class);

    expect(shopResource('shop-categories'))->toBeInstanceOf(SiteCategoryResource::class)
        ->and(shopResource('shop-categories')->navigationIcon())->toBe('star');
});

it('takes its own resource when the site\'s config names none', function () {
    config(['hata-shop.resources' => []]);

    expect(Shop::resource('categories'))->toBe(CategoryResource::class);
});

it('refuses another class, and an unknown name', function () {
    config(['hata-shop.resources.categories' => Category::class]);

    expect(fn () => Shop::resource('categories'))->toThrow(InvalidArgumentException::class, 'hata-shop.resources.categories')
        ->and(fn () => Shop::resource('orders'))->toThrow(InvalidArgumentException::class, 'no resource [orders]');
});
