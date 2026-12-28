<?php

namespace HataShop\Filters;

use HataShop\Models\Variant;
use Illuminate\Database\Eloquent\Builder;

/**
 * What is sold cheaper than before: a variant with an old price. Its value is true.
 */
class SaleFilter extends Filter
{
    public function isOfVariant(): bool
    {
        return true;
    }

    public function read(array $query, GoodsFilter $goods): mixed
    {
        return ($query[$this->key] ?? null) === '1' ? true : null;
    }

    public function narrow(Builder $query, mixed $value): void
    {
        $query->whereNotNull($query->qualifyColumn('old_price'));
    }

    public function fits(Variant $variant, mixed $value): bool
    {
        return $variant->old_price !== null;
    }

    public function offer(GoodsFilter $goods, mixed $value): ?Offer
    {
        ['goods' => $all, 'sale' => $sale] = $goods->prices(null, false);

        // nothing on sale, or everything: no choice
        if ($value === null && ($sale === 0 || $sale === $all)) {
            return null;
        }

        $count = $goods->counts ? $goods->prices($this, true)['sale'] : null;

        return new Offer($this->key, $this->getLabel(), 'list', $this->open, $value !== null, [
            new Option($this->key, '1', (string) __('hata-shop::shop.filters.sale_only'), $count, $value !== null),
        ]);
    }

    public function toQuery(mixed $value): array
    {
        return [$this->key => '1'];
    }

    public function chosen(GoodsFilter $goods, mixed $value): array
    {
        return [['label' => $this->getLabel(), 'query' => [$this->key => null]]];
    }
}
