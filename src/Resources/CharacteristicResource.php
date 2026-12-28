<?php

namespace HataShop\Resources;

use Closure;
use Hata\Actions\Action;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\ColorPicker;
use Hata\Forms\Components\Hidden;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Resources\Resource;
use Hata\Support\Localization\ContentLocales;
use Hata\Tables\Columns\IconColumn;
use Hata\Tables\Columns\TextColumn;
use HataShop\Enums\CharacteristicKind;
use HataShop\Filters\GoodsFilter;
use HataShop\Forms\LanguagesInput;
use HataShop\Models\Category;
use HataShop\Models\Characteristic;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * What goods are told apart by, made by a manager: colour, size, weight. One record for every language. Its kind, whether it
 * differs by variant and its name in the address stay as they are once goods have it.
 */
class CharacteristicResource extends Resource
{
    public static string $model = Characteristic::class;

    public function key(): string
    {
        return 'shop-characteristics';
    }

    public function translationPrefix(): string
    {
        return 'hata-shop::';
    }

    public function navigationIcon(): string
    {
        return 'adjustments-horizontal';
    }

    public function navigationGroup(): string
    {
        return 'shop';
    }

    public function navigationSort(): int
    {
        return 25;
    }

    public function getRecordTitle(Model $record): string
    {
        return $record instanceof Characteristic ? $record->label() : '';
    }

    public function form(): array
    {
        $isUsed = fn (?Model $record): bool => $record instanceof Characteristic && $record->isUsed();

        return [
            LanguagesInput::make('name')->required(),
            Select::make('kind')->options(CharacteristicKind::options())->default(CharacteristicKind::Choice->value)->selectablePlaceholder(false)->required()
                ->disabled($isUsed)->helperText($this->translationKey('hints.kind')),
            LanguagesInput::make('unit')->helperText($this->translationKey('hints.unit'))->visibleJs("\$get('kind') === 'number'"),
            Repeater::make('options')->visibleJs("\$get('kind') === 'choice'")->helperText($this->translationKey('hints.options'))->maxItems(500)
                ->collapsed()->itemLabel(fn (?array $state): string => self::nameOf($state))->schema([
                    Hidden::make('key'),
                    LanguagesInput::make('name')->required(),
                    ColorPicker::make('color'),
                ]),
            Toggle::make('of_variant')->disabled($isUsed)->helperText($this->translationKey('hints.of_variant')),
            // several values goods already have would lose all but one
            Toggle::make('is_multiple')->visibleJs("\$get('kind') === 'choice' && ! \$get('of_variant')")
                ->disabled(fn (?Model $record): bool => $record instanceof Characteristic && $record->is_multiple && $record->isUsed())
                ->helperText($this->translationKey('hints.is_multiple')),
            CheckboxList::make('categories')->options(self::categories(...))->columns(2)->helperText($this->translationKey('hints.categories')),
            Toggle::make('is_filter')->default(true)->aside(),
            Toggle::make('is_shown')->default(true)->aside(),
            TextInput::make('code')->unique()->disabled($isUsed)->aside()->helperText($this->translationKey('hints.code'))
                ->rules(['max:50', 'regex:/^[a-z][a-z0-9-]*$/', self::isFree()]),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('name')->formatStateUsing(fn (mixed $state, Model $record): string => $this->getRecordTitle($record)),
            TextColumn::make('kind')->formatStateUsing(fn (mixed $state, Model $record): string => $record instanceof Characteristic
                ? (string) __(CharacteristicKind::options()[$record->kind->value]) : ''),
            IconColumn::make('of_variant')->boolean()->visibleFrom('md'),
            IconColumn::make('is_filter')->boolean()->visibleFrom('md'),
            IconColumn::make('is_shown')->boolean()->visibleFrom('lg'),
        ];
    }

    public function reorderable(): ?string
    {
        return 'position';
    }

    public function defaultSort(): array
    {
        return ['position', 'asc'];
    }

    public function recordActions(): array
    {
        return ['delete' => $this->saysWhatIsLost(...)];
    }

    /**
     * One at a time: each says how many goods lose it.
     */
    public function bulkActions(): array
    {
        return ['delete' => false];
    }

    public function getHeaderActions(string $page): array
    {
        return $page === 'edit' ? ['delete' => $this->saysWhatIsLost(...)] : [];
    }

    /**
     * Save asks first when values goods have were taken out.
     */
    public function getFormActions(): array
    {
        return ['save' => fn (Action $action): Action => $action
            ->requiresConfirmation(fn (?Component $livewire, ?Model $record): bool => self::lostGoods($livewire, $record) > 0)
            ->modalHeading($this->translationKey('confirm.values_heading'))
            ->modalDescription(fn (?Component $livewire, ?Model $record): string => trans_choice($this->translationKey('confirm.values'), self::lostGoods($livewire, $record)))];
    }

    /**
     * @param  array<array-key, mixed>|null  $row
     */
    private static function nameOf(?array $row): string
    {
        $names = array_filter((array) ($row['name'] ?? null), fn (mixed $name): bool => is_string($name) && trim($name) !== '');

        return (string) ($names[app(ContentLocales::class)->defaultCode()] ?? reset($names) ?: __('hata-shop::panel.characteristics.new_value'));
    }

    private function saysWhatIsLost(Action $action): Action
    {
        return $action->modalDescription(fn (?Model $record): string => $record instanceof Characteristic && $record->isUsed()
            ? trans_choice($this->translationKey('confirm.delete'), $record->goodsCount())
            : (string) __($this->translationKey('confirm.delete_unused')));
    }

    /**
     * How many goods have the values the form has no more.
     */
    private static function lostGoods(?Component $livewire, ?Model $record): int
    {
        $rows = data_get($livewire, 'data.options');

        if (! $record instanceof Characteristic || ! is_array($rows)) {
            return 0;
        }

        $gone = array_diff(array_map(strval(...), array_keys($record->choices())), array_map(strval(...), array_filter(array_column($rows, 'key'), is_scalar(...))));

        return $gone === [] ? 0 : $record->goodsCount(array_values($gone));
    }

    private static function isFree(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (in_array($value, GoodsFilter::takenNames(), true)) {
                $fail('hata-shop::validation.characteristic_code')->translate();
            }
        };
    }

    /**
     * The categories with those above them, by their group of translations and named in the default language where they
     * have one. Those in the trash and those that are no more but still chosen are named so: a manager takes them off, since
     * none left would mean every category.
     *
     * @return array<string, string>
     */
    private static function categories(?Model $record): array
    {
        $rows = Category::withTrashed()->orderBy('position')->toBase()
            ->get(['id', 'parent_id', 'title', 'translation_group', 'locale', 'deleted_at'])->keyBy('id');
        $default = app(ContentLocales::class)->defaultCode();
        $names = [];

        foreach ($rows->sortBy(fn (object $row): int => $row->locale === $default ? 0 : 1) as $row) {
            $path = [];

            // each once, so a loop in the table ends
            for ($next = $row; $next !== null && ! isset($path[$next->id]); $next = $rows->get($next->parent_id)) {
                $path[$next->id] = (string) $next->title;
            }

            $name = implode(' / ', array_reverse($path));
            $names[(string) $row->translation_group] ??= $row->deleted_at === null
                ? $name
                : (string) __('hata-shop::panel.characteristics.category_trashed', ['title' => $name]);
        }

        asort($names);

        foreach ($record instanceof Characteristic ? (array) $record->categories : [] as $group) {
            $names[(string) $group] ??= (string) __('hata-shop::panel.characteristics.category_gone');
        }

        return $names;
    }
}
