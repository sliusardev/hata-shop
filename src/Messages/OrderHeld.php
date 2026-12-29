<?php

namespace HataShop\Messages;

use Carbon\CarbonInterface;
use Hata\Models\Payment;
use Hata\Payments\PaymentState;
use HataShop\Models\Order;
use Illuminate\Database\Eloquent\Model;

/**
 * Money was reserved for an order that waits to be confirmed, told to the shop's team with the day the hold ends.
 */
final class OrderHeld extends OrderPaid
{
    public static function key(): string
    {
        return 'shop.order-held';
    }

    protected function lines(): string
    {
        return 'held';
    }

    public function placeholders(): array
    {
        return [...parent::placeholders(), 'until' => (string) __('hata-shop::orders.placeholders.until')];
    }

    /**
     * @param  Order  $record
     */
    public function values(Model $record): array
    {
        return [...parent::values($record), 'until' => (string) $this->until($record)?->isoFormat('LL')];
    }

    /**
     * @param  Order  $record
     */
    public function payload(Model $record): array
    {
        return [...parent::payload($record), 'until' => $this->until($record)?->toIso8601String()];
    }

    /**
     * When the first of the order's holds ends, in the site's timezone.
     */
    private function until(Order $order): ?CarbonInterface
    {
        // the invented order of the preview has nothing stored
        $until = $order->exists
            ? $order->payments()->where('state', PaymentState::Held)->get()->map(fn (Payment $payment) => $payment->held_until)->filter()->sort()->first()
            : now()->addDays(7);

        return $until?->copy()->setTimezone(config('hata.panel.timezone'));
    }
}
