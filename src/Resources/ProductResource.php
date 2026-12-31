<?php

namespace HataShop\Resources;

use Hata\Actions\ReplicateAction;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Gallery;
use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Relationships\HasManyRepeater;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\RichEditor;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Tab;
use Hata\Forms\Components\Tabs;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Components\Toggle;
use Hata\Models\Media;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Resources\ResourceImages;
use Hata\Support\Seo\PageMeta;
use Hata\Tables\Columns\ImageColumn;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Filters\SelectFilter;
use Hata\Tables\Filters\TernaryFilter;
use HataShop\Characteristics\Characteristics;
use HataShop\Characteristics\Fact;
use HataShop\Filters\CategoryFilter;
use HataShop\Filters\Filter;
use HataShop\Filters\PriceFilter;
use HataShop\Filters\SaleFilter;
use HataShop\Filters\UnitsFilter;
use HataShop\Forms\AddCharacteristicValue;
use HataShop\Forms\CharacteristicsField;
use HataShop\Forms\SearchTexts;
use HataShop\Models\Category;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use HataShop\Rules\DistinctVariant;
use HataShop\Shop;
use HataShop\Support\CategoryTree;
use HataShop\Support\ProductSections;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The catalogue's products. The variants with their prices, the pictures, the weight and the place in the order are one
 * for all languages; the texts and the category are each language's own.
 */
class ProductResource extends Resource
{
    public static string $model = Product::class;

    public function key(): string
    {
        return 'shop-products';
    }

    public function translationPrefix(): string
    {
        return 'hata-shop::';
    }

    public function navigationIcon(): string
    {
        return 'shopping-bag';
    }

    public function navigationGroup(): string
    {
        return 'shop';
    }

    public function navigationSort(): int
    {
        return 10;
    }

    public function form(): array
    {
        return [
            Tabs::make()->tabs([
                Tab::make($this->translationKey('tabs.main'))->id('main')->schema([
                    TextInput::make('title')->required()->searchable(),
                    Select::make('category_id')->searchable()->required()->live()->relationship('category', 'title'),
                    Textarea::make('summary'),
                    RichEditor::make('body'),
                ]),
                Tab::make($this->translationKey('tabs.variants'))->id('variants')->schema([$this->variantsField()]),
                Tab::make($this->translationKey('tabs.characteristics'))->id('characteristics')->schema([
                    CharacteristicsField::make('characteristics')->label(false)->shared()->hintAction(AddCharacteristicValue::make()),
                ]),
                Tab::make($this->translationKey('tabs.sections'))->id('sections')->schema([
                    Repeater::make('sections')->schema([
                        TextInput::make('title')->required(),
                        $this->sectionText(),
                    ]),
                ]),
                Tab::make($this->translationKey('tabs.photos'))->id('photos')->schema([
                    Gallery::make('gallery')->shared(),
                ]),
                Tab::make($this->translationKey('tabs.related'))->id('related')->schema([
                    CheckboxList::make('related')->shared()->columns(2)->options($this->goodsByGroup(...))->helperText($this->translationKey('hints.related'))
                        // a picked product that is gone has no box to untick, and would refuse every save
                        ->formatStateUsing(fn (mixed $state): array => array_values(array_intersect((array) $state, array_keys($this->goodsByGroup())))),
                ]),
                Tab::make($this->translationKey('tabs.search'))->id('search')->schema(SearchTexts::fields('summary')),
            ]),
            MediaFile::make('image_id')->accept('image')->shared()->aside(),
            Toggle::make('is_featured')->shared()->aside(),
            TextInput::make('weight_g')->integer()->rules(['min:1', 'max:10000000'])->shared()->aside(),
        ];
    }

    /**
     * The rows of what is sold. A price is a number with a point and at most two decimals: `120,50` is refused, never
     * read as 12050.
     */
    protected function variantsField(): HasManyRepeater
    {
        return Repeater::make('variants')->relationship()->sharedByTranslations()->orderColumn('position')->minItems(1)
            ->helperText($this->translationKey('hints.variants'))
            ->schema([
                TextInput::make('units')->integer()->rules(['min:1', 'max:1000000']),
                TextInput::make('label')->rules([new DistinctVariant]),
                TextInput::make('sku')->unique(),
                TextInput::make('price')->numeric()->required()->rules(['decimal:0,2', 'min:0', 'max:9999999999.99']),
                TextInput::make('old_price')->numeric()->rules(['decimal:0,2', 'max:9999999999.99', 'gt:children.variants.*.price']),
                Toggle::make('is_active')->default(true),
                Toggle::make('in_stock')->default(true),
                CharacteristicsField::make('characteristics')->ofVariant(),
            ])
            ->hintAction(AddCharacteristicValue::make()->ofVariant());
    }

