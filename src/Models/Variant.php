<?php

namespace HataShop\Models;

use HataShop\Characteristics\Characteristics;
use HataShop\Models\Concerns\HasCharacteristics;
use HataShop\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a product is sold as: a box of so many packs, or anything a label names, with its price. It belongs to the
 * product's group of translations, so a price is entered once for all languages.
 *
 * @property int $id
 * @property string $product_group
 * @property string|null $sku
 * @property int|null $units
 * @property string|null $label
 * @property string $price
 * @property string|null $old_price
 * @property bool $is_active
 * @property bool $in_stock
 * @property array<int, mixed>|null $characteristics
 * @property int $position
 */
class Variant extends Model
{
    use HasCharacteristics;

    protected $table = 'shop_variants';

    protected $guarded = ['id'];

    protected $attributes = ['in_stock' => true];

    protected function casts(): array
    {
        return [
            'units' => 'integer',
            'price' => 'decimal:2',
            'old_price' => 'decimal:2',
            'is_active' => 'boolean',
            'in_stock' => 'boolean',
        ];
    }

    /**
     * The product in each of its languages, a deleted one too: an old order still shows its picture.
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'translation_group', 'product_group')->withTrashed()->orderBy('id');
    }

    /**
     * How the buyer tells it from the others: its label, else the packs of its box and the characteristics it has ("Box of
     * 25 packs", "42, black"); null when it has none of them (the only variant of its product).
     */
    public function name(?string $locale = null): ?string
    {
        if ($this->units === null && filled($this->label)) {
            return $this->label;
        }

        $words = array_filter([
            $this->units === null ? null : trans_choice('hata-shop::shop.box', $this->units, [], $locale),
            app(Characteristics::class)->nameOf($this->characteristics, $locale),
        ], filled(...));

        return $words === [] ? $this->label : implode(', ', $words);
    }

    public function price(): Money
    {
        return Money::fromDecimal($this->price);
    }

    /**
     * The price of one pack of the box, rounded to a minor unit; null for a variant that is not a box of several.
     */
    public function unitPrice(): ?Money
    {
        return $this->units === null || $this->units < 2 ? null : $this->price()->per($this->units);
    }

    public function oldPrice(): ?Money
    {
        return $this->old_price === null ? null : Money::fromDecimal($this->old_price);
    }
}
