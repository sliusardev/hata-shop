<?php

namespace HataShop\Search;

use Hata\Support\Search\ContainsTerm;
use HataShop\Models\Variant;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every word is in what the product is searched by (its title, and what a site makes `searchable()`) or in the article of
 * something sold; first those that have the text as it was typed.
 */
final class DatabaseSearch implements GoodsSearch
{
    private const int WORDS = 6;

    public function narrow(Builder $goods, string $text): void
    {
        foreach (array_slice(array_unique(explode(' ', mb_strtolower($text))), 0, self::WORDS) as $word) {
            $goods->where(function (Builder $either) use ($goods, $word): void {
                ContainsTerm::where($either, $goods->qualifyColumn('search_index'), $word);
                $sold = Variant::query()->select('product_group')->where('is_active', true)->whereNotNull('sku');
                ContainsTerm::where($sold, 'sku', $word, lower: true);
                $either->orWhereIn($goods->qualifyColumn('translation_group'), $sold);
            });
        }
    }

    public function order(Builder $goods, string $text): void
    {
        ContainsTerm::orderFirst($goods, $goods->qualifyColumn('search_index'), $text);
    }
}
