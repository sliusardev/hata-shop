<?php

namespace HataShop\Widgets;

use Hata\Widgets\StatsOverviewWidget;
use Hata\Widgets\StatsOverviewWidget\Stat;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Shop;
use HataShop\Support\Money;

/**
 * How many orders wait, and what the month has brought so far, cancelled orders aside.
 */
class OrderStatsWidget extends StatsOverviewWidget
{
    use ForOrderViewers;

    protected static ?int $sort = 1;

    protected ?string $heading = 'hata-shop::panel.menu';

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $month = now(config('hata.panel.timezone'))->startOfMonth()->utc();

        /** @var object{waiting: int|string|null, orders: int|string|null, sum: int|float|string|null} $counted */
        $counted = Order::query()->toBase()
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as waiting', [OrderStatus::New->value])
            ->selectRaw('sum(case when created_at >= ? and status <> ? then 1 else 0 end) as orders', [$month, OrderStatus::Cancelled->value])
            ->selectRaw('sum(case when created_at >= ? and status <> ? and currency = ? then total else 0 end) as sum', [$month, OrderStatus::Cancelled->value, Shop::currency()])
            // the month's orders and those that wait, however old
            ->where(fn ($query) => $query->where('created_at', '>=', $month)->orWhere('status', OrderStatus::New->value))
            ->first();

        return [
            Stat::make((string) __('hata-shop::orders.widgets.waiting'), (int) $counted->waiting)
                ->icon('bell-alert')
                ->color((int) $counted->waiting > 0 ? 'warning' : 'gray')
                ->url(self::ordersUrl(['tab' => OrderStatus::New->value])),
            Stat::make((string) __('hata-shop::orders.widgets.month_orders'), (int) $counted->orders)->icon('shopping-cart'),
            Stat::make((string) __('hata-shop::orders.widgets.month_sum'), Money::fromDecimal(number_format((float) $counted->sum, 2, '.', ''))->format())
                ->icon('banknotes'),
        ];
    }
}
