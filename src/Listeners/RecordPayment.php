<?php

namespace HataShop\Listeners;

use Hata\Events\PaymentChanged;
use Hata\Hata;
use Hata\Models\Payment;
use Hata\Models\PaymentAttempt;
use Hata\Payments\AttemptState;
use HataShop\Enums\OrderStatus;
use HataShop\Messages\OrderHeld;
use HataShop\Messages\OrderPaid;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Payment\OrderPayments;
use HataShop\Payment\OrderPaymentState;
use HataShop\Support\OrderBell;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;

/**
 * Money reserved, received or given back for an order: a line of its history and, once it is paid or reserved or a payment
 * needs a person, a word to the team. The order's state is read from the payments, so a lost event costs no more than this.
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

        [$order, $paid, $flagged, $held, $released] = $told;

        if ($paid) {
            Hata::outbox()->send(OrderPaid::class, $order);
        }

        // reserved for a new order: confirming takes it. Later, a person has to take it by hand
        if ($held && $order->status === OrderStatus::New) {
            Hata::outbox()->send(OrderHeld::class, $order);
        }

        // a hold that ended on an order in work: the goods may leave unpaid
        $lost = $released && ! in_array($order->status, [OrderStatus::New, OrderStatus::Cancelled], true) && $this->payments->owed($order) > 0;

        $title = match (true) {
            $flagged => 'title_payment_check',
            $lost => 'title_hold_lost',
            $paid => 'title_paid',
            $held && $order->status === OrderStatus::New => 'title_held',
            $held && $order->status !== OrderStatus::Cancelled => 'title_held_late',
            default => null,
        };

        if ($title !== null) {
            OrderBell::ring($order->id, $order->number, $order->total(), $title);
        }
    }

    /**
     * Writes the line, unless it says nothing new.
     *
     * @return array{Order, bool, bool, bool, bool}|null the order, whether it has just become paid, whether a person must look,
     *                                                   whether money of the payment has just been reserved as it should be,
     *                                                   whether a hold has just ended untaken
     */
    private function record(Order $order, Payment $payment): ?array
    {
        $held = (int) $payment->attempts->filter(fn (PaymentAttempt $attempt): bool => $attempt->state === AttemptState::Held)->sum('amount');
        $data = ['payment' => $payment->id, 'held' => $held, 'taken' => $payment->captured_amount, 'refunded' => $payment->refunded_amount, 'flag' => $payment->flag?->value];
        $lines = $order->events()->where('type', OrderEvent::MONEY)->get()->pluck('data')->where('payment', $payment->id);
        // a line written before holds names none
        $said = fn (array $line): array => [$line['held'] ?? 0, $line['taken'], $line['refunded'], $line['flag']];
        $last = $lines->last() ?? ['taken' => 0, 'refunded' => 0, 'flag' => null];

        if ($said($data) === $said($last)) {
            return null;
        }

        $data['released'] = ($last['held'] ?? 0) > 0 && $held === 0 && $data['taken'] === 0;

        // only money that came in pays an order: one paid again because an extra payment went back is no news
        $paid = $data['taken'] > (int) $lines->max('taken') && $this->payments->state($order) === OrderPaymentState::Paid && ! $lines->contains('paid', true);
        $flagged = $data['flag'] !== null && ! $lines->contains('flag', $data['flag']);

        $order->events()->create(['type' => OrderEvent::MONEY, 'data' => [...$data, 'paid' => $paid]]);

        return [$order, $paid, $flagged, $held > 0 && $data['flag'] === null && ! $lines->contains(fn (array $line): bool => ($line['held'] ?? 0) > 0), $data['released']];
    }
}
