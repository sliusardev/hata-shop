<?php

namespace HataShop\Filters;

use HataShop\Models\Variant;
use Illuminate\Database\Eloquent\Builder;

/**
 * How many packs a box holds.
 */
class UnitsFilter extends ListFilter
{
    public function isOfVariant(): bool
    {
        return true;
    }

    public function narrow(Builder $query, mixed $value): void
    {
        $query->whereIn($query->qualifyColumn('units'), array_map(intval(...), (array) $value));
    }

    public function fits(Variant $variant, mixed $value): bool
    {
        return in_array((string) $variant->units, (array) $value, true);
    }

    protected function tally(GoodsFilter $goods, bool $narrowed): array
    {
        return $goods->remember('units', $this, $narrowed, fn (): array => $goods->tallyVariants('units', $this, $narrowed));
    }

    protected function names(array $values, GoodsFilter $goods): array
    {
        sort($values, SORT_NUMERIC);
        $names = [];

        foreach ($values as $units) {
            $names[$units] = trans_choice('hata-shop::shop.filters.packs', (int) $units);
        }

        return $names;
    }
}