    /**
     * Every product once, whatever its languages, by its group.
     *
     * @return array<string, string>
     */
    protected function goodsByGroup(): array
    {
        $locale = app(ContentLocales::class)->defaultCode();

        return Product::query()->get(['id', 'translation_group', 'locale', 'title'])
            // the default language's title, where there is one
            ->sortBy(fn (Product $product): int => $product->locale === $locale ? 0 : 1)
            ->unique('translation_group')
            ->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE)
            ->pluck('title', 'translation_group')
            ->all();
    }

    private function sectionText(): RichEditor
    {
        return RichEditor::make('text');
    }

    public function table(): array
    {
        return [
            TextColumn::make('title')->sortable(),
            ImageColumn::make('image_id'),
            TextColumn::make('category.title'),
            // named by the relation, so the page's variants are read in one query
            TextColumn::make('variants.price')->label($this->translationKey('columns.price'))
                ->formatStateUsing(fn (mixed $state, Model $record): ?string => $record instanceof Product ? $record->priceLine() : null),
        ];
    }

    public function filters(): array
    {
        return [
            SelectFilter::make('category')->relationship('category', 'title', fn (Builder $query) => $query->orderBy('position')),
            TernaryFilter::make('is_featured'),
        ];
    }

    public function recordActions(): array
    {
        return ['replicate' => $this->replicate(...)];
    }

    public function getHeaderActions(string $page): array
    {
        return $page === 'edit' ? ['replicate' => $this->replicate(...)] : [];
    }

    /**
     * A copy goes last, as any new product.
     */
    private function replicate(ReplicateAction $action): ReplicateAction
    {
        return $action->excludeAttributes(['position']);
    }

    public function reorderable(): ?string
    {
        return 'position';
    }

    public function defaultSort(): array
    {
        return ['position', 'asc'];
    }

    public function publicAddress(): ?PublicAddress
    {
        return PublicAddress::under(Shop::resource('categories'), 'category')
            ->fields(['body', 'gallery'])->description('summary')->image('image_id');
    }

    public function publicView(Model $record): ?string
    {
        return 'hata-shop::site.product';
    }

    /**
     * The category's parents too, which its address leaves out.
     */
    public function getPublicAncestors(Model $record, Collection $ancestors): Collection
    {
        // a category that is not public is no step itself, but those above it are
        $category = $ancestors->last() ?? ($record instanceof Product ? Category::withTrashed()->find($record->category_id) : null);

        return $category instanceof Category ? app(CategoryTree::class)->parents($category)->concat($ancestors) : $ancestors;
    }

    /**
     * The goods a buyer is shown in a list: a category's, the search's. A product that is not sold keeps its page when the
     * shop's settings leave it out of the lists.
     *
     * @return Builder<Model>
     */
    public function getPublicGoodsQuery(): Builder
    {
        $goods = $this->getPublicEloquentQuery();

        return config('hata-shop.catalogue.unsold', true) ? $goods : $goods->whereHas('variants', fn (Builder $variants) => $variants->where('is_active', true));
    }

    public function publicPerPage(): int
    {
        return max(1, min(100, (int) config('hata-shop.catalogue.per_page', 24)));
    }

    /**
     * What a buyer narrows a list of goods by, an override map: a site adds a filter over its own column, changes one or
     * takes it out. The shop's settings then switch them, put them in order and choose how they look.
     *
     * @return array<string, Filter>
     */
    public function publicFilters(): array
    {
        return [
            'kind' => new CategoryFilter('kind'),
            'price' => new PriceFilter('price'),
            'units' => new UnitsFilter('units'),
            'sale' => new SaleFilter('sale'),
        ];
    }

    /**
     * `variants` (what is sold), `variant` (the one `?variant=<id>` names, else the first, null when nothing is sold),
     * `characteristics` (`Fact`s of the product and of that variant) and `sections` (`ProductSections`).
     */
    public function publicViewData(Model $record): array
    {
        if (! $record instanceof Product) {
            return [];
        }

        $variants = $record->activeVariants();
        $asked = request()->query('variant');
        $variant = $variants->first(fn (Variant $variant): bool => (string) $variant->id === $asked) ?? $record->defaultVariant();

        return [
            'variants' => $variants,
            'variant' => $variant,
            'characteristics' => app(Characteristics::class)->facts($record, $variant),
            'sections' => app(ProductSections::class)->of($record, $this->sectionText()->allowedButtons()),
            'related' => Shop::related($record),
        ];
    }

    /**
     * A schema.org `Product` with an `Offer` for each variant sold. Its text and picture are the product's own: the head's
     * fall back to the site's, which the page does not show.
     */
    public function publicMeta(Model $record, PageMeta $meta): void
    {
        if (! $record instanceof Product) {
            return;
        }

        SearchTexts::apply($record, $meta);

        $url = $record->publicUrl();
        $image = $record->getRelation(ResourceImages::RELATION);

        $meta->schema('product', [
            '@type' => 'Product',
            'name' => $record->title,
            'description' => PageMeta::normalizeDescription($record->summary),
            'image' => $image instanceof Media && PageMeta::isShareable($image) ? url($image->url()) : null,
            'url' => $url,
            'additionalProperty' => array_map(
                fn (Fact $fact): array => ['@type' => 'PropertyValue', 'name' => $fact->name, 'value' => $fact->value],
                app(Characteristics::class)->facts($record),
            ) ?: null,
            'offers' => $record->activeVariants()->map(fn (Variant $variant): array => [
                '@type' => 'Offer',
                'name' => $variant->name(),
                'sku' => $variant->sku,
                'price' => $variant->price()->toDecimal(),
                'priceCurrency' => Shop::currency(),
                'availability' => 'https://schema.org/'.($variant->in_stock ? 'InStock' : 'OutOfStock'),
                'url' => $url.'?variant='.$variant->id,
            ])->all(),
        ]);
    }

    /**
     * A product keeps its translations: one that left them would lose its variants.
     */
    public function allowsTranslationRegrouping(): bool
    {
        return false;
    }
}
