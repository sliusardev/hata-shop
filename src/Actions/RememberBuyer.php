<?php

namespace HataShop\Actions;

use HataShop\Models\Customer;
use HataShop\Models\Order;

/**
 * Keeps the phone and the delivery of a signed-in buyer's order for the next one. Only what is still empty: an order sent to
 * another city, or for a friend, does not become the usual one.
 */
final class RememberBuyer
{
    public function handle(Order $order): void
    {
        if ($order->user_id === null) {
            return;
        }

        $customer = Customer::query()->firstOrNew(['user_id' => $order->user_id]);
        $customer->phone ??= $order->phone;

        if ($customer->delivery_method === null && $order->deliveryPlace() !== null) {
            $customer->fill($order->only(['delivery_method', 'delivery']));
        }

        $customer->save();
    }
}
