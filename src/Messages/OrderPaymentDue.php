<?php

namespace HataShop\Messages;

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
