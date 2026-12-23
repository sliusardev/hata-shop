<?php

namespace HataShop;

use Hata\Panels\Panel;
use Hata\Panels\Plugin;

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
        $panel->resources([Shop::resource('categories'), Shop::resource('products')]);
    }

    public function boot(Panel $panel): void
    {
        $panel->menu()->group('shop', 'hata-shop::panel.menu', order: 20);
    }
}
