<?php

namespace HataShop;

use Hata\Contracts\HataUser;
use Hata\Events\PaymentChanged;
use Hata\Features\Feature;
use Hata\Hata;
use Hata\Models\PaymentGateway;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Settings\SiteSettings;
use HataShop\Characteristics\CharacteristicIndex;
use HataShop\Characteristics\Characteristics;
use HataShop\Console\OrderNumberCommand;
use HataShop\Delivery\DeliveryMethods;
use HataShop\Events\OrderCorrected;
use HataShop\Events\OrderPlaced;
use HataShop\Listeners\RecordPayment;
use HataShop\Listeners\RingTheBell;
use HataShop\Listeners\SendOrderMessages;
use HataShop\Messages\OrderForCustomer;
use HataShop\Messages\OrderForTeam;
use HataShop\Messages\OrderHeld;
use HataShop\Messages\OrderPaid;
use HataShop\Messages\OrderPaymentDue;
use HataShop\Models\Order;
use HataShop\Payment\Gateways;
use HataShop\Payment\PaymentMethods;
use HataShop\Search\DatabaseSearch;
use HataShop\Search\GoodsSearch;
use HataShop\Support\AccountPages;
use HataShop\Support\Catalogue;
use HataShop\Support\SearchPages;
use HataShop\Support\ShopPages;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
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
        $this->app->scoped(Characteristics::class);
        $this->app->scoped(CharacteristicIndex::class);
        $this->app->singleton(DeliveryMethods::class);
        $this->app->singleton(PaymentMethods::class);
        $this->app->singleton(ShopPages::class);
        $this->app->singleton(AccountPages::class);
        $this->app->singleton(SearchPages::class);
        $this->app->bindIf(GoodsSearch::class, DatabaseSearch::class);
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
        Hata::outbox()->add(OrderForTeam::class)->add(OrderForCustomer::class)
            ->add(OrderPaymentDue::class)->add(OrderPaid::class)->add(OrderHeld::class);
        Event::listen(PaymentChanged::class, RecordPayment::class);
        PaymentGateway::saved(Gateways::forget(...));
        PaymentGateway::deleted(Gateways::forget(...));

        $this->app->make(SiteSettings::class)
            ->define('shop_delivery', 'hata-shop.delivery', 'array')
            ->define('shop_payment', 'hata-shop.payment', 'array')
            ->define('shop_phones', 'hata-shop.phones')
            ->define('shop_bot_check', 'hata-shop.bot_check', 'bool')
            ->define('shop_terms_link', 'hata-shop.terms.terms', 'array')
            ->define('shop_privacy_link', 'hata-shop.terms.privacy', 'array')
            ->define('shop_terms_tick', 'hata-shop.terms.tick', 'bool')
            ->define('shop_filters', 'hata-shop.catalogue.filters', 'array')
            ->define('shop_filter_counts', 'hata-shop.catalogue.filter_counts', 'bool')
            ->define('shop_sorts', 'hata-shop.catalogue.sorts', 'array')
            ->define('shop_sort', 'hata-shop.catalogue.sort')
            ->define('shop_per_page', 'hata-shop.catalogue.per_page', 'int')
            ->define('shop_unsold', 'hata-shop.catalogue.unsold', 'bool');
        // each method defines its own settings as it is added
        $this->app->make(DeliveryMethods::class);
        $this->app->make(PaymentMethods::class);

        Hata::publicSources()->add($this->app->make(ShopPages::class))->add($this->app->make(AccountPages::class))->add($this->app->make(SearchPages::class));
        Hata::homeUsing(self::home(...));
        Hata::features()->category('shop', 'hata-shop::features.category', order: 20);
        Hata::features()->add(Feature::make('cart')->label('hata-shop::features.cart.label')->description('hata-shop::features.cart.description')->category('shop')->order(10));
        Hata::features()->add(Feature::make('quick-order')->label('hata-shop::features.quick_order.label')->description('hata-shop::features.quick_order.description')->category('shop')->order(20));
        Hata::features()->add(Feature::make('goods-search')->label('hata-shop::features.goods_search.label')->description('hata-shop::features.goods_search.description')->category('shop')->order(25));
        // off until the owner opens sign-up
        Hata::features()->add(Feature::make('customer-accounts')->label('hata-shop::features.customer_accounts.label')->description('hata-shop::features.customer_accounts.description')->category('shop')->default(false)->order(30));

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

    /**
     * Where a buyer lands after signing in: their orders, in the language of the page they last saw. A site that wants them
     * elsewhere calls `Hata::homeUsing()` itself.
     */
    private static function home(HataUser $user, Request $request): ?string
    {
        $locales = app(ContentLocales::class);
        $seen = $request->hasSession() ? $request->session()->get(ContentLocales::SESSION_KEY) : null;

        return app(AccountPages::class)->ordersUrl(is_string($seen) && $locales->isActive($seen) ? $seen : $locales->activeCodes()[0]);
    }
}
