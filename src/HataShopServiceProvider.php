<?php

namespace HataShop;

use HataShop\Console\OrderNumberCommand;
use HataShop\Delivery\DeliveryMethods;
use HataShop\Support\Catalogue;
use Illuminate\Support\ServiceProvider;

/**
 * What the whole site has whether or not a panel lists the plugin: the config, the tables and the texts. What a panel
 * shows is `ShopPlugin`'s.
 */
class HataShopServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/hata-shop.php', 'hata-shop');
        $this->app->scoped(Catalogue::class);
        $this->app->singleton(DeliveryMethods::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'hata-shop');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'hata-shop');

        if ($this->app->runningInConsole()) {
            $this->commands([OrderNumberCommand::class]);
            $this->publishes([__DIR__.'/../config/hata-shop.php' => config_path('hata-shop.php')], 'hata-shop-config');
            // also with Hata's own, which a site publishes on every composer install and update
            $this->publishes([__DIR__.'/../resources/css/shop.css' => public_path('vendor/hata-shop/shop.css')], ['hata-shop-assets', 'hata-assets', 'laravel-assets']);
        }
    }
}
