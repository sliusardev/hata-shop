<?php

namespace HataShop\Actions;

use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Payments\AttemptState;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentState;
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

            if ($from !== OrderStatus::New || $order->status === OrderStatus::New) {
                return null;
            }

            $holds = $order->payment_moment === PaymentMoment::HoldAtCheckout->value;

            if ($holds) {
                // a hold nobody paid would reserve money after the confirmation
                $this->payments->sync($order);
            }

            if ($this->due($order)) {
                return $this->link->toPassOn($order, $this->link->handle($order, $userId));
            }

            return $holds ? $this->followHold($order) : null;
        } catch (PaymentFailed $exception) {
            return (string) __('hata-shop::orders.money.failed', ['reason' => $exception->text()]);
        } catch (Throwable $exception) {
            report($exception);

            return (string) __('hata-shop::orders.money.failed', ['reason' => '']);
        }
    }

    /**
     * A hold order that gets no letter: with no money it keeps a payment to press "Pay" on, in place of the closed hold;
     * with money taken, what is still owed is the manager's to ask for.
     *
     * @throws PaymentFailed
     */
    private function followHold(Order $order): ?string
    {
        $order->load('payments.attempts');
        $owed = $this->payments->owed($order);

        if ($owed <= 0) {
            return null;
        }

        if ($this->payments->paid($order) + $this->payments->held($order) === 0) {
            $this->payments->request($order);

            return null;
        }

        return (string) __('hata-shop::orders.money.difference', ['sum' => $this->payments->money($order, $owed)->format()]);
    }

    /**
     * Whether the link is the manager's confirmation's to send: something is owed, none that still works was sent, and the
     * buyer either pays after confirmation, was never taken to a service, or had the money let go or the link closed.
     */
    private function due(Order $order): bool
    {
        $order->load('payments.attempts');

        if (! OnlineMethod::is($order->payment_method) || $this->payments->owed($order) <= 0) {
            return false;
        }

        $links = $order->events()->where('type', OrderEvent::PAYMENT_LINK)->get();

        if ($order->payment_moment !== PaymentMoment::HoldAtCheckout->value) {
            return $links->isEmpty() && ($order->payment_moment === PaymentMoment::AfterConfirmation->value || $this->neverOpened($order));
        }

        // a link to a payment that was closed or let go leads nowhere, so it does not count as sent
        $dead = $order->payments->filter(fn (Payment $payment): bool => in_array($payment->state, [PaymentState::Cancelled, PaymentState::Released], true))->modelKeys();

        return $links->every(fn (OrderEvent $link): bool => in_array($link->data['payment'] ?? null, $dead, true))
            && $this->payments->paid($order) + $this->payments->held($order) === 0
            && ($links->isNotEmpty() || $this->neverOpened($order)
                || $order->payments->contains(fn (Payment $payment): bool => $payment->attempts->contains(fn (PaymentAttempt $attempt): bool => $attempt->state === AttemptState::Released)));
    }

    private function neverOpened(Order $order): bool
    {
        return $order->payments->every(fn (Payment $payment): bool => $payment->attempts->every(fn (PaymentAttempt $attempt): bool => $attempt->isUnopened()));
    }
}
