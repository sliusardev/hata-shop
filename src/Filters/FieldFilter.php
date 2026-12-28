<?php

namespace HataShop\Filters;

use HataShop\Models\Variant;
use Illuminate\Database\Eloquent\Builder;

/**
 * A column the site has added to the products or to the variants, declared in `ProductResource::publicFilters()`:
 * `'brand' => FieldFilter::make('brand')->label('Brand')`.
 *
 * Its values are those the goods have; `options()` names them and puts them in order. A `multiple()` column holds a JSON
 * list (a `CheckboxList`); its values are counted in PHP, a row for each product, so it is not for tens of thousands.
 */
class FieldFilter extends ListFilter
{
    private string $column = '';

    private bool $ofVariant = false;

    private bool $multiple = false;

    /**
     * @var array<array-key, string>
     */
    private array $options = [];

    /**
     * @param  string  $key  the name in the address, and of the column unless it is given
     */
    public static function make(string $key, ?string $column = null): static
    {
        $filter = new static($key);
        $filter->column = $column ?? $key;

        return $filter->label(ucfirst(str_replace(['_', '-'], ' ', $key)));
    }

    /**
     * The column is the variants': size, colour.
     */
    public function ofVariant(bool $on = true): static
    {
        $this->ofVariant = $on;

        return $this;
    }

    /**
     * The column holds a list.
     */
    public function multiple(bool $on = true): static
    {
        $this->multiple = $on;

        return $this;
    }

    /**
     * The names of the values, texts or translation keys, in the order they are shown; a value left out is shown last as it
     * is.
     *
     * @param  array<array-key, string>  $options
     */
    public function options(array $options): static
    {
        $this->options = $options;

        return $this;
    }

    public function isOfVariant(): bool
    {
        return $this->ofVariant;
    }

    public function narrow(Builder $query, mixed $value): void
    {
        $column = $query->qualifyColumn($this->column);

        if (! $this->multiple) {
            $query->whereIn($column, (array) $value);

            return;
        }

        $query->where(function (Builder $query) use ($column, $value): void {
            foreach ((array) $value as $one) {
                $query->orWhereJsonContains($column, $one);

                // a list of numbers holds 5, not "5"
                if (preg_match('/^-?\d{1,18}$/D', (string) $one) === 1) {
                    $query->orWhereJsonContains($column, (int) $one);
                }
            }
        });
    }

    public function fits(Variant $variant, mixed $value): bool
    {
        return ! $this->ofVariant || array_intersect($this->valuesOf($variant->getAttribute($this->column)), (array) $value) !== [];
    }

    protected function tally(GoodsFilter $goods, bool $narrowed): array
    {
        return $goods->remember("field:{$this->key}", $this, $narrowed, fn (): array => match (true) {
            $this->multiple => $this->tallyLists($goods, $narrowed),
            $this->ofVariant => $goods->tallyVariants($this->column, $this, $narrowed),
            default => $goods->tallyProducts($this->column, $this, $narrowed),
        });
    }

    protected function names(array $values, GoodsFilter $goods): array
    {
        $names = [];

        foreach ($this->options as $value => $name) {
            if (in_array((string) $value, $values, true)) {
                $names[$value] = (string) __($name);
            }
        }

        $rest = array_filter($values, fn (string $value): bool => ! isset($names[$value]));
        natcasesort($rest);

        return $names + array_combine($rest, $rest);
    }

    /**
     * @return array<array-key, int>
     */
    private function tallyLists(GoodsFilter $goods, bool $narrowed): array
    {
        $query = $this->ofVariant ? $goods->variants($this, $narrowed) : $goods->products($this, $narrowed);
        $rows = $query->toBase()
            ->select([$query->qualifyColumn($this->column).' as value', $goods->productKey().' as product'])
            ->whereNotNull($query->qualifyColumn($this->column))
            ->cursor();
        $products = [];

        foreach ($rows as $row) {
            foreach ($this->valuesOf($row->value) as $value) {
                $products[$value][$row->product] = true;
            }
        }

        return array_map(count(...), $products);
    }

    /**
     * @return list<string>
     */
    private function valuesOf(mixed $stored): array
    {
        if ($this->multiple && is_string($stored)) {
            $stored = json_decode($stored, true);
        }

        $values = array_filter(is_array($stored) ? $stored : [$stored], fn (mixed $value): bool => is_scalar($value) && $value !== '');

        return array_values(array_map(GoodsFilter::text(...), $values));
    }
}
