<?php

namespace HataShop\Actions;

use Closure;
use Hata\Contracts\HataUser;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentOperation;
use Hata\Payments\PaymentState;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Payment\OrderPayments;

/**
 * What becomes of the money reserved for an order as it leaves `new` or is cancelled: taken or given back, before the
 * status changes, so a service that says no leaves the order as it was. Never inside a transaction.
 */
final class SettleHold
{
    public function __construct(private readonly OrderPayments $payments, private readonly Cashier $cashier) {}

    /**
     * What the manager has to know; null when nothing.
     *
     * @throws PaymentFailed when the service clearly refused
     */
    public function handle(Order $order, OrderStatus $to, ?HataUser $user): ?string
    {
        $order->load('payments.attempts');
        // oldest first
        $reserved = $order->payments->sortBy('id')->filter(fn (Payment $payment): bool => $this->attempt($payment) !== null);

        $warnings = match (true) {
            $to === OrderStatus::Cancelled => $reserved->map(fn (Payment $payment): ?string => $this->ask($payment, PaymentOperation::Release, fn () => $this->cashier->release($payment, $user)))->all(),
            $order->status === OrderStatus::New && $to !== OrderStatus::New => $this->capture($order, $reserved->all(), $user),
            default => [],
        };

        $order->unsetRelation('payments');

        return implode(' ', array_unique(array_filter($warnings))) ?: null;
    }

    /**
     * @param  array<int, Payment>  $reserved
     * @return list<string|null>
     */
    private function capture(Order $order, array $reserved, ?HataUser $user): array
    {
        $left = $order->paymentAmount() - $this->payments->paid($order);
        $warnings = [];

        foreach ($reserved as $payment) {
            // a test's money in production is none of the order's
            if ($payment->currency !== $order->paymentCurrency() || ! $payment->countsAsMoney()) {
                continue;
            }

            if ($payment->state !== PaymentState::Held) {
                $warnings[] = (string) __('hata-shop::orders.money.hold_check');

                continue;
            }

            $amount = min((int) $this->attempt($payment)?->amount, $left);

            if ($amount <= 0) {
                $warnings[] = (string) __('hata-shop::orders.money.hold_left');

                continue;
            }

            $warnings[] = $this->ask($payment, PaymentOperation::Capture, fn () => $this->cashier->capture($payment, $amount, $user));
            $left -= $amount;
        }

        return $warnings;
    }

    private function attempt(Payment $payment): ?PaymentAttempt
    {
        return $payment->attempts->first(fn (PaymentAttempt $attempt): bool => $attempt->state === AttemptState::Held);
    }

    /**
     * No answer, or the same thing already asked: it may be done, so the order goes on and the manager is told.
     *
     * @param  Closure(): Payment  $call
     *
     * @throws PaymentFailed
     */
    private function ask(Payment $payment, PaymentOperation $operation, Closure $call): ?string
    {
        try {
            $call();

            return null;
        } catch (PaymentFailed $exception) {
            if (! $exception->unanswered && Payment::query()->find($payment->id)?->operation !== $operation) {
                throw $exception;
            }

            return (string) __("hata-shop::orders.money.{$operation->value}_checking");
        }
    }
}
