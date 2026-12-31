<?php

namespace HataShop\Actions;

use Hata\Contracts\HataUser;
use Hata\Payments\PaymentFailed;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Payment\OrderPayments;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * A status change with its money: the hold is settled, the status changes, and what follows from it is done. One at a
 * time for an order, so two managers cannot take and give back the same money.
 */
final class MoveOrder
{
    private const int LOCK_SECONDS = 60;

    private const int WAIT_SECONDS = 10;

    public function __construct(private readonly SettleHold $settle, private readonly ChangeOrderStatus $change, private readonly FollowOrderStatus $follow, private readonly OrderPayments $payments) {}

    /**
     * False when nothing is done: the order already has the status, or it is not in `$expected` any more.
     *
     * @return array{bool, string|null} whether it moved, and what the manager has to know or do
     *
     * @throws PaymentFailed when the service refused the money; the status stays
     */
    public function handle(Order $order, OrderStatus $to, ?HataUser $user, ?OrderStatus $expected = null): array
    {
        try {
            return Cache::lock("hata-shop:order-status:{$order->id}", self::LOCK_SECONDS)->block(self::WAIT_SECONDS, function () use ($order, $to, $user, $expected): array {
                $order->refresh();
                $from = $order->status;

                if ($from === $to || ($expected !== null && $from !== $expected)) {
                    return [false, null];
                }

                $settled = $this->settle->handle($order, $to, $user);
                $id = $user === null ? null : (int) $user->getAuthIdentifier();

                if (! $this->change->handle($order, $to, $id, $from)) {
                    return [false, $settled];
                }

                $followed = $this->follow->handle($order, $from, $id);

                return [true, implode(' ', array_filter([$settled, $followed, $settled === null ? $this->leftHeld($order) : null])) ?: null];
            });
        } catch (LockTimeoutException) {
            return [false, null];
        }
    }

    /**
     * Money that landed on a cancelled order while it was being cancelled: nothing else would say so.
     */
    private function leftHeld(Order $order): ?string
    {
        if ($order->status !== OrderStatus::Cancelled) {
            return null;
        }

        $order->load('payments.attempts');

        return $this->payments->held($order) > 0 ? (string) __('hata-shop::orders.money.hold_left') : null;
    }
}
