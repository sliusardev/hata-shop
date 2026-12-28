<?php

namespace HataShop\Filters;

use Closure;
use HataShop\Characteristics\CharacteristicIndex;
use HataShop\Characteristics\Characteristics;
use HataShop\Models\Characteristic;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use LogicException;

/**
 * A filter by a characteristic a manager made: it finds the goods in the characteristics' index.
 *
 * @phpstan-require-extends Filter
 */
trait LooksUpCharacteristic
{
    private ?Characteristic $characteristic = null;

    public static function of(Characteristic $characteristic): static
    {
        $filter = new static($characteristic->code);
        $filter->characteristic = $characteristic;

        return $filter->label($characteristic->label());
    }

    public function isOfVariant(): bool
    {
        return $this->characteristic()->of_variant;
    }

    public function characteristicId(): int
    {
        return $this->characteristic()->id;
    }

    private function characteristic(): Characteristic
    {
        return $this->characteristic ?? throw new LogicException("The filter [{$this->key}] is made with of().");
    }

    /**
     * Keeps the goods, or the variants, that have a row of the index the closure agrees to.
     *
     * @param  Builder<Model>|Builder<Variant>  $query
     * @param  Closure(QueryBuilder): mixed  $rows
     */
    private function lookUp(Builder $query, Closure $rows): void
    {
        $ofVariant = $this->isOfVariant();
        $found = $query->getConnection()->table(CharacteristicIndex::TABLE)->select($ofVariant ? 'variant_id' : 'product_group')
            ->where('characteristic_id', $this->characteristic()->id)
            ->when(! $ofVariant, fn (QueryBuilder $index) => $index->whereNull('variant_id'))
            ->when($ofVariant, fn (QueryBuilder $index) => $index->whereNotNull('variant_id'));
        $rows($found);

        // goods moved to a category without the characteristic keep the value, but it is theirs no more
        $categories = app(Characteristics::class)->categoryIds($this->characteristic());

        if ($categories !== null) {
            $found->whereIn('product_group', Product::query()->toBase()->select('translation_group')->whereIn('category_id', $categories));
        }

        $query->whereIn($query->qualifyColumn($ofVariant ? 'id' : 'translation_group'), $found);
    }

    /**
     * @return array{values: array<array-key, int>, goods: int, lowest: string|null, highest: string|null}
     */
    private function found(GoodsFilter $goods, bool $narrowed): array
    {
        return $goods->characteristics($this, $narrowed)[$this->characteristic()->id] ?? ['values' => [], 'goods' => 0, 'lowest' => null, 'highest' => null];
    }
}
