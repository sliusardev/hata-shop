<?php

namespace HataShop\Resources;

use Hata\Forms\Components\MediaFile;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Resources\PublicAddress;
use Hata\Resources\Resource;
use Hata\Tables\Columns\ImageColumn;
use Hata\Tables\Columns\TextColumn;
use HataShop\Models\Category;
use HataShop\Support\CategoryTree;
use Illuminate\Database\Eloquent\Builder;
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
            ImageColumn::make('image_id'),
            TextColumn::make('title')->sortable(),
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

    /**
     * A category keeps its translations: one that left them would leave its subcategories and products behind.
     */
    public function allowsTranslationRegrouping(): bool
    {
        return false;
    }
}
