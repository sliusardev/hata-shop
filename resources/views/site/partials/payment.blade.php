{{-- How the order is paid, on its thank-you page. Receives $order. A method the site no longer knows is not told. --}}
@php($payment = $order->payment_method === null ? null : HataShop\Shop::paymentMethods()->find($order->payment_method))
@if ($payment !== null)
    <div class="shop-paying">
        <p><b>{{ __('hata-shop::shop.checkout.payment') }}:</b> {{ $payment->label() }}</p>
        @if ($payment->instructions() !== '')
            <p class="shop-pay-text">{{ $payment->instructions() }}</p>
        @endif
    </div>
@endif
