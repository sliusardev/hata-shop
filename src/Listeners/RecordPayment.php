<?php

namespace HataShop\Listeners;

use Hata\Events\PaymentChanged;
use Hata\Hata;
use Hata\Models\Payment;
use HataShop\Messages\OrderPaid;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Payment\OrderPayments;
use HataShop\Payment\OrderPaymentState;
use HataShop\Support\OrderBell;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;

/**
 * Money received or given back for an order: a line of its history and, once it is paid or a payment needs a person, a
 * word to the team. The order's state is read from the payments, so a lost event costs no more than this.
 */
final class RecordPayment implements ShouldQueue
{
    public function __construct(private readonly OrderPayments $payments) {}

    public function handle(PaymentChanged $event): void
    {
        $payment = $event->payment;

        if ($payment->subject_type !== 'shop_order') {
            return;
        }

        $told = DB::transaction(function () use ($payment): ?array {
            // two events of one order at once: the second waits, then finds the first's line
            $order = Order::query()->lockForUpdate()->find($payment->subject_id);
            $payment = Payment::query()->find($payment->id);

            return $order === null || $payment === null ? null : $this->record($order, $payment);
        });

        // money received or given back changes what is owed, whichever payment it came on: an open link must not take more
        $order = Order::query()->find($payment->subject_id);

        if ($order !== null) {
            rescue(fn () => $this->payments->sync($order));
        }

        if ($told === null) {
            return;
        }

        [$order, $paid, $flagged] = $told;

        if ($paid) {
            Hata::outbox()->send(OrderPaid::class, $order);
        }

        if ($paid || $flagged) {
            OrderBell::ring($order->id, $order->number, $order->total(), $flagged ? 'title_payment_check' : 'title_paid');
        }
    }

    /**
     * Writes the line, unless it says nothing new.
     *
     * @return array{Order, bool, bool}|null the order, whether it has just become paid, whether a person must look
     */
    private function record(Order $order, Payment $payment): ?array
    {
        $data = ['payment' => $payment->id, 'taken' => $payment->captured_amount, 'refunded' => $payment->refunded_amount, 'flag' => $payment->flag?->value];
        $lines = $order->events()->where('type', OrderEvent::MONEY)->get()->pluck('data')->where('payment', $payment->id);

        if (($data['taken'] === 0 && $data['refunded'] === 0 && $data['flag'] === null)
            || $lines->contains(fn (array $line): bool => [$line['taken'], $line['refunded'], $line['flag']] === [$data['taken'], $data['refunded'], $data['flag']])) {
            return null;
        }

        // only money that came in pays an order: one paid again because an extra payment went back is no news
        $paid = $data['taken'] > (int) $lines->max('taken') && $this->payments->state($order) === OrderPaymentState::Paid && ! $lines->contains('paid', true);
        $flagged = $data['flag'] !== null && ! $lines->contains('flag', $data['flag']);

        $order->events()->create(['type' => OrderEvent::MONEY, 'data' => [...$data, 'paid' => $paid]]);

        return [$order, $paid, $flagged];
    }
}
