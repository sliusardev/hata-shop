<?php

namespace HataShop\Cart;

use RuntimeException;

/**
 * An order that was not stored, and the current quote to show the buyer.
 */
final class OrderRefused extends RuntimeException
{
    /**
     * The goods or their prices are not what the buyer saw.
     */
    public const string CHANGED = 'changed';

    /**
     * The delivery method is unknown or not offered.
     */
    public const string DELIVERY = 'delivery';

    /**
     * The payment method is missing, unknown or not offered.
     */
    public const string PAYMENT = 'payment';

    /**
     * @param  self::*  $reason
     */
    public function __construct(public readonly string $reason, public readonly ?Quote $quote = null)
    {
        parent::__construct("The order is refused: {$reason}.");
    }
}
