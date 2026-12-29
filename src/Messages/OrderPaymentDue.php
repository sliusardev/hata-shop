<?php

namespace HataShop\Messages;

use HataShop\Models\Order;
use HataShop\Shop;

/**
 * "Pay for the order", by email to the buyer. On from the start: without it paying after confirmation does nothing.
 */
class OrderPaymentDue extends OrderForCustomer
{
    public static function key(): string
    {
        return 'shop.order-payment';
    }

    public function startsActive(): bool
    {
        return true;
    }

    /**
     * The letter carries the link, so only the owner's own words go with it.
     */
    protected function instructions(Order $order): string
    {
        return Shop::paymentMethods()->find((string) $order->payment_method)?->writtenInstructions(app()->getLocale()) ?? '';
    }

    protected function lines(): string
    {
        return 'payment';
    }

    /**
     * The order's letter: its goods, what to pay and the button.
     */
    public function layouts(): array
    {
        return ['full' => 'hata-shop::mail.shop-order-customer.full'];
    }
}
