<?php

namespace HataShop\Widgets;

use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Hata\Widgets\TableWidget;
use HataShop\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The newest orders, each a link to its card.
 */
class LatestOrdersWidget extends TableWidget
{
    use ForOrderViewers;

    public static string $model = Order::class;

    protected static ?int $sort = 3;

    protected ?string $heading = 'hata-shop::orders.widgets.latest';

    /**
     * With the payments the status badge reads.
     */
    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('payments.attempts');
    }

    public function table(): array
    {
        return [
            TextColumn::make('number')->label('hata-shop::orders.export.number')->formatStateUsing(fn (int $state): string => "№ {$state}"),
            ViewColumn::make('status')->label('hata-shop::orders.export.status')->view('hata-shop::admin.order.status'),
            TextColumn::make('name')->label('hata-shop::orders.export.name'),
            TextColumn::make('total')->label('hata-shop::orders.export.total')->formatStateUsing(fn (mixed $state, Model $record): ?string => $record instanceof Order ? $record->total()->format() : null),
            TextColumn::make('created_at')->label('hata-shop::orders.export.created_at')->date()->visibleFrom('md'),
        ];
    }

    public function defaultSort(): array
    {
        return ['number', 'desc'];
    }

    public function getRecordUrl(Model $record): ?string
    {
        return self::ordersUrl(['record' => $record->getKey()], 'edit');
    }
}
