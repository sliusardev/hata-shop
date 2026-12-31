<?php

namespace HataShop;

use Closure;
use Hata\Contracts\BotCheck;
use Hata\Hata;
use Hata\Resources\Resource;
use HataShop\Delivery\DeliveryMethods;
use HataShop\Http\Middleware\KnowsBuyer;
use HataShop\Models\Product;
use HataShop\Payment\PaymentMethods;
use HataShop\Resources\CategoryResource;
use HataShop\Resources\CharacteristicResource;
use HataShop\Resources\OrderResource;
use HataShop\Resources\ProductResource;
use HataShop\Support\AccountPages;
use HataShop\Support\Catalogue;
use HataShop\Support\Recommendations;
use HataShop\Support\SearchPages;
use HataShop\Support\ShopPages;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * The package's front door: what a site has configured.
 */
final class Shop
{
    /**
     * The package's own resources, by the names the config replaces them under.
     *
     * @var array<string, class-string<resource>>
     */
    private const array RESOURCES = [
        'categories' => CategoryResource::class,
        'products' => ProductResource::class,
        'characteristics' => CharacteristicResource::class,
        'orders' => OrderResource::class,
    ];

    /**
     * The goods shown under a product: those picked in it, else those of its category.
     *
     * @return Collection<int, Product>
     */
    public static function related(Product $product, int $limit = 4): Collection
    {
        return app(Recommendations::class)->related($product, $limit);
    }

    /**
     * The best sellers: the marked goods, then the most ordered of late.
     *
     * @return Collection<int, Product>
     */
    public static function popular(int $limit = 4): Collection
    {
        return app(Recommendations::class)->popular($limit);
    }

    /**
     * The class of a resource: the site's from `hata-shop.resources`, else the package's.
     *
     * @return class-string<resource>
     *
     * @throws InvalidArgumentException when the name is unknown, or the site's class does not extend the package's
     */
    public static function resource(string $name): string
    {
        $own = self::RESOURCES[$name] ?? throw new InvalidArgumentException("The shop has no resource [{$name}]; it has: ".implode(', ', array_keys(self::RESOURCES)).'.');
        $class = config("hata-shop.resources.{$name}") ?? $own;

        if (! is_string($class) || ! is_a($class, $own, true)) {
            throw new InvalidArgumentException("hata-shop.resources.{$name} must be [{$own}] or a class that extends it.");
        }

        return $class;
    }

    /**
     * The catalogue's tree as the page's visitor sees it, with the number of products in each category.
     */
    public static function catalogue(): Catalogue
    {
        return app(Catalogue::class);
    }

    /**
     * The delivery methods, for a provider's `boot()`: `Shop::deliveryMethods()->add(new Courier)`.
     */
    public static function deliveryMethods(): DeliveryMethods
    {
        return app(DeliveryMethods::class);
    }

    /**
     * The payment methods, for a provider's `boot()`: `Shop::paymentMethods()->add(new Instalments('parts'))`.
     */
    public static function paymentMethods(): PaymentMethods
    {
        return app(PaymentMethods::class);
    }

    /**
     * Whether anything can be ordered in the page's language: from the cart or at once.
     */
    public static function sells(): bool
    {
        return (Hata::features()->active('cart') || Hata::features()->active('quick-order'))
            // the thank-you page has its address
            && app(ShopPages::class)->cartUrl(app()->getLocale()) !== null;
    }

    /**
     * The cart in the page's language; null while the cart is switched off, or in a language without one.
     */
    public static function cartUrl(): ?string
    {
        return Hata::features()->active('cart') ? app(ShopPages::class)->cartUrl(app()->getLocale()) : null;
    }

    /**
     * The checkout, as `cartUrl()`.
     */
    public static function checkoutUrl(): ?string
    {
        return Hata::features()->active('cart') ? app(ShopPages::class)->checkoutUrl(app()->getLocale()) : null;
    }

