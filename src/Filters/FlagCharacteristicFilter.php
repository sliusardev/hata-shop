<?php

namespace HataShop\Filters;

use HataShop\Models\Variant;
use Illuminate\Database\Eloquent\Builder;

/**
 * A characteristic goods have or have not, `<code>=1`: only those that have it. Its value is true.
 */
class FlagCharacteristicFilter extends Filter
{
    use LooksUpCharacteristic;

    public function read(array $query, GoodsFilter $goods): mixed
    {
        return ($query[$this->key] ?? null) === '1' ? true : null;
    }

    public function narrow(Builder $query, mixed $value): void
    {
        $this->lookUp($query, fn () => null);
    }

    public function fits(Variant $variant, mixed $value): bool
    {
        return ! $this->isOfVariant() || ($variant->characteristics[$this->characteristic()->id] ?? false) === true;
    }

    public function offer(GoodsFilter $goods, mixed $value): ?Offer
    {
        $having = $this->found($goods, false)['goods'];

        if ($value === null && ($having === 0 || $having === $goods->total())) {
            return null;
        }

        return new Offer($this->key, $this->getLabel(), 'list', $this->open, $value !== null, [
            new Option($this->key, '1', (string) __('hata-shop::shop.characteristics.yes'), $goods->counts ? $this->found($goods, true)['goods'] : null, $value !== null),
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
