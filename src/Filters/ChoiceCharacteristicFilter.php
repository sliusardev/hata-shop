<?php

namespace HataShop\Filters;

use HataShop\Models\Variant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A characteristic chosen from values: colour, size, material.
 */
class ChoiceCharacteristicFilter extends ListFilter
{
    use LooksUpCharacteristic;

    public function narrow(Builder $query, mixed $value): void
    {
        $this->lookUp($query, fn (QueryBuilder $rows) => $rows->whereIn('value', (array) $value));
    }

    public function fits(Variant $variant, mixed $value): bool
    {
        return ! $this->isOfVariant() || array_intersect((array) ($variant->characteristics[$this->characteristic()->id] ?? []), (array) $value) !== [];
    }

    protected function tally(GoodsFilter $goods, bool $narrowed): array
    {
        return array_intersect_key($this->found($goods, $narrowed)['values'], $this->characteristic()->choices());
    }

    protected function names(array $values, GoodsFilter $goods): array
    {
        return array_intersect_key($this->characteristic()->choices(), array_flip($values));
    }

    protected function colors(GoodsFilter $goods): array
    {
        return $this->characteristic()->colors();
    }
}
