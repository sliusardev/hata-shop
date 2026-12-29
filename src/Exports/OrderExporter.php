<?php

namespace HataShop\Exports;

use Hata\Exports\ExportColumn;
use Hata\Exports\Exporter;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderItem;
use HataShop\Payment\OrderPayments;
use HataShop\Shop;
use Illuminate\Database\Eloquent\Builder;

/**
 * The orders as a file, a row an order with its goods in one cell.
 */
class OrderExporter extends Exporter
{
    public static function getColumns(): array
    {
        $column = fn (string $name): ExportColumn => ExportColumn::make($name)->label("hata-shop::orders.export.{$name}");

        return [
            $column('number'),
            $column('created_at'),
            $column('status')->formatStateUsing(fn (OrderStatus $state): string => $state->label()),
            $column('name'),
            $column('phone'),
            $column('email'),
            $column('goods')->state(fn (Order $record): string => $record->items->map(fn (OrderItem $item): string => trim("{$item->title} {$item->variant_name}")." × {$item->quantity}")->implode('; ')),
            $column('total')->state(fn (Order $record): float => (float) $record->total),
            $column('currency')->enabledByDefault(false),
            $column('delivery')->state(fn (Order $record): ?string => $record->delivery_method === null ? null
                : (Shop::deliveryMethods()->find($record->delivery_method)?->summary($record->delivery ?? []) ?? $record->delivery_method)),
            $column('payment')->state(fn (Order $record): ?string => $record->payment_method === null ? null : Shop::paymentMethods()->labelOf($record->payment_method)),
            $column('payment_state')->enabledByDefault(false)->state(fn (Order $record): ?string => app(OrderPayments::class)->state($record)?->label()),
            $column('paid')->enabledByDefault(false)->state(function (Order $record): float {
                $payments = app(OrderPayments::class);

                return (float) $payments->money($record, $payments->paid($record))->toDecimal();
            }),
            $column('source')->formatStateUsing(fn (string $state): string => (string) __("hata-shop::orders.source.{$state}")),
            $column('comment'),
            $column('manager_note')->enabledByDefault(false),
        ];
    }

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->withoutEagerLoads()->with(['items', 'payments.attempts']);
    }
}
