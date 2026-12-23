<?php

namespace HataShop\Models;

use Hata\Enums\EntryStatus;
use Hata\Resources\Concerns\HasPublicAddress;
use Hata\Resources\Concerns\Publishable;
use Hata\Resources\Concerns\Searchable;
use Hata\Resources\Concerns\Translatable;
use HataShop\Models\Concerns\HasPosition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A category of the catalogue, a record per language. Its parent is a category of the same language; the picture and the
 * place in the order are one for all languages.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $title
 * @property string|null $description
 * @property int|null $image_id
 * @property int $position
 * @property string $locale
 * @property string $translation_group
 * @property EntryStatus $status
 * @property Carbon|null $published_at
 * @property string|null $slug
 * @property string|null $path
 * @property Carbon|null $deleted_at
 */
class Category extends Model
{
    // after Translatable: the group is set first
    use HasPosition;
    use HasPublicAddress;
    use Publishable;
    use Searchable;
    use SoftDeletes;

    use Translatable;

    protected $table = 'shop_categories';

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('position')->orderBy('id');
    }
}
