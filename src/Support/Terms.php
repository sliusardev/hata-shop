<?php

namespace HataShop\Support;

use Hata\Blocks\MenuLink;
use Hata\Support\Localization\ContentLocales;

/**
 * The pages a buyer agrees to by ordering, as the shop's settings name them per language. No query.
 */
final class Terms
{
    /**
     * @return array{terms: ?string, privacy: ?string} the privacy page of Analytics where the shop names none
     */
    public static function links(string $locale): array
    {
        return [
            'terms' => self::link('hata-shop.terms.terms', $locale),
            'privacy' => self::link('hata-shop.terms.privacy', $locale) ?? self::link('hata.analytics.privacy_link', $locale),
        ];
    }

    /**
     * Whether an order is taken only with a tick: asked for, and there is something to agree to.
     */
    public static function needsTick(string $locale): bool
    {
        return (bool) config('hata-shop.terms.tick') && array_filter(self::links($locale)) !== [];
    }

    private static function link(string $setting, string $locale): ?string
    {
        $links = config($setting);

        foreach (is_array($links) ? [$locale, app(ContentLocales::class)->defaultCode()] : [] as $code) {
            $link = $links[$code] ?? null;

            if (is_string($link) && MenuLink::isAllowedUrl(trim($link))) {
                return str_starts_with(trim($link), '/') ? url(trim($link)) : trim($link);
            }
        }

        return null;
    }
}
