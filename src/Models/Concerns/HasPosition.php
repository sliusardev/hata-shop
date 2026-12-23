<?php

namespace HataShop\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * The place of a new record in the order kept by hand (`position`): a translation takes the place of its group, any
 * other goes last. A position given in code is kept. One query per new record; two records made at the same moment may
 * share a number, which the next move in the list puts right.
 *
 * The model uses Hata's `Translatable` before this trait, so its group is known here.
 *
 * @phpstan-require-extends Model
 */
trait HasPosition
{
    public static function bootHasPosition(): void
    {
        static::creating(function (Model $record): void {
            if ($record->getAttribute('position') !== null) {
                return;
            }

            $group = $record->getAttribute('translation_group');
            $all = fn (): Builder => $record->newQuery()->withoutGlobalScope(SoftDeletingScope::class);

            $record->setAttribute('position', $all()->where('translation_group', $group)->value('position') ?? (int) $all()->max('position') + 1);
        });
    }
}
