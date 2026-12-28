<?php

namespace HataShop\Models\Concerns;

use HataShop\Characteristics\CharacteristicIndex;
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
            // a translation made in code without them does not take them off its group
            if ($record->wasChanged('characteristics') || ($record->wasRecentlyCreated && filled($record->getAttribute('characteristics')))) {
                app(CharacteristicIndex::class)->write($record);
            }
        });
    }
}
