<?php

namespace HataShop\Support;

use Generator;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicSource;

/**
 * Pages of the shop under one base per language that the sitemap leaves out.
 */
abstract class BasePages extends PublicSource
{
    /**
     * The key of the config that holds the first part of the addresses by language.
     */
    abstract protected function basesKey(): string;

    public function bases(string $locale): array
    {
        $base = config("hata-shop.{$this->basesKey()}")[$locale] ?? null;

        return is_string($base) && $base !== '' ? [$base] : [];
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

    protected function url(string $locale, string $rest = ''): ?string
    {
        $base = $this->bases($locale)[0] ?? null;

        return $base === null ? null : app(ContentLocales::class)->route('content', ['path' => rtrim("{$base}/{$rest}", '/')], $locale);
    }
}
