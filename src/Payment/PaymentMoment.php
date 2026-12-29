<?php

namespace HataShop\Payment;

/**
 * When the buyer of an online method is asked for the money.
 */
enum PaymentMoment: string
{
    case AtCheckout = 'checkout';
    case AfterConfirmation = 'confirmation';
}
