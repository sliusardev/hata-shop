<?php

namespace HataShop\Support;

use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicLookup;
use Hata\Support\PublicSite\PublicMatch;
use Hata\Support\Seo\PageMeta;
use Hata\Themes\ThemeViews;
use HataShop\Models\Order;
use HataShop\Payment\OrderPayments;
use HataShop\Shop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shop's own pages under one base per language: the cart, the checkout and an order's thank-you page
 * (`/cart/<token>`). Out of search and of every cache.
 */
final class ShopPages extends PrivatePages
{
    public function __construct()
    {
        parent::__construct('shop');
    }

    protected function basesKey(): string
    {
        return 'cart_bases';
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

        return self::unshared($views->response($views->page("shop.{$page}", "hata-shop::site.{$page}"), "hata-shop::site.{$page}", match ($page) {
            'checkout' => ['methods' => Shop::deliveryMethods()->enabled()],
            'thanks' => ['order' => $order?->loadMissing('items'), 'money' => $order === null ? null : app(OrderPayments::class)->forBuyer($order), ...self::account($request)],
            default => [],
        }));
    }

    private function checkout(string $locale): string
    {
        return (string) (config('hata-shop.checkout_segments')[$locale] ?? 'checkout');
    }

    /**
     * What the thank-you page offers: their orders to who is signed in, an account to a guest while sign-up is open.
     *
     * @return array{accountUrl: string|null, registerUrl: string|null}
     */
    private static function account(Request $request): array
    {
        $url = Shop::accountUrl();
        $guest = $request->user() === null;

        return [
            'accountUrl' => $guest ? null : $url,
            'registerUrl' => $guest && $url !== null && config('hata.panel.registration_enabled') && Route::has('register') ? route('register') : null,
        ];
    }
}
