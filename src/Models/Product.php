<?php

namespace HataShop\Models;

use Hata\Enums\EntryStatus;
use Hata\Models\Media;
use Hata\Resources\Concerns\HasPublicAddress;
use Hata\Resources\Concerns\Publishable;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Concerns\Translatable;
use HataShop\Characteristics\CharacteristicIndex;
use HataShop\Models\Concerns\HasCharacteristics;
use HataShop\Models\Concerns\HasPosition;
use HataShop\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A product of the catalogue, a record per language in a category of that language. What it is sold as and for how much
 * are its variants, one set for all its languages.
 *
 * @property int $id
 * @property int|null $category_id
 * @property string $title
 * @property string|null $summary
 * @property string|null $body
 * @property array<int, mixed>|null $sections rows of `title` and `text`
 * @property int|null $image_id
 * @property list<int>|null $gallery
 * @property int|null $weight_g
 * @property bool $is_featured
 * @property list<string>|null $related translation groups
 * @property array<int, mixed>|null $characteristics
 * @property int $position
 * @property string $locale
 * @property string $translation_group
 * @property EntryStatus $status
 * @property Carbon|null $published_at
 * @property string|null $slug
 * @property string|null $path
 * @property Carbon|null $deleted_at
 * @property-read Category|null $category
 * @property-read Media|null $image
 * @property-read Collection<int, Variant> $variants
 */
class Product extends Model
{
    // after Translatable: the group is set first
    use HasCharacteristics;
    use HasPosition;
    use HasPublicAddress;
    use Publishable;
    use Searchable;
    use SoftDeletes;
    use Translatable;

    protected $table = 'shop_products';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // the admin writes the whole index; a product made in code is found by its title at least
        static::creating(function (self $product): void {
            if (blank($product->getAttribute('search_index'))) {
                $product->fillSearchIndex([$product->title]);
            }
        });
        static::forceDeleted(function (self $product): void {
            if (static::withTrashed()->where('translation_group', $product->translation_group)->doesntExist()) {
                app(CharacteristicIndex::class)->forgetProduct($product->translation_group);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'sections' => 'array',
            'gallery' => 'array',
            'weight_g' => 'integer',
            'is_featured' => 'boolean',
            'related' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * The picture as the admin shows it, whatever the page's rules for a public one.
     *
     * @return BelongsTo<Media, $this>
     */
    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }

    /**
     * The variants of the product's group of translations: the same rows from every language.
     *
     * @return HasMany<Variant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class, 'product_group', 'translation_group')->orderBy('position')->orderBy('id');
    }

    /**
     * What is sold now, from the loaded relation.
     *
     * @return Collection<int, Variant>
     */
    public function activeVariants(): Collection
    {
        return $this->variants->where('is_active', true)->values();
    }

    /**
     * @return Collection<int, Variant>
     */
    public function inStockVariants(): Collection
    {
        return $this->activeVariants()->where('in_stock', true)->values();
    }

    /**
     * The variant a page opens with: the first in stock, else the first active one; null when nothing is sold.
     */
    public function defaultVariant(): ?Variant
    {
        return $this->inStockVariants()->first() ?? $this->activeVariants()->first();
    }

    /**
     * The price as a list shows it: the lowest of those in stock, with "from" when they differ, or that the
     * product is not available.
     */
    public function priceLine(?string $locale = null): string
    {
        if ($this->activeVariants()->isNotEmpty() && $this->inStockVariants()->isEmpty()) {
            return (string) __('hata-shop::shop.out_of_stock', [], $locale);
        }

        $prices = $this->inStockVariants()->map(fn (Variant $variant): int => $variant->price()->minor);

        if ($prices->isEmpty()) {
            return (string) __('hata-shop::shop.unavailable', [], $locale);
        }

        $lowest = (new Money((int) $prices->min()))->format($locale);

        return $prices->unique()->count() === 1 ? $lowest : (string) __('hata-shop::shop.price_from', ['price' => $lowest], $locale);
    }
}
