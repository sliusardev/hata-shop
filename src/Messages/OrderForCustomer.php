<?php

namespace HataShop\Messages;

use Hata\Outbox\Audience;
use HataShop\Models\Order;
use Illuminate\Database\Eloquent\Model;

/**
 * The buyer's order by email, in the order's language. Off until the owner switches it on.
 */
class OrderForCustomer extends OrderMessage
{
    public static function key(): string
    {
        return 'shop.order-customer';
    }

    public static function audience(): Audience
    {
        return Audience::Customer;
    }

    protected function lines(): string
    {
        return 'customer';
    }

    /**
     * @param  Order  $record
     */
    public function recipient(Model $record): ?string
    {
        return $record->email;
    }

    /**
     * @param  Order  $record
     */
    public function locale(Model $record): string
    {
        return $record->locale;
    }

    public function replyTo(Model $record): ?string
    {
        $address = config('hata-shop.reply_to');

        return is_string($address) ? $address : null;
    }
}
