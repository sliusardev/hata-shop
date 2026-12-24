<?php

namespace HataShop\Payment;

final class BankTransfer extends PaymentMethod
{
    public function __construct()
    {
        parent::__construct('bank', 30);
    }

    public function label(?string $locale = null): string
    {
        return (string) __('hata-shop::shop.payment.bank.label', [], $locale);
    }

    public function defaultInstructions(?string $locale = null): string
    {
        return (string) __('hata-shop::shop.payment.bank.instructions', [], $locale);
    }
}
