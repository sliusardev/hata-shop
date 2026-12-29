<?php

namespace HataShop\Actions;

use Hata\Hata;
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
}
