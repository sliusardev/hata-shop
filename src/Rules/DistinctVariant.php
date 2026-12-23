<?php

namespace HataShop\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * On the `label` of a variant's row: once a product has more than one active variant, each has a name of its own, or
 * the buyer could not tell them apart. The name is what `Variant::name()` shows: the units, else the label.
 */
final class DistinctVariant implements DataAwareRule, ValidationRule
{
    /**
     * Run for an empty label too.
     */
    public bool $implicit = true;

    /**
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $at = Str::beforeLast($attribute, '.');
        $index = Str::afterLast($at, '.');
        $rows = Arr::where((array) Arr::get($this->data, Str::beforeLast($at, '.')), fn (mixed $row): bool => is_array($row) && filter_var($row['is_active'] ?? true, FILTER_VALIDATE_BOOL));

        if (count($rows) < 2 || ! isset($rows[$index])) {
            return;
        }

        $name = self::nameOf($rows[$index]);

        if ($name === '') {
            $fail('hata-shop::validation.variant_unnamed')->translate();

            return;
        }

        foreach ($rows as $other => $row) {
            if ((string) $other === $index) {
                return;
            }

            if (self::nameOf($row) === $name) {
                $fail('hata-shop::validation.variant_repeated')->translate();

                return;
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private static function nameOf(array $row): string
    {
        [$units, $label] = array_map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', [$row['units'] ?? null, $row['label'] ?? null]);

        // apart from a label that is a number
        return $units !== '' ? 'units:'.(int) $units : mb_strtolower($label);
    }
}
