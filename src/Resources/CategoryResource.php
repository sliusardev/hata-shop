<?php

namespace HataShop\Resources;

use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Resources\Resources;
use Hata\Tables\Columns\ImageColumn;
use Hata\Tables\Columns\TextColumn;
use HataShop\Models\Category;
use HataShop\Shop;
use HataShop\Support\CategoryTree;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * The catalogue's categories. A category may sit in another, but its address does not show it (`/catalog/<category>`):
 * addresses stay short and moving a category breaks none.
 */
class CategoryResource extends Resource
{
    public static string $model = Category::class;

    public function key(): string
    {
        return 'shop-categories';
    }

    public function translationPrefix(): string
    {
        return 'hata-shop::';
    }

    public function navigationIcon(): string
    {
        return 'folder';
    }

    public function navigationGroup(): string
    {
        return 'shop';
    }

    public function navigationSort(): int
    {
        return 20;
    }

    public function form(): array
    {
        return [
            TextInput::make('title')->required()->searchable(),
            Select::make('parent_id')->searchable()->relationship('parent', 'title')
                ->modifyQueryUsing(fn (Builder $query, ?Model $record) => $record instanceof Category
                    ? $query->whereNotIn($query->qualifyColumn('id'), app(CategoryTree::class)->branchIds($record))
                    : $query),
            Textarea::make('description'),
            MediaFile::make('image_id')->accept('image')->shared()->aside(),
        ];
    }

    public function table(): array
    {
        return [
            TextColumn::make('title')->sortable(),
            ImageColumn::make('image_id'),
            TextColumn::make('parent.title'),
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

    public function publicAddress(): ?PublicAddress
    {
        return PublicAddress::base((array) config('hata-shop.catalog_bases'))->description('description')->image('image_id');
    }

    public function publicListView(): ?string
    {
        return 'hata-shop::site.catalog';
    }

    public function publicView(Model $record): ?string
    {
        return 'hata-shop::site.category';
    }

    /**
     * The base lists the top categories; the others are on their parents' pages.
     */
    public function getPublicListQuery(): Builder
    {
        return parent::getPublicListQuery()->whereNull('parent_id');
    }

    /**
     * The address shows no tree, so Hata asks this only for `resource_records(under:)`.
     */
    public function getPublicChildrenQuery(Model $record): Builder
    {
        return $this->getPublicEloquentQuery()->where('parent_id', $record->getKey());
    }

    /**
     * The products of the category and of every public one below it, their variants loaded for the price.
     */
    public function getPublicRecordsQuery(Model $record): ?Builder
    {
        $products = app(Resources::class)->byClass(Shop::resource('products'));

        return $products === null || ! $record instanceof Category
            ? null
            : $products->getPublicEloquentQuery()->whereIn('category_id', app(CategoryTree::class)->subtreeIds($record))->with('variants');
    }

    public function getPublicAncestors(Model $record, Collection $ancestors): Collection
    {
        return $record instanceof Category ? $ancestors->concat(app(CategoryTree::class)->parents($record)) : $ancestors;
    }

    /**
     * `subcategories`: the public ones right below, each with its `publicImage`.
     */
    public function publicViewData(Model $record): array
    {
        return ['subcategories' => resource_records($this->key(), under: $record)];
    }

    /**
     * A category keeps its translations: one that left them would leave its subcategories and products behind.
     */
    public function allowsTranslationRegrouping(): bool
    {
        return false;
    }
}
