<?php

namespace HataShop\Payment;

final class CashOnDelivery extends PaymentMethod
{
    public function __construct()
    {
        parent::__construct('on-delivery', 10);
    }

    public function label(?string $locale = null): string
    {
        return (string) __('hata-shop::shop.payment.on_delivery.label', [], $locale);
    }

    public function defaultInstructions(?string $locale = null): string
    {
        return (string) __('hata-shop::shop.payment.on_delivery.instructions', [], $locale);
    }
}
