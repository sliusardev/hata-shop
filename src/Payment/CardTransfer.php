<?php

namespace HataShop\Payment;

final class CardTransfer extends PaymentMethod
{
    public function __construct()
    {
        parent::__construct('card', 20);
    }

    public function label(?string $locale = null): string
    {
        return (string) __('hata-shop::shop.payment.card.label', [], $locale);
    }

    public function defaultInstructions(?string $locale = null): string
    {
        return (string) __('hata-shop::shop.payment.card.instructions', [], $locale);
    }
}
