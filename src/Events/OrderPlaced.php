<?php

namespace HataShop\Events;

use HataShop\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An order is stored: told once per order, after the commit. A listener that fails does not fail the order.
 */
final class OrderPlaced
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}
}
