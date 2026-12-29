<?php

namespace HataShop\Payment;

/**
 * Where an order stands with its money (`OrderPayments::state()`).
 */
enum OrderPaymentState: string
{
    case NeedsCheck = 'needs_check';
    case Refunded = 'refunded';
    case PartlyRefunded = 'partly_refunded';
    case Overpaid = 'overpaid';
    case Paid = 'paid';
    case PartlyPaid = 'partly_paid';
    case Awaiting = 'awaiting';
}