    /**
     * The search of goods in the page's language, for a link or a form of a layout; null while it is switched off, or in a
     * language without one.
     */
    public static function searchUrl(): ?string
    {
        return app(SearchPages::class)->searchUrl(app()->getLocale());
    }

    /**
     * The buyer's account in the page's language, the same link for a guest, who is asked to sign in there; null while the shop
     * has no accounts, or in a language without one.
     */
    public static function accountUrl(): ?string
    {
        return app(AccountPages::class)->ordersUrl(app()->getLocale());
    }

    /**
     * Where the shop's phones come from, for a provider's `boot()`: `Shop::phonesUsing(fn () => ['+380 …'])`. Asked only
     * by a page that prints them.
     *
     * @param  Closure(): iterable<string>  $phones
     */
    public static function phonesUsing(Closure $phones): void
    {
        app()->instance('hata-shop.phones', $phones);
    }

    /**
     * Whether the site gives the phones in code, so the shop's settings do not ask for them.
     */
    public static function phonesInCode(): bool
    {
        return app()->bound('hata-shop.phones');
    }

    /**
     * The phones a buyer may order by, as they are written.
     *
     * @return list<string>
     */
    public static function phones(): array
    {
        $phones = self::phonesInCode()
            ? app('hata-shop.phones')()
            : preg_split('/[\n,;]+/', (string) config('hata-shop.phones'));

        return array_values(array_filter(array_map(fn (mixed $phone): string => is_string($phone) ? trim($phone) : '', [...$phones]), filled(...)));
    }

    /**
     * The address of the stylesheet of the package's own pages, new with every change of the file.
     */
    public static function stylesheet(): string
    {
        return self::asset('css/shop.css');
    }

    /**
     * @param  string  $file  below `resources/`; a site has it in `public/vendor/hata-shop`
     */
    private static function asset(string $file): string
    {
        return asset('vendor/hata-shop/'.basename($file)).'?v='.hash_file('xxh32', __DIR__."/../resources/{$file}");
    }

    /**
     * The shop's script with what it needs to know of the page's language, for a layout's head; nothing in a language where
     * nothing can be ordered. A theme prints it once: `{{ HataShop\Shop::scripts() }}`.
     */
    public static function scripts(): HtmlString
    {
        $locale = app()->getLocale();

        if (! self::sells()) {
            return new HtmlString('');
        }

        $config = [
            'currency' => self::currency(),
            'quote' => route('hata-shop.quote', ['locale' => $locale]),
            'orders' => route('hata-shop.orders', ['locale' => $locale]),
            'delivery' => url("/_shop/{$locale}/delivery"),
            // what fills in the order form; a guest's page does not ask
            ...KnowsBuyer::filledIn() === null ? [] : ['buyer' => route('hata-shop.buyer', ['locale' => $locale])],
            'text' => [
                'added' => __('hata-shop::shop.add.added'),
                'full' => __('hata-shop::shop.add.full'),
                'sending' => __('hata-shop::shop.checkout.sending'),
                'failed' => __('hata-shop::shop.errors.failed'),
                'quote' => __('hata-shop::shop.errors.quote'),
                'gone' => __('hata-shop::shop.errors.gone'),
                'changed' => __('hata-shop::shop.errors.changed'),
            ],
        ];

        return new HtmlString('<script src="'.e(self::asset('js/shop.js')).'" defer data-hata-shop="'.e(json_encode($config, JSON_THROW_ON_ERROR)).'"></script>');
    }

    /**
     * Whether an order is taken only from who passes the check for robots.
     */
    public static function asksBotCheck(): bool
    {
        return (bool) config('hata-shop.bot_check') && app(BotCheck::class)->isActive();
    }

    /**
     * The widget of that check, inside an order form; nothing while it is not asked.
     */
    public static function botCheck(): Htmlable
    {
        return self::asksBotCheck() ? app(BotCheck::class)->widget('order') : new HtmlString('');
    }

    /**
     * The one currency of every price, an ISO 4217 code.
     */
    public static function currency(): string
    {
        return (string) config('hata-shop.currency', 'UAH');
    }
}
