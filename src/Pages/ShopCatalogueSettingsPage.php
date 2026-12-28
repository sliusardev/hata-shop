<?php

namespace HataShop\Pages;

use Hata\Actions\Action;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Hidden;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Support\Localization\ContentLocales;
use HataShop\Filters\Filter;
use HataShop\Filters\GoodsFilter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * How lists of goods are narrowed, put in order and cut into pages. Every filter there is has its row: it is switched on
 * or off and moved, never added or removed, so one that has appeared since is seen at the end.
 */
class ShopCatalogueSettingsPage extends ShopSettingsPage
{
    /**
     * @var array<string, string>|null the usual names of the filters
     */
    private ?array $filterNames = null;

    public function title(): string
    {
        return (string) __('hata-shop::panel.settings.catalogue');
    }

    public function navigationIcon(): string
    {
        return 'adjustments-horizontal';
    }

    public function navigationSort(): int
    {
        return 40;
    }

    public function form(): array
    {
        $names = $this->filterNames();

        return [
            Section::make('hata-shop::panel.settings.filters')->description('hata-shop::panel.settings.filters_help')->schema([
                Repeater::make('shop_filters')->label(false)->collapsed()->maxItems(max(1, count($names)))
                    ->addAction(fn (Action $action): Action => $action->hidden())
                    ->deleteAction(fn (Action $action): Action => $action->hidden())
                    ->itemLabel(fn (?array $state): string => self::rowLabel($state ?? [], $names))
                    ->schema([
                        Hidden::make('filter')->rules(['required', Rule::in(array_keys($names))]),
                        Toggle::make('on')->label('hata-shop::panel.settings.filter_on'),
                        Toggle::make('open')->label('hata-shop::panel.settings.filter_open'),
                        Select::make('look')->label('hata-shop::panel.settings.filter_look')->helperText('hata-shop::panel.settings.filter_look_help')
                            ->options(self::options(Filter::LOOKS, 'looks'))->required()->selectablePlaceholder(false),
                        ...$this->titleFields(),
                    ]),
                Toggle::make('shop_filter_counts')->label('hata-shop::panel.settings.filter_counts'),
            ]),
            Section::make('hata-shop::panel.settings.goods')->schema([
                CheckboxList::make('shop_sorts')->label('hata-shop::panel.settings.sorts')->options(self::sortNames()),
                Select::make('shop_sort')->label('hata-shop::panel.settings.sort')->options(self::sortNames())->required()->selectablePlaceholder(false),
                TextInput::make('shop_per_page')->label('hata-shop::panel.settings.per_page')->integer()->required()->rules(['min:1', 'max:100']),
                Toggle::make('shop_unsold')->label('hata-shop::panel.settings.unsold')->helperText('hata-shop::panel.settings.unsold_help'),
            ]),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $codes = app(ContentLocales::class)->codes();
        $data['shop_filters'] = array_map(fn (array $row): array => [
            'filter' => $row['filter'],
            'on' => $row['on'],
            'open' => $row['open'],
            'look' => in_array($row['look'], Filter::LOOKS, true) ? $row['look'] : 'list',
            ...array_combine(array_map(fn (string $code): string => "title_{$code}", $codes), array_map(fn (string $code): ?string => $row['titles'][$code] ?? null, $codes)),
        ], GoodsFilter::rows());

        return $this->sortsInOrder($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $rows = (array) ($data['shop_filters'] ?? []);

        if (count(array_unique(array_column($rows, 'filter'))) !== count($rows)) {
            throw ValidationException::withMessages(['data.shop_filters' => (string) __('hata-shop::panel.settings.filter_twice')]);
        }

        return $this->sortsInOrder($data);
    }

    /**
     * The browser sends the ticked orders as they were ticked.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sortsInOrder(array $data): array
    {
        $data['shop_sorts'] = array_values(array_intersect(GoodsFilter::SORTS, (array) ($data['shop_sorts'] ?? [])));

        return $data;
    }

    /**
     * A title per language, each a field of its own: a row holds no value per language.
     *
     * @return list<TextInput>
     */
    private function titleFields(): array
    {
        return array_map(
            fn ($language): TextInput => TextInput::make("title_{$language->code}")->rules(['max:100'])
                ->label((string) __('hata-shop::panel.settings.filter_title', ['language' => $language->native])),
            app(ContentLocales::class)->all(),
        );
    }

    /**
     * @return array<string, string>
     */
    private function filterNames(): array
    {
        return $this->filterNames ??= GoodsFilter::names();
    }

    /**
     * @param  array<array-key, mixed>  $state
     * @param  array<string, string>  $names
     */
    private static function rowLabel(array $state, array $names): string
    {
        $name = $names[is_string($state['filter'] ?? null) ? $state['filter'] : ''] ?? '';

        return ($state['on'] ?? false) ? $name : $name.' · '.__('hata-shop::panel.settings.filter_off');
    }

    /**
     * @return array<string, string>
     */
    private static function sortNames(): array
    {
        return array_combine(GoodsFilter::SORTS, array_map(fn (string $sort): string => (string) __("hata-shop::shop.sorts.{$sort}"), GoodsFilter::SORTS));
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private static function options(array $keys, string $group): array
    {
        return array_combine($keys, array_map(fn (string $key): string => "hata-shop::panel.settings.{$group}.{$key}", $keys));
    }
}
