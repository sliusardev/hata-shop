<?php

namespace HataShop\Models\Concerns;

use HataShop\Characteristics\CharacteristicIndex;
use HataShop\Models\Product;
use Illuminate\Database\Eloquent\Model;

/**
 * The characteristics a product or a variant has, in its JSON column `characteristics`: by the characteristic's id the keys
 * of the values, a number or true. What filters look goods up by follows every save of the model.
 *
 * @property array<int, mixed>|null $characteristics
 *
 * @phpstan-require-extends Model
 */
trait HasCharacteristics
{
    public function initializeHasCharacteristics(): void
    {
        $this->mergeCasts(['characteristics' => 'array']);
    }

    public static function bootHasCharacteristics(): void
    {
        static::saved(function (Model $record): void {
            // a new translation saved with none takes them off its group; one made in code that does not name them does not
            $isGiven = $record instanceof Product
                ? array_key_exists('characteristics', $record->getAttributes())
                : filled($record->getAttribute('characteristics'));

            if ($record->wasChanged('characteristics') || ($record->wasRecentlyCreated && $isGiven)) {
                app(CharacteristicIndex::class)->write($record);
            }
        });
    }
}
