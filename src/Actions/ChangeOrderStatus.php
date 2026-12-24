<?php

namespace HataShop\Actions;

use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use Illuminate\Support\Facades\DB;

/**
 * Moves an order to a status and records it in its history.
 */
final class ChangeOrderStatus
{
    /**
     * False when the order already has the status: nothing is written. The row is locked, so "from" is what was stored,
     * whatever the caller's copy says.
     */
    public function handle(Order $order, OrderStatus $to, ?int $userId = null): bool
    {
        $changed = DB::transaction(function () use ($order, $to, $userId): bool {
            $stored = Order::query()->lockForUpdate()->findOrFail($order->id);
            $from = $stored->status;

            if ($from === $to) {
                return false;
            }

            $stored->update(['status' => $to]);
            $stored->events()->create(['type' => OrderEvent::STATUS, 'data' => ['from' => $from->value, 'to' => $to->value], 'user_id' => $userId]);

            return true;
        });

        $order->refresh();

        return $changed;
    }
}
