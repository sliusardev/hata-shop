<?php

namespace HataShop\Listeners;

use Hata\Hata;
use HataShop\Events\OrderCorrected;
use HataShop\Events\OrderPlaced;
use HataShop\Messages\OrderForCustomer;
use HataShop\Messages\OrderForTeam;

/**
 * The team hears of a new order and of a corrected one; the buyer of a new one,
 * but not of one that looks like a robot's, which may name a stranger's address. `Outbox::send()` never throws.
 */
final class SendOrderMessages
{
    public function handle(OrderPlaced|OrderCorrected $event): void
    {
        Hata::outbox()->send(OrderForTeam::class, $event->order);

        if ($event instanceof OrderPlaced && ! $event->order->looksLikeSpam()) {
            Hata::outbox()->send(OrderForCustomer::class, $event->order);
        }
    }
}
