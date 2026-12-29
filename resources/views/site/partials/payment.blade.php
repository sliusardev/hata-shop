{{--
    How the order is paid, on its thank-you page. Receives $order and $money (`OrderPayments::forBuyer()`, or null).
    A method the site no longer knows is not told.
--}}
@php($payment = $order->payment_method === null ? null : HataShop\Shop::paymentMethods()->find($order->payment_method))
@if ($payment !== null || ($money ?? null) !== null)
    <div class="shop-paying">
        @if ($payment !== null)
            <p><b>{{ __('hata-shop::shop.checkout.payment') }}:</b> {{ $payment->label() }}</p>
            @if ($payment->instructions() !== '' && (($money ?? null) === null || $money['state'] === HataShop\Payment\OrderPaymentState::Awaiting))
                <p class="shop-pay-text">{{ $payment->instructions() }}</p>
            @endif
        @endif
        @include('hata-shop::site.partials.money')
    </div>
@endif
