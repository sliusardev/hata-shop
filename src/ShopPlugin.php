<?php

namespace HataShop;

use Hata\Panels\Panel;
use Hata\Panels\Plugin;
use Hata\Support\Permissions\PermissionRegistry;
use HataShop\Pages\ShopCatalogueSettingsPage;
use HataShop\Pages\ShopContactsSettingsPage;
use HataShop\Pages\ShopDeliverySettingsPage;
use HataShop\Pages\ShopOrderSettingsPage;
use HataShop\Pages\ShopPaymentSettingsPage;
use HataShop\Widgets\LatestOrdersWidget;
use HataShop\Widgets\OrdersChartWidget;
use HataShop\Widgets\OrderStatsWidget;

/**
 * What the shop shows in a panel: `->plugins([ShopPlugin::make()])`.
 */
final class ShopPlugin implements Plugin
{
    public static function make(): static
    {
        return app(self::class);
    }

    public function getId(): string
    {
        return 'shop';
    }

    public function register(Panel $panel): void
    {
        // a product's address is under its category's, so the categories come first
        $panel->resources([Shop::resource('categories'), Shop::resource('products'), Shop::resource('characteristics'), Shop::resource('orders')]);
        $panel->pages([ShopDeliverySettingsPage::class, ShopPaymentSettingsPage::class, ShopOrderSettingsPage::class, ShopContactsSettingsPage::class, ShopCatalogueSettingsPage::class]);
        app(PermissionRegistry::class)->register('shop-settings', ['edit'], 'hata-shop::permissions');
        $panel->widgets([OrderStatsWidget::class, OrdersChartWidget::class, LatestOrdersWidget::class]);
        // "Send again" under an order: a read-only resource has `view` alone, and its key takes no more actions
        app(PermissionRegistry::class)->register('shop-order-messages', ['send'], 'hata-shop::permissions');
        app(PermissionRegistry::class)->register('shop-order-buyers', ['erase'], 'hata-shop::permissions');
        app(PermissionRegistry::class)->register('shop-order-changes', ['edit'], 'hata-shop::permissions');
    }

    public function boot(Panel $panel): void
    {
        $panel->menu()->group('shop', 'hata-shop::panel.menu', order: 20);
    }
}
