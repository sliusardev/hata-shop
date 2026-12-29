<?php

namespace HataShop\Listeners;

use HataShop\Events\OrderPlaced;
use HataShop\Support\OrderBell;

use function Illuminate\Support\defer;

/**
 * Puts a new order under the bell of everyone who may view orders.
 */
final class RingTheBell
{
    /**
     * Once the response is sent, so the buyer waits for none of it. The number and the sum only: a notification outlives
     * the order.
     */
    public function handle(OrderPlaced $event): void
    {
        [$id, $number, $total, $title] = [$event->order->id, $event->order->number, $event->order->total(), $event->order->looksLikeSpam() ? 'title_suspect' : 'title'];

        defer(fn () => OrderBell::ring($id, $number, $total, $title), always: true);
    }
}
