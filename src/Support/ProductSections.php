<?php

namespace HataShop\Support;

use Hata\Models\Media;
use Hata\Support\Content\BodyRenderer;
use Hata\Support\Content\BodySanitizer;
use HataShop\Models\Product;
use Illuminate\Support\HtmlString;

/**
 * The sections of a product's page ready to print: cleaned again as the form cleans them (a row may be written past it,
 * by an import), their pictures read in one query for all of them, none without pictures.
 */
final readonly class ProductSections
{
    public function __construct(private BodySanitizer $sanitizer, private BodyRenderer $renderer) {}

    /**
     * Those with a text, in their order.
     *
     * @param  list<string>  $buttons  the editor's buttons, which say what markup may stay
     * @return list<array{title: string, html: HtmlString}>
     */
    public function of(Product $product, array $buttons): array
    {
        $rows = [];
        $ids = [];

        foreach ($product->sections ?? [] as $row) {
            $text = is_array($row) && is_string($row['text'] ?? null) ? $this->sanitizer->clean($row['text'], $buttons) : null;

            if (blank($text)) {
                continue;
            }

            $rows[] = ['title' => is_string($row['title'] ?? null) ? $row['title'] : '', 'text' => $text];
            array_push($ids, ...$this->sanitizer->mediaIds($text));
        }

        $files = $ids === [] ? collect() : Media::query()->select(Media::PUBLIC_COLUMNS)->whereKey(array_unique($ids))->get()->keyBy('id');

        return array_map(fn (array $row): array => ['title' => $row['title'], 'html' => $this->renderer->render($row['text'], $files)], $rows);
    }
}
