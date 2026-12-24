<?php

namespace HataShop\Resources;

use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Section;
use Hata\Resources\RelationManagers\DeliveriesRelationManager;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;
use HataShop\Models\Order;
use HataShop\Shop;
use Illuminate\Database\Eloquent\Model;

/**
 * The shop's orders, read only: an order is placed at the checkout and shown here, with where its messages went.
 */
class OrderResource extends Resource
{
    public static string $model = Order::class;

    public function key(): string
    {
        return 'shop-orders';
    }

    public function translationPrefix(): string
    {
        return 'hata-shop::';
    }

    public function navigationIcon(): string
    {
        return 'shopping-cart';
    }

    public function navigationGroup(): string
    {
        return 'shop';
    }

    public function navigationSort(): int
    {
        return 5;
    }

    public function readOnly(): bool
    {
        return true;
    }

    public function getRecordTitle(Model $record): string
    {
        return '№ '.$record->getAttribute('number');
    }

    public function defaultSort(): array
    {
        return ['number', 'desc'];
    }

    public function table(): array
    {
        return [
            TextColumn::make('number')->sortable()->formatStateUsing(fn (int $state): string => "№ {$state}"),
            TextColumn::make('created_at')->date()->sortable()->visibleFrom('md'),
            TextColumn::make('name')->searchable(),
            TextColumn::make('phone')->visibleFrom('md'),
            TextColumn::make('total')->formatStateUsing(fn (mixed $state, Model $record): ?string => $record instanceof Order ? $record->total()->format() : null),
            TextColumn::make('delivery_method')->formatStateUsing(fn (?string $state): ?string => $state === null ? null : (Shop::deliveryMethods()->find($state)?->label() ?? $state))->visibleFrom('lg'),
            TextColumn::make('source')->formatStateUsing(fn (string $state): string => (string) __("hata-shop::orders.source.{$state}"))->visibleFrom('lg'),
        ];
    }

    public function form(): array
    {
        $card = fn (string $name): Placeholder => Placeholder::make($name)->label(false)->blade("hata-shop::admin.order.{$name}");

        return [
            Section::make('hata-shop::orders.sections.goods')->schema([$card('goods')]),
            Section::make('hata-shop::orders.sections.buyer')->schema([$card('buyer')]),
            Section::make('hata-shop::orders.sections.summary')->schema([$card('summary')]),
            Section::make('hata-shop::orders.sections.history')->schema([$card('history')]),
        ];
    }

    public function sendAgainPermission(): ?string
    {
        return 'shop-order-messages.send';
    }

    public function getRelations(): array
    {
        return [DeliveriesRelationManager::class];
    }
}
