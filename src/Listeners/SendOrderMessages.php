<?php

namespace HataShop\Listeners;

use Hata\Hata;
use HataShop\Events\OrderCorrected;
use HataShop\Events\OrderPlaced;
use HataShop\Messages\OrderForCustomer;
use HataShop\Messages\OrderForTeam;

/**
 * The team hears of a new order and of a corrected one; the buyer of a new one. `Outbox::send()` never throws.
 */
final class SendOrderMessages
{
    public function handle(OrderPlaced|OrderCorrected $event): void
    {
        Hata::outbox()->send(OrderForTeam::class, $event->order);

        if ($event instanceof OrderPlaced) {
            Hata::outbox()->send(OrderForCustomer::class, $event->order);
        }
    }
}
