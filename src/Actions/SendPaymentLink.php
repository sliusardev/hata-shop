<?php

namespace HataShop\Actions;

use Hata\Hata;
use Hata\Models\OutgoingSetting;
use Hata\Models\PaymentGateway;
use Hata\Payments\PaymentFailed;
use HataShop\Messages\OrderPaymentDue;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Payment\OnlineMethod;
use HataShop\Payment\OrderPayments;

/**
 * Makes or refreshes the payment of what an order owes, tells the buyer where to pay it and notes that in the history.
 */
final class SendPaymentLink
{
    public function __construct(private readonly OrderPayments $payments) {}

    /**
     * The address of the payment's page: without an email the manager passes it on.
     *
     * @throws PaymentFailed
     */
    public function handle(Order $order, ?int $userId): string
    {
        $gateway = PaymentGateway::query()->find(OnlineMethod::gatewayId($order->payment_method));

        if (Hata::features()->inactive('payments')) {
            throw PaymentFailed::because('off');
        }

        // a suspect order is asked for no money until a person has confirmed it
        if ($order->looksLikeSpam()) {
            throw new PaymentFailed((string) __('hata-shop::orders.money.suspect'));
        }

        // nobody is sent to a test gateway's page in production: it is not there
        if ($gateway === null || ($gateway->test_mode && app()->isProduction())) {
            throw PaymentFailed::because('gateway_off');
        }

        $payment = $this->payments->request($order) ?? throw PaymentFailed::because('amount');

        $order->events()->create(['type' => OrderEvent::PAYMENT_LINK, 'data' => ['payment' => $payment->id], 'user_id' => $userId]);

        if (filled($order->email)) {
            Hata::outbox()->send(OrderPaymentDue::class, $order);
        }

        return hata_payment_url($payment);
    }

    /**
     * What the manager is told when no letter carries the link to the buyer; null when one does.
     */
    public function toPassOn(Order $order, string $url): ?string
    {
        $reason = match (true) {
            blank($order->email) => 'copy',
            ! OutgoingSetting::for(OrderPaymentDue::key())->is_active => 'off',
            default => null,
        };

        return $reason === null ? null : (string) __("hata-shop::orders.money.{$reason}", ['url' => $url]);
    }
}
