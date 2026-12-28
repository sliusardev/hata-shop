<?php

namespace HataShop\Filters;

use HataShop\Models\Variant;
use HataShop\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * The price of what is sold, from `min` to `max`, either of them alone too. Its value is the pair of amounts.
 */
class PriceFilter extends Filter
{
    public function parameters(): array
    {
        return ['min', 'max'];
    }

    public function isOfVariant(): bool
    {
        return true;
    }

    public function read(array $query, GoodsFilter $goods): mixed
    {
        $min = self::money($query['min'] ?? null);
        $max = self::money($query['max'] ?? null);

        if ($min !== null && $max !== null && $min->minor > $max->minor) {
            [$min, $max] = [$max, $min];
        }

        return $min === null && $max === null ? null : ['min' => $min, 'max' => $max];
    }

    public function narrow(Builder $query, mixed $value): void
    {
        [$min, $max] = self::bounds($value);
        $column = $query->qualifyColumn('price');

        $query->when($min !== null, fn (Builder $query) => $query->where($column, '>=', $min?->toDecimal()))
            ->when($max !== null, fn (Builder $query) => $query->where($column, '<=', $max?->toDecimal()));
    }

    public function fits(Variant $variant, mixed $value): bool
    {
        [$min, $max] = self::bounds($value);
        $price = $variant->price()->minor;

        return ($min === null || $price >= $min->minor) && ($max === null || $price <= $max->minor);
    }

    public function offer(GoodsFilter $goods, mixed $value): ?Offer
    {
        ['lowest' => $lowest, 'highest' => $highest] = $goods->prices(null, false);

        if ($value === null && $lowest === $highest) {
            return null;
        }

        [$min, $max] = self::bounds($value);

        return new Offer(
            $this->key, $this->getLabel(), 'range', $this->open, $value !== null,
            from: self::typed($min), to: self::typed($max),
            lowest: self::typed($lowest === null ? null : Money::fromDecimal($lowest)), highest: self::typed($highest === null ? null : Money::fromDecimal($highest)),
            fromName: 'min', toName: 'max',
        );
    }

    public function toQuery(mixed $value): array
    {
        [$min, $max] = self::bounds($value);

        return ['min' => self::typed($min), 'max' => self::typed($max)];
    }

    public function chosen(GoodsFilter $goods, mixed $value): array
    {
        [$min, $max] = self::bounds($value);
        $label = match (true) {
            $min !== null && $max !== null => $min->format().' – '.$max->format(),
            $min !== null => (string) __('hata-shop::shop.filters.from', ['value' => $min->format()]),
            default => (string) __('hata-shop::shop.filters.to', ['value' => (string) $max?->format()]),
        };

        return [['label' => $label, 'query' => ['min' => null, 'max' => null]]];
    }

    /**
     * @return array{Money|null, Money|null}
     */
    public static function bounds(mixed $value): array
    {
        $bound = fn (string $name): ?Money => is_array($value) && ($value[$name] ?? null) instanceof Money ? $value[$name] : null;

        return [$bound('min'), $bound('max')];
    }

    /**
     * As a buyer types it: `500`, `99.50`.
     */
    private static function typed(?Money $money): ?string
    {
        return $money === null ? null : (string) preg_replace('/\.00$/D', '', $money->toDecimal());
    }

    private static function money(mixed $value): ?Money
    {
        $value = is_string($value) ? str_replace([',', ' ', "\u{a0}"], ['.', '', ''], $value) : '';

        return preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $value) === 1 ? Money::fromDecimal($value) : null;
    }
}
