<?php

namespace HataShop\Characteristics;

use HataShop\Models\Characteristic;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The table filters look goods up in: a row for each value of a product's group of translations, or of a variant. It only
 * repeats what the products and variants hold, so filtering is one indexed lookup.
 */
final class CharacteristicIndex
{
    public const string TABLE = 'shop_characteristic_index';

    public function __construct(private readonly Characteristics $characteristics) {}

    /**
     * Makes the rows of a product or a variant what it holds now.
     */
    public function write(Model $record): void
    {
        $variant = $record instanceof Variant ? $record->id : null;
        $group = (string) $record->getAttribute($variant === null ? 'translation_group' : 'product_group');
        $rows = [];

        foreach ($this->characteristics->clean((array) $record->getAttribute('characteristics'), $variant !== null) as $id => $value) {
            $row = ['characteristic_id' => $id, 'product_group' => $group, 'variant_id' => $variant, 'value' => null, 'number' => null];
            $rows = [...$rows, ...is_array($value)
                ? array_map(fn (string $key): array => [...$row, 'value' => $key], $value)
                : [[...$row, 'number' => $value === true ? '1' : $value]]];
        }

        $variant === null
            ? $this->rows()->where('product_group', $group)->whereNull('variant_id')->delete()
            : $this->rows()->where('variant_id', $variant)->delete();
        $this->rows()->insert($rows);
    }

    /**
     * @param  list<string>|null  $values  goods with any of these; null is any value
     */
    public function goodsCount(Characteristic $characteristic, ?array $values = null): int
    {
        return $this->rowsOf($characteristic)->when($values !== null, fn (Builder $rows) => $rows->whereIn('value', (array) $values))->distinct()->count('product_group');
    }

    /**
     * The product is gone for good, in every language.
     */
    public function forgetProduct(string $group): void
    {
        $this->rows()->where('product_group', $group)->delete();
    }

    /**
     * Takes the characteristic off every product and variant.
     */
    public function forget(Characteristic $characteristic): void
    {
        $this->takeOff($characteristic, $this->rowsOf($characteristic), fn (): null => null);
        $this->rowsOf($characteristic)->delete();
    }

    /**
     * Takes the values the characteristic has no more off the goods.
     */
    public function forgetMissing(Characteristic $characteristic): void
    {
        $keys = array_map(strval(...), array_keys($characteristic->choices()));
        $missing = fn (): Builder => $this->rowsOf($characteristic)->whereNotNull('value')->whereNotIn('value', $keys);

        $this->takeOff($characteristic, $missing(), fn (mixed $value): ?array => array_values(array_intersect((array) $value, $keys)) ?: null);
        $missing()->delete();
    }

    /**
     * @param  callable(mixed): mixed  $left  what is left of the value, null for nothing
     */
    private function takeOff(Characteristic $characteristic, Builder $rows, callable $left): void
    {
        $change = function (Model $record) use ($characteristic, $left): void {
            $values = (array) $record->getAttribute('characteristics');
            $values[$characteristic->id] = $left($values[$characteristic->id] ?? null);
            $record->setAttribute('characteristics', array_filter($values, fn (mixed $value): bool => $value !== null) ?: null);
            // the rows of the table go at once, and nothing else of the record has changed
            $record->saveQuietly();
        };

        foreach ($rows->get(['product_group', 'variant_id'])->chunk(500) as $chunk) {
            Variant::query()->whereKey($chunk->pluck('variant_id')->filter()->unique()->all())->each($change);
            Product::withTrashed()->whereIn('translation_group', $chunk->whereNull('variant_id')->pluck('product_group')->unique()->all())->each($change);
        }
    }

    private function rowsOf(Characteristic $characteristic): Builder
    {
        return $this->rows()->where('characteristic_id', $characteristic->id);
    }

    private function rows(): Builder
    {
        return DB::connection((new Characteristic)->getConnectionName())->table(self::TABLE);
    }
}
