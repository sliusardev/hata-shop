<?php

namespace HataShop\Messages;

use Hata\Outbox\Audience;
use HataShop\Models\Order;
use Illuminate\Database\Eloquent\Model;

/**
 * An order became paid, told to the shop's team.
 */
class OrderPaid extends OrderMessage
{
    public static function key(): string
    {
        return 'shop.order-paid';
    }

    public static function audience(): Audience
    {
        return Audience::Team;
    }

    protected function lines(): string
    {
        return 'paid';
    }

    /**
     * The order as the team knows it from its first letter.
     */
    public function layouts(): array
    {
        return ['table' => 'hata-shop::mail.shop-order-team.table', 'full' => 'hata-shop::mail.shop-order-team.full'];
    }

    /**
     * @param  Order  $record
     */
    public function url(Model $record): ?string
    {
        return $this->adminUrl($record);
    }

    /**
     * @param  Order  $record
     */
    public function payload(Model $record): array
    {
        return [
            'number' => $record->number,
            'total' => $record->total()->toDecimal(),
            'currency' => $record->currency,
            'url' => $this->adminUrl($record),
        ];
    }
}
