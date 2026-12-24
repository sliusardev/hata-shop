<?php

namespace HataShop\Widgets;

use Hata\Tables\Columns\TextColumn;
use Hata\Widgets\TableWidget;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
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

    public function table(): array
    {
        $statuses = OrderStatus::cases();

        return [
            TextColumn::make('number')->label('hata-shop::orders.export.number')->formatStateUsing(fn (int $state): string => "№ {$state}"),
            TextColumn::make('status')->label('hata-shop::orders.export.status')
                ->badge(array_combine(array_column($statuses, 'value'), array_map(fn (OrderStatus $status): string => $status->color(), $statuses)))
                ->labels(array_combine(array_column($statuses, 'value'), array_map(fn (OrderStatus $status): string => $status->label(), $statuses))),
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
