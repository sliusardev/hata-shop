<?php

namespace HataShop\Models;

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
 * @property int $position
 */
class Variant extends Model
{
    protected $table = 'shop_variants';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'units' => 'integer',
            'price' => 'decimal:2',
            'old_price' => 'decimal:2',
            'is_active' => 'boolean',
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
     * How the buyer tells it from the others: "Box of 25 packs", else its label; null when it has neither (the only
     * variant of its product).
     */
    public function name(?string $locale = null): ?string
    {
        return $this->units === null ? $this->label : trans_choice('hata-shop::shop.box', $this->units, [], $locale);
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
