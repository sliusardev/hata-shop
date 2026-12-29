<?php

namespace HataShop\Actions;

use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Payments\PaymentFailed;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Payment\OnlineMethod;
use HataShop\Payment\OrderPayments;
use HataShop\Payment\PaymentMoment;
use Throwable;

/**
 * What an order's money does after its status has changed: confirmed, the link goes to who was not sent to pay;
 * cancelled, the open payments are closed. It never stops the change itself.
 */
final class FollowOrderStatus
{
    public function __construct(private readonly OrderPayments $payments, private readonly SendPaymentLink $link) {}

    /**
     * What the manager has to know or do; null when nothing.
     */
    public function handle(Order $order, OrderStatus $from, ?int $userId): ?string
    {
        try {
            if ($order->status === OrderStatus::Cancelled) {
                $this->payments->sync($order);
                $order->load('payments.attempts');

                return $this->payments->paid($order) > 0 ? (string) __('hata-shop::orders.money.give_back') : null;
            }

            if ($from !== OrderStatus::New || $order->status === OrderStatus::New || ! $this->due($order)) {
                return null;
            }

            return $this->link->toPassOn($order, $this->link->handle($order, $userId));
        } catch (PaymentFailed $exception) {
            return (string) __('hata-shop::orders.money.failed', ['reason' => $exception->text()]);
        } catch (Throwable $exception) {
            report($exception);

            return (string) __('hata-shop::orders.money.failed', ['reason' => '']);
        }
    }

    /**
     * Whether the link is the manager's confirmation's to send: something is owed, none was sent, and the buyer either
     * pays after confirmation or was never taken to a service.
     */
    private function due(Order $order): bool
    {
        $order->load('payments.attempts');

        return OnlineMethod::is($order->payment_method)
            && $this->payments->owed($order) > 0
            && ! $order->events()->where('type', OrderEvent::PAYMENT_LINK)->exists()
            && ($order->payment_moment === PaymentMoment::AfterConfirmation->value
                || $order->payments->every(fn (Payment $payment): bool => $payment->attempts->every(fn (PaymentAttempt $attempt): bool => $attempt->isUnopened())));
    }
}
