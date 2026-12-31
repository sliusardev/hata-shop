<?php

namespace HataShop\Cart;

use Hata\Themes\ThemeViews;

/**
 * A quote as the browser gets it: the numbers, and the lines drawn by the theme (`shop.lines`), else by the package.
 */
final class QuoteAnswer
{
    /**
     * @return array{items: list<array<string, mixed>>, gone: list<int>, count: int, total: string, total_text: string, html: string}
     */
    public static function of(Quote $quote): array
    {
        $views = app(ThemeViews::class);

        return [
            'items' => array_values($quote->lines->map(fn (QuoteLine $line): array => [
                'id' => $line->variant->id,
                'qty' => $line->quantity,
                'title' => $line->title(),
                'variant' => $line->variantName(),
                'sku' => $line->variant->sku,
                'url' => $line->url(),
                'price' => $line->price()->toDecimal(),
                'total' => $line->total()->toDecimal(),
            ])->all()),
            'gone' => $quote->gone,
            'count' => $quote->count(),
            'total' => $quote->total()->toDecimal(),
            'total_text' => $quote->total()->format(),
            'html' => (string) $views->response($views->page('shop.lines', 'hata-shop::site.lines'), 'hata-shop::site.lines', ['quote' => $quote])->getContent(),
        ];
    }
}
