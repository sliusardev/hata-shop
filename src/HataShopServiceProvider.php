<?php

namespace HataShop;

use Hata\Features\Feature;
use Hata\Hata;
use Hata\Support\Settings\SiteSettings;
use HataShop\Console\OrderNumberCommand;
use HataShop\Delivery\DeliveryMethods;
use HataShop\Events\OrderCorrected;
use HataShop\Events\OrderPlaced;
use HataShop\Listeners\RingTheBell;
use HataShop\Listeners\SendOrderMessages;
use HataShop\Messages\OrderForCustomer;
use HataShop\Messages\OrderForTeam;
use HataShop\Models\Order;
use HataShop\Payment\PaymentMethods;
use HataShop\Support\Catalogue;
use HataShop\Support\ShopPages;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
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
        $this->app->singleton(PaymentMethods::class);
        $this->app->singleton(ShopPages::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'hata-shop');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'hata-shop');
        $this->loadRoutesFrom(__DIR__.'/../routes/shop.php');

        Event::listen(OrderPlaced::class, RingTheBell::class);
        Event::listen([OrderPlaced::class, OrderCorrected::class], SendOrderMessages::class);
        Relation::morphMap(['shop_order' => Order::class]);
        Hata::outbox()->add(OrderForTeam::class)->add(OrderForCustomer::class);

        // after every provider's boot(), so a method a site adds has its setting too
        $this->app->booted(function (): void {
            $settings = $this->app->make(SiteSettings::class)
                ->define('shop_delivery', 'hata-shop.delivery', 'array')
                ->define('shop_payment', 'hata-shop.payment', 'array')
                ->define('shop_nova_poshta_key', 'hata-shop.nova_poshta.key', encrypted: true)
                ->define('shop_phones', 'hata-shop.phones');

            foreach ($this->app->make(PaymentMethods::class)->all() as $method) {
                $settings->define("shop_payment_{$method->key}", "hata-shop.payment_instructions.{$method->key}", 'array');
            }
        });

        Hata::publicSources()->add($this->app->make(ShopPages::class));
        Hata::features()->category('shop', 'hata-shop::features.category', order: 20);
        Hata::features()->add(Feature::make('cart')->label('hata-shop::features.cart.label')->description('hata-shop::features.cart.description')->category('shop')->order(10));
        Hata::features()->add(Feature::make('quick-order')->label('hata-shop::features.quick_order.label')->description('hata-shop::features.quick_order.description')->category('shop')->order(20));

        if ($this->app->runningInConsole()) {
            $this->commands([OrderNumberCommand::class]);
            $this->publishes([__DIR__.'/../config/hata-shop.php' => config_path('hata-shop.php')], 'hata-shop-config');
            // also with Hata's own, which a site publishes on every composer install and update
            $this->publishes([
                __DIR__.'/../resources/css/shop.css' => public_path('vendor/hata-shop/shop.css'),
                __DIR__.'/../resources/js/shop.js' => public_path('vendor/hata-shop/shop.js'),
            ], ['hata-shop-assets', 'hata-assets', 'laravel-assets']);
        }
    }
}
