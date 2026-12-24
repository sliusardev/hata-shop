<?php

namespace HataShop\Events;

use HataShop\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The buyer sent an order again with other contacts or delivery, while it was new: told after the commit. A listener
 * that fails does not fail the order.
 */
final class OrderCorrected
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}
}
