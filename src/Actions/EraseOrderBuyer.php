<?php

namespace HataShop\Actions;

use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use Illuminate\Support\Facades\DB;

/**
 * Erases for good who the buyer of a closed order is; its number, goods and sums stay, so the shop's figures do too.
 */
final class EraseOrderBuyer
{
    /**
     * An order in work needs its buyer.
     */
    public static function allows(Order $order): bool
    {
        return in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true) && ! $order->buyerErased();
    }

    /**
     * False when nothing is written: the order is in work again, or erased already.
     */
    public function handle(Order $order, ?int $userId): bool
    {
        $done = DB::transaction(function () use ($order, $userId): bool {
            $stored = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! self::allows($stored)) {
                return false;
            }

            $stored->update([
                'name' => '—',
                'phone' => '',
                ...array_fill_keys(['user_id', 'email', 'delivery', 'comment', 'manager_note', 'page_url', 'ip'], null),
            ]);
            // what the contacts were before the buyer corrected them
            $stored->events()->where('type', OrderEvent::CORRECTED)->update(['data' => null]);
            // where the messages went is the buyer's address too
            $stored->deliveries()->delete();
            $stored->events()->create(['type' => OrderEvent::ERASED, 'user_id' => $userId]);

            return true;
        });

        $order->refresh()->unsetRelation('events');

        return $done;
    }
}
