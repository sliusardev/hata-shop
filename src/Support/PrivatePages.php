<?php

namespace HataShop\Support;

use Generator;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\PublicSite\PublicSource;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages of the shop under one base per language that are one visitor's own: out of search and of every cache.
 */
abstract class PrivatePages extends PublicSource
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

    /**
     * @template TResponse of Response
     *
     * @param  TResponse  $response
     * @return TResponse
     */
    protected static function unshared(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
