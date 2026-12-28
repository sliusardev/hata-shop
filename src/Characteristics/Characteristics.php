<?php

namespace HataShop\Characteristics;

use HataShop\Enums\CharacteristicKind;
use HataShop\Models\Category;
use HataShop\Models\Characteristic;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * The shop's characteristics, read once a request, in the manager's order: which a category has, and what a product's values
 * mean. The categories are read, once and lightly, only when some characteristic belongs to certain ones.
 */
final class Characteristics
{
    /**
     * @var array<int, Characteristic>|null
     */
    private ?array $all = null;

    /**
     * @var array<int, array{parent: int|null, group: string}>|null
     */
    private ?array $categories = null;

    /**
     * @return array<int, Characteristic> by id
     */
    public function all(): array
    {
        return $this->all ??= Characteristic::query()->orderBy('position')->orderBy('id')->get()->keyBy('id')->all();
    }

    public function find(int|string|null $id): ?Characteristic
    {
        return is_numeric($id) ? $this->all()[(int) $id] ?? null : null;
    }

    public function flush(): void
    {
        $this->all = null;
        $this->categories = null;
    }

    /**
     * What goods of the category have: what belongs to every one, and to it or one above it.
     *
     * @return array<int, Characteristic>
     */
    public function ofCategory(?int $category, ?bool $ofVariant = null): array
    {
        return array_filter($this->all(), fn (Characteristic $characteristic): bool => ($ofVariant === null || $characteristic->of_variant === $ofVariant)
            && ($characteristic->categories === null || ($category !== null && $this->isIn($category, $characteristic->categories))));
    }

    /**
     * The categories whose goods have it, null when all do.
     *
     * @return list<int>|null
     */
    public function categoryIds(Characteristic $characteristic): ?array
    {
        $groups = $characteristic->categories;

        return $groups === null ? null : array_values(array_filter(array_keys($this->categories()), fn (int $id): bool => $this->isIn($id, $groups)));
    }

    /**
     * What is worth keeping of what a form or code gives: known characteristics with known values, each in its own shape.
     *
     * @param  array<array-key, mixed>  $values  by the characteristic's id
     * @return array<int, list<string>|string|true>
     */
    public function clean(array $values, bool $ofVariant): array
    {
        $clean = [];

        foreach ($this->all() as $id => $characteristic) {
            $value = $characteristic->of_variant === $ofVariant ? self::cleanValue($characteristic, $values[$id] ?? null) : null;

            if ($value !== null) {
                $clean[$id] = $value;
            }
        }

        ksort($clean);

        return $clean;
    }

    /**
     * What a product's page tells of it and of the variant chosen, in the manager's order: what is shown and belongs to its
     * category.
     *
     * @return list<Fact>
     */
    public function facts(Product $product, ?Variant $variant = null): array
    {
        $stored = ($product->characteristics ?? []) + ($variant->characteristics ?? []);

        // most shops' most goods: no query
        if ($stored === []) {
            return [];
        }

        $facts = [];

        foreach ($this->ofCategory($product->category_id) as $id => $characteristic) {
            if ($characteristic->is_shown && ($fact = $this->fact($characteristic, $stored[$id] ?? null)) !== null) {
                $facts[] = $fact;
            }
        }

        return $facts;
    }

    /**
     * What a variant is told apart by, in words: "42, black".
     *
     * @param  array<int, mixed>|null  $stored
     */
    public function nameOf(?array $stored, ?string $locale = null): ?string
    {
        if (($stored ?? []) === []) {
            return null;
        }

        $words = [];

        foreach ($this->all() as $id => $characteristic) {
            $fact = $characteristic->of_variant ? $this->fact($characteristic, $stored[$id] ?? null, $locale) : null;

            if ($fact !== null) {
                $words[] = $characteristic->kind === CharacteristicKind::Flag ? Str::lower($fact->name) : $fact->value;
            }
        }

        return $words === [] ? null : implode(', ', $words);
    }

    /**
     * A number as the page's language writes it, with its unit.
     */
    public static function number(string $number, ?string $unit, ?string $locale = null): string
    {
        $text = Number::format((float) $number, maxPrecision: 3, locale: $locale ?? app()->getLocale());

        return $text === false ? $number : trim("{$text} {$unit}");
    }

    private function fact(Characteristic $characteristic, mixed $stored, ?string $locale = null): ?Fact
    {
        $value = self::cleanValue($characteristic, $stored);

        if ($value === null) {
            return null;
        }

        if (! is_array($value)) {
            return new Fact($characteristic->code, $characteristic->label($locale), $value === true
                ? (string) __('hata-shop::shop.characteristics.yes', [], $locale)
                : self::number($value, $characteristic->unitLabel($locale), $locale));
        }

        return new Fact(
            $characteristic->code,
            $characteristic->label($locale),
            implode(', ', array_intersect_key($characteristic->choices($locale), array_flip($value))),
            array_values(array_intersect_key($characteristic->colors(), array_flip($value))),
        );
    }

    /**
     * @return list<string>|string|true|null
     */
    private static function cleanValue(Characteristic $characteristic, mixed $value): array|string|bool|null
    {
        switch ($characteristic->kind) {
            case CharacteristicKind::Flag:
                return filter_var($value, FILTER_VALIDATE_BOOL) ? true : null;
            case CharacteristicKind::Number:
                $number = is_scalar($value) ? str_replace(',', '.', trim((string) $value)) : '';

                return preg_match(self::NUMBER, $number) === 1 ? $number : null;
            case CharacteristicKind::Choice:
                $keys = array_map(strval(...), array_filter((array) $value, is_scalar(...)));
                $known = array_values(array_intersect(array_map(strval(...), array_keys($characteristic->choices())), $keys));

                return $known === [] ? null : ($characteristic->is_multiple ? $known : [$known[0]]);
        }
    }

    /**
     * At most nine digits before the point and three after it.
     */
    public const string NUMBER = '/^-?\d{1,9}([.,]\d{1,3})?$/D';

    /**
     * @param  list<string>  $groups
     */
    private function isIn(int $category, array $groups): bool
    {
        $seen = [];

        // each once, so a loop in the table ends
        for ($next = $category; $next !== null && ! isset($seen[$next]); $next = $this->categories()[$next]['parent'] ?? null) {
            if (in_array($this->categories()[$next]['group'] ?? null, $groups, true)) {
                return true;
            }

            $seen[$next] = true;
        }

        return false;
    }

    /**
     * @return array<int, array{parent: int|null, group: string}>
     */
    private function categories(): array
    {
        return $this->categories ??= Category::withTrashed()->toBase()->get(['id', 'parent_id', 'translation_group'])
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => ['parent' => $row->parent_id === null ? null : (int) $row->parent_id, 'group' => (string) $row->translation_group]])
            ->all();
    }
}
