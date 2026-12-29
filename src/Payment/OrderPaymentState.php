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
    case Held = 'held';
    case PartlyPaid = 'partly_paid';
    case Awaiting = 'awaiting';

    /**
     * As the shop's team reads it.
     */
    public function label(): string
    {
        return (string) __("hata-shop::orders.payment_state.{$this->value}");
    }

    public function color(): string
    {
        return match ($this) {
            self::Paid => 'green',
            self::Held => 'sky',
            self::Awaiting, self::PartlyPaid => 'amber',
            self::NeedsCheck => 'red',
            self::Refunded, self::PartlyRefunded, self::Overpaid => 'zinc',
        };
    }
}
