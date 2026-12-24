<?php

namespace HataShop\Support;

use Generator;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\PublicSite\PublicSource;
use Hata\Support\Seo\PageMeta;
use Hata\Themes\ThemeViews;
use HataShop\Models\Order;
use HataShop\Shop;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shop's own pages under one base per language: the cart, the checkout and an order's thank-you page
 * (`/cart/<token>`). Out of search and of every cache.
 */
final class ShopPages extends PublicSource
{
    public function __construct()
    {
        parent::__construct('shop');
    }

    public function bases(string $locale): array
    {
        $base = config('hata-shop.cart_bases')[$locale] ?? null;

        return is_string($base) && $base !== '' ? [$base] : [];
    }

    public function cartUrl(string $locale): ?string
    {
        return $this->url($locale);
    }

    public function checkoutUrl(string $locale): ?string
    {
        return $this->url($locale, $this->checkout($locale));
    }

    public function thanksUrl(string $token, string $locale): ?string
    {
        return $this->url($locale, $token);
    }

    /**
     * The thank-you page stays open when the cart is switched off: the order is made.
     */
    public function lookup(string $locale, string $base, string $rest): ?PublicLookup
    {
        $page = match (true) {
            $rest === '' => Hata::features()->active('cart') ? 'cart' : null,
            $rest === $this->checkout($locale) => Hata::features()->active('cart') ? 'checkout' : null,
            preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/D', $rest) === 1 => Order::query()->where('token', $rest)->first(),
            default => null,
        };

        return $page === null ? null : new PublicLookup($this, null, false, $page);
    }

    public function resolve(PublicLookup $lookup, string $locale, ?HataUser $viewer): PublicMatch
    {
        return PublicMatch::list($this, $lookup->list);
    }

    public function respond(PublicMatch $match, Request $request): Response
    {
        $order = $match->list instanceof Order ? $match->list : null;
        $page = $order === null ? (string) $match->list : 'thanks';

        app(ContentLocales::class)->useAlternates($this->alternatesIn(fn (string $code): ?string => match ($page) {
            'cart' => $this->cartUrl($code),
            'checkout' => $this->checkoutUrl($code),
            default => $this->thanksUrl((string) $order?->token, $code),
        }));

        app(PageMeta::class)->setTitle(__("hata-shop::shop.{$page}.title").' - '.site_name())->setNoindex();

        $views = app(ThemeViews::class);
        $response = $views->response($views->page("shop.{$page}", "hata-shop::site.{$page}"), "hata-shop::site.{$page}", match ($page) {
            'checkout' => ['methods' => Shop::deliveryMethods()->enabled()],
            'thanks' => ['order' => $order?->loadMissing('items')],
            default => [],
        });

        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    public function sitemap(array $activeLocales): Generator
    {
        yield from [];
    }

    /**
     * Nothing here is ever in the sitemap, so the finished one may be kept.
     */
    public function sitemapVersion(array $activeLocales): string
    {
        return '';
    }

    private function checkout(string $locale): string
    {
        return (string) (config('hata-shop.checkout_segments')[$locale] ?? 'checkout');
    }

    private function url(string $locale, string $rest = ''): ?string
    {
        $base = $this->bases($locale)[0] ?? null;

        return $base === null ? null : app(ContentLocales::class)->route('content', ['path' => rtrim("{$base}/{$rest}", '/')], $locale);
    }
}
