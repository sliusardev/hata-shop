<?php

namespace HataShop\Payment;

use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Models\PaymentGateway;
use Hata\Payments\AttemptState;
use Hata\Payments\Cashier;
use Hata\Payments\Currency;
use Hata\Payments\PaymentFailed;
use Hata\Payments\PaymentMode;
use Hata\Payments\Redirect;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Support\Money;
use Illuminate\Support\Collection;
use Throwable;

/**
 * What an order owes and how it is asked for: every page, filter and action asks here. It reads `payments.attempts`,
 * which a list loads for all its orders at once, and writes through `Cashier` alone.
 */
final class OrderPayments
{
    public function __construct(private readonly Cashier $cashier) {}

    /**
     * The first that fits; null for an order paid outside the site that has no money of its own here.
     */
    public function state(Order $order): ?OrderPaymentState
    {
        $payments = $this->counted($order);
        $total = $order->paymentAmount();
        $taken = (int) $payments->sum('captured_amount');
        $refunded = (int) $payments->sum('refunded_amount');
        $kept = $taken - $refunded;
        $held = $this->held($order);

        return match (true) {
            $payments->contains(fn (Payment $payment): bool => $payment->flag !== null) => OrderPaymentState::NeedsCheck,
            // money given back is never asked for again
            $refunded > 0 && $kept < $total => $kept === 0 ? OrderPaymentState::Refunded : OrderPaymentState::PartlyRefunded,
            $kept > $total => OrderPaymentState::Overpaid,
            $kept > 0 && $kept === $total => OrderPaymentState::Paid,
            $held > 0 && $kept + $held >= $total => OrderPaymentState::Held,
            $taken > 0 || $held > 0 => OrderPaymentState::PartlyPaid,
            OnlineMethod::is($order->payment_method) && $order->status !== OrderStatus::Cancelled => OrderPaymentState::Awaiting,
            default => null,
        };
    }

    /**
     * What was taken less what was given back, in minor units.
     */
    public function paid(Order $order): int
    {
        $payments = $this->counted($order);

        return (int) ($payments->sum('captured_amount') - $payments->sum('refunded_amount'));
    }

    /**
     * What is reserved on the buyer's card and not yet taken, in minor units.
     */
    public function held(Order $order): int
    {
        return (int) $this->counted($order)->sum(fn (Payment $payment): int => (int) $payment->attempts
            ->filter(fn (PaymentAttempt $attempt): bool => $attempt->state === AttemptState::Held)
            ->sum('amount'));
    }

    /**
     * How the money still owed is asked for: a new order's first may be reserved, any other is taken.
     */
    public function mode(Order $order): PaymentMode
    {
        return $order->payment_moment === PaymentMoment::HoldAtCheckout->value && $order->status === OrderStatus::New
            && $this->paid($order) === 0 && $this->held($order) === 0 ? PaymentMode::Hold : PaymentMode::Charge;
    }

    /**
     * What there is to pay, in minor units.
     */
    public function owed(Order $order): int
    {
        return $order->status !== OrderStatus::Cancelled && in_array($this->state($order), [OrderPaymentState::Awaiting, OrderPaymentState::PartlyPaid], true)
            ? max(0, $order->paymentAmount() - $this->paid($order) - $this->held($order))
            : 0;
    }

    /**
     * The payment of what is owed, the open one again; null where there is nothing to ask for, or no gateway to ask with.
     *
     * @throws PaymentFailed
     */
    public function request(Order $order): ?Payment
    {
        $order->load('payments.attempts');
        $gateway = $this->gatewayOf($order);

        if ($gateway === null || $order->status === OrderStatus::Cancelled || $this->owed($order) <= 0) {
            return null;
        }

        $payment = $this->cashier->request($order, $gateway, $this->mode($order));
        $order->unsetRelation('payments');

        return $payment;
    }

    /**
     * Brings the open payments to what the order owes now, by the method it has now.
     *
     * @throws PaymentFailed
     */
    public function sync(Order $order): void
    {
        $order->load('payments.attempts');
        $gateway = OnlineMethod::gatewayId($order->payment_method);
        $owed = $this->owed($order);

        $refused = null;

        foreach ($order->payments->filter(fn (Payment $payment): bool => $payment->isOpen()) as $payment) {
            try {
                if ($owed <= 0 || $payment->gateway_id !== $gateway || $payment->mode !== $this->mode($order)) {
                    $this->cashier->cancel($payment, null);
                } elseif ($payment->amount !== $owed) {
                    $this->request($order);
                }
            } catch (PaymentFailed $exception) {
                // one payment whose money has just arrived must not leave the others open
                $refused = $exception;
            }
        }

        $order->unsetRelation('payments');

        if ($refused !== null) {
            throw $refused;
        }
    }

    /**
     * Where the buyer goes to pay now: the service's own address, else the payment's page. Null where nothing can be
     * started; the order is made whatever happens here. Never inside a transaction.
     */
    public function start(Order $order): ?string
    {
        if ($order->looksLikeSpam()) {
            return null;
        }

        try {
            $payment = $this->request($order);

            if ($payment === null) {
                return null;
            }

            $step = $this->cashier->start($payment);

            return $step instanceof Redirect ? $step->url : hata_payment_url($payment);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * What the buyer is shown of the money, with the address to pay at while there is a payment to pay. It makes nothing.
     *
     * @return array{state: OrderPaymentState, url: string|null, owed: Money}|null
     */
    public function forBuyer(Order $order): ?array
    {
        $state = $this->state($order);

        // money still reserved for a cancelled order is the manager's to give back: there is nothing to promise the buyer
        if ($state === null || ($state === OrderPaymentState::Held && $order->status === OrderStatus::Cancelled)) {
            return null;
        }

        $owed = $this->owed($order);
        $gateway = OnlineMethod::gatewayId($order->payment_method);
        $payment = $owed > 0 && ! $order->looksLikeSpam()
            ? $order->payments->first(fn (Payment $payment): bool => $payment->gateway_id === $gateway && $payment->isOpen())
            : null;

        return [
            'state' => $state,
            'url' => $payment === null ? null : hata_payment_url($payment),
            'owed' => $this->money($order, $owed),
        ];
    }

    /**
     * A sum of the order's payments, to show it.
     */
    public function money(Order $order, int $minor): Money
    {
        return Money::fromDecimal(number_format(Currency::toMajor($minor, $order->paymentCurrency()), 2, '.', ''), $order->currency);
    }

    /**
     * The payments in the order's currency that are real money (a test is not, in production).
     *
     * @return Collection<int, Payment>
     */
    private function counted(Order $order): Collection
    {
        $order->loadMissing('payments.attempts');

        return $order->payments->toBase()->filter(fn (Payment $payment): bool => $payment->currency === $order->paymentCurrency() && $payment->countsAsMoney());
    }

    private function gatewayOf(Order $order): ?PaymentGateway
    {
        $id = OnlineMethod::gatewayId($order->payment_method);

        return $id === null ? null : PaymentGateway::query()->find($id);
    }
}
