<?php

namespace HataShop\Messages;

use Hata\Outbox\Audience;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Models\OrderItem;
use HataShop\Payment\OrderPayments;
use HataShop\Payment\OrderPaymentState;
use Illuminate\Database\Eloquent\Model;

/**
 * A new order, or one the buyer corrected, told to the shop's team.
 */
class OrderForTeam extends OrderMessage
{
    public static function key(): string
    {
        return 'shop.order-team';
    }

    public static function audience(): Audience
    {
        return Audience::Team;
    }

    protected function lines(): string
    {
        return 'team';
    }

    protected function payment(Order $order): ?string
    {
        $payment = parent::payment($order);

        return $order->exists && app(OrderPayments::class)->state($order) === OrderPaymentState::Awaiting
            ? "{$payment}, ".__('hata-shop::shop.messages.awaiting')
            : $payment;
    }

    public function layouts(): array
    {
        return ['table' => 'hata-shop::mail.shop-order-team.table', ...parent::layouts()];
    }

    /**
     * @param  Order  $record
     */
    public function notice(Model $record): ?string
    {
        $notices = array_filter([
            $record->looksLikeSpam() ? (string) __('hata-shop::shop.messages.suspect') : null,
            $this->corrected($record) ? (string) __('hata-shop::shop.messages.corrected') : null,
        ]);

        return $notices === [] ? null : implode(' ', $notices);
    }

    /**
     * @param  Order  $record
     */
    public function replyTo(Model $record): ?string
    {
        return $record->email;
    }

    /**
     * @param  Order  $record
     */
    public function url(Model $record): ?string
    {
        return $this->adminUrl($record);
    }

    /**
     * @param  Order  $record
     */
    public function payload(Model $record): array
    {
        return [
            'number' => $record->number,
            'total' => $record->total()->toDecimal(),
            'currency' => $record->currency,
            'name' => $record->name,
            'phone' => $record->phone,
            'items' => $record->items->map(fn (OrderItem $item): array => [
                'title' => $item->title, 'variant' => $item->variant_name, 'quantity' => $item->quantity, 'total' => (string) $item->total,
            ])->all(),
            'url' => $this->adminUrl($record),
            'corrected' => $this->corrected($record),
            'suspect' => $record->looksLikeSpam(),
        ];
    }

    private function corrected(Order $order): bool
    {
        return $order->events->contains('type', OrderEvent::CORRECTED);
    }
}
