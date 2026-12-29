<?php

namespace HataShop\Payment;

/**
 * When the buyer of an online method is asked for the money.
 */
enum PaymentMoment: string
{
    case AtCheckout = 'checkout';
    case AfterConfirmation = 'confirmation';
    // reserved as the order is placed, taken when it is confirmed
    case HoldAtCheckout = 'hold';

    public function isAtCheckout(): bool
    {
        return $this !== self::AfterConfirmation;
    }
}
