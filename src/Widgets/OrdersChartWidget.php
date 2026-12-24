<?php

namespace HataShop\Widgets;

use Hata\Widgets\ChartWidget;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use Illuminate\Support\Carbon;

/**
 * Orders by day over the last 30 days, cancelled ones aside. The days are the site's, so they are counted here and not in
 * the database, whose functions for that differ.
 */
class OrdersChartWidget extends ChartWidget
{
    use ForOrderViewers;

    private const int DAYS = 30;

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'hata-shop::orders.widgets.by_day';

    protected ?string $maxHeight = '240px';

    protected ?string $color = 'primary';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $zone = (string) config('hata.panel.timezone');
        $first = Carbon::now($zone)->startOfDay()->subDays(self::DAYS - 1);
        $days = [];

        for ($day = $first->copy(); count($days) < self::DAYS; $day->addDay()) {
            $days[$day->format('Y-m-d')] = 0;
        }

        foreach (Order::query()->toBase()->where('created_at', '>=', $first->copy()->utc())->where('status', '<>', OrderStatus::Cancelled->value)->pluck('created_at') as $at) {
            $day = Carbon::parse((string) $at, 'UTC')->setTimezone($zone)->format('Y-m-d');

            if (isset($days[$day])) {
                $days[$day]++;
            }
        }

        return [
            'labels' => array_map(fn (string $day): string => Carbon::parse($day)->isoFormat('D MMM'), array_keys($days)),
            'datasets' => [['label' => (string) __('hata-shop::orders.widgets.orders'), 'data' => array_values($days)]],
        ];
    }

    protected function getOptions(): array
    {
        return ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]];
    }
}
