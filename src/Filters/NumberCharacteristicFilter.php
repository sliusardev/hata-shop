<?php

namespace HataShop\Filters;

use HataShop\Characteristics\Characteristics;
use HataShop\Models\Variant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A characteristic that is a number, `<code>[min]` to `<code>[max]`. Its value is the pair of numbers as texts.
 */
class NumberCharacteristicFilter extends Filter
{
    use LooksUpCharacteristic;

    public function read(array $query, GoodsFilter $goods): mixed
    {
        $asked = is_array($query[$this->key] ?? null) ? $query[$this->key] : [];
        $min = self::number($asked['min'] ?? null);
        $max = self::number($asked['max'] ?? null);

        if ($min !== null && $max !== null && (float) $min > (float) $max) {
            [$min, $max] = [$max, $min];
        }

        return $min === null && $max === null ? null : ['min' => $min, 'max' => $max];
    }

    public function narrow(Builder $query, mixed $value): void
    {
        [$min, $max] = self::bounds($value);
        $this->lookUp($query, fn (QueryBuilder $rows) => $rows
            ->when($min !== null, fn (QueryBuilder $rows) => $rows->where('number', '>=', $min))
            ->when($max !== null, fn (QueryBuilder $rows) => $rows->where('number', '<=', $max)));
    }

    public function fits(Variant $variant, mixed $value): bool
    {
        if (! $this->isOfVariant()) {
            return true;
        }

        [$min, $max] = self::bounds($value);
        $number = $variant->characteristics[$this->characteristic()->id] ?? null;

        return is_numeric($number) && ($min === null || (float) $number >= (float) $min) && ($max === null || (float) $number <= (float) $max);
    }

    public function offer(GoodsFilter $goods, mixed $value): ?Offer
    {
        ['lowest' => $lowest, 'highest' => $highest] = $this->found($goods, false);

        if ($value === null && $lowest === $highest) {
            return null;
        }

        [$min, $max] = self::bounds($value);
        $unit = $this->characteristic()->unitLabel();

        return new Offer(
            $this->key, $this->getLabel(), 'range', $this->open, $value !== null,
            from: $min, to: $max, lowest: $lowest, highest: $highest,
            fromName: "{$this->key}[min]", toName: "{$this->key}[max]", unit: $unit === '' ? null : $unit,
        );
    }

    public function toQuery(mixed $value): array
    {
        [$min, $max] = self::bounds($value);

        return [$this->key => array_filter(['min' => $min, 'max' => $max], fn (?string $number): bool => $number !== null)];
    }

    public function chosen(GoodsFilter $goods, mixed $value): array
    {
        [$min, $max] = self::bounds($value);
        $unit = $this->characteristic()->unitLabel();
        $text = fn (string $number): string => Characteristics::number($number, $unit);
        $label = match (true) {
            $min !== null && $max !== null => Characteristics::number($min, null).' – '.$text($max),
            $min !== null => (string) __('hata-shop::shop.filters.from', ['value' => $text($min)]),
            default => (string) __('hata-shop::shop.filters.to', ['value' => $text((string) $max)]),
        };

        return [['label' => $this->getLabel().': '.$label, 'query' => [$this->key => null]]];
    }

    /**
     * @return array{string|null, string|null}
     */
    private static function bounds(mixed $value): array
    {
        $bound = fn (string $name): ?string => is_array($value) && is_string($value[$name] ?? null) ? $value[$name] : null;

        return [$bound('min'), $bound('max')];
    }

    private static function number(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match(Characteristics::NUMBER, $value) === 1 ? str_replace(',', '.', $value) : null;
    }
}
