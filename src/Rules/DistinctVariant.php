<?php

namespace HataShop\Rules;

use Closure;
use Hata\Support\Localization\ContentLocales;
use HataShop\Forms\CharacteristicsField;
use HataShop\Models\Variant;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * On the `label` of a variant's row: once a product has more than one active variant, each has a name of its own, or
 * the buyer could not tell them apart. The name is what `Variant::name()` shows, in any
 * content language: a label may read as another's units in one of them.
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

        $names = self::namesOf($rows[$index]);

        if ($names === []) {
            $fail('hata-shop::validation.variant_unnamed')->translate();

            return;
        }

        foreach ($rows as $other => $row) {
            if ((string) $other === $index) {
                return;
            }

            if (array_intersect_assoc(self::namesOf($row), $names) !== []) {
                $fail('hata-shop::validation.variant_repeated')->translate();

                return;
            }
        }
    }

    /**
     * The row's name in each content language, by its code; none for a row without one.
     *
     * @param  array<array-key, mixed>  $row
     * @return array<string, string>
     */
    private static function namesOf(array $row): array
    {
        [$units, $label] = array_map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', [$row['units'] ?? null, $row['label'] ?? null]);
        $variant = new Variant(['units' => $units === '' ? null : (int) $units, 'label' => $label, 'characteristics' => CharacteristicsField::make('characteristics')->ofVariant()->toStorage($row['characteristics'] ?? null)]);
        $names = [];

        foreach (app(ContentLocales::class)->codes() as $code) {
            $names[$code] = mb_strtolower((string) $variant->name($code));
        }

        return array_filter($names, fn (string $name): bool => $name !== '');
    }
}
