{{--
    One of the buyer's orders. Receives $order with its items, $steps (a list of [status, when]), $pictures and $links by a line's
    id, $again (what the cart is given to order it again), $user, $ordersUrl and $detailsUrl. Makes no query. Nothing here tells what
    is the shop's own: the note, the address the order came from, the spam mark, who changed it. A theme's own: shop/account/order.
--}}
@extends('hata::layouts.site')

@push('head')
    @include('hata-shop::site.partials.head')
@endpush

@php
    $zone = config('hata.panel.timezone');
    $payment = $order->payment_method === null ? null : HataShop\Shop::paymentMethods()->find($order->payment_method);
    $delivery = $order->deliveryMethod();
@endphp

@section('page')
    <div class="shop shop-narrow">
        <p><a href="{{ $ordersUrl }}">← {{ __('hata-shop::shop.account.back') }}</a></p>
        <h1 class="shop-title">{{ __('hata-shop::shop.account.order', ['number' => $order->number]) }}</h1>
        <p class="shop-order-status"><span class="shop-badge shop-badge-{{ $order->status->value }}">{{ $order->status->buyerLabel() }}</span></p>

        <section class="shop-order-part" aria-labelledby="shop-order-steps">
            <h2 id="shop-order-steps">{{ __('hata-shop::shop.account.steps') }}</h2>
            <ol class="shop-steps">
                @foreach ($steps as [$status, $at])
                    <li>{{ $status->buyerLabel() }} <time class="shop-muted" datetime="{{ $at->toIso8601String() }}">{{ $at->tz($zone)->isoFormat('LLL') }}</time></li>
                @endforeach
            </ol>
        </section>

        <section class="shop-order-part" aria-labelledby="shop-order-goods">
            <h2 id="shop-order-goods">{{ __('hata-shop::shop.cart.goods') }}</h2>
            <ul class="shop-lines">
                @foreach ($order->items as $item)
                    <li class="shop-line">
                        <span class="shop-line-picture">
                            @if ($pictures[$item->id] ?? null)
                                <img src="{{ $pictures[$item->id]->thumbUrl() ?? $pictures[$item->id]->url() }}" alt="" loading="lazy" decoding="async">
                            @endif
                        </span>
                        <span class="shop-line-name">
                            @if (isset($links[$item->id]))
                                <a href="{{ $links[$item->id] }}">{{ $item->title }}</a>
                            @else
                                <b>{{ $item->title }}</b>
                            @endif
                            <span class="shop-muted">@if ($item->variant_name !== null){{ $item->variant_name }}, @endif{{ $item->unitPrice()->format() }} × {{ $item->quantity }}</span>
                        </span>
                        <span class="shop-line-total">{{ $item->total()->format() }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="shop-price"><span>{{ __('hata-shop::shop.cart.total') }}:</span> <span>{{ $order->total()->format() }}</span></p>
            <p class="shop-muted">{{ __('hata-shop::shop.cart.delivery_note') }}</p>
            @if ($again !== [])
                <p class="shop-sum"><a class="shop-button" href="{{ HataShop\Shop::cartUrl() }}" data-shop-again="{{ json_encode($again) }}">{{ __('hata-shop::shop.account.again') }}</a></p>
            @endif
        </section>

        @if ($delivery !== null || $order->deliveryPlace() !== null)
            <section class="shop-order-part" aria-labelledby="shop-order-delivery">
                <h2 id="shop-order-delivery">{{ __('hata-shop::shop.checkout.delivery') }}</h2>
                @if ($delivery !== null)
                    <p>{{ $delivery->label() }}</p>
                @endif
                @foreach ($order->deliveryRows() as $name => $value)
                    <p><span class="shop-muted">{{ $name }}:</span> {{ $value }}</p>
                @endforeach
            </section>
        @endif

        @if ($payment !== null)
            <section class="shop-order-part" aria-labelledby="shop-order-payment">
                <h2 id="shop-order-payment">{{ __('hata-shop::shop.checkout.payment') }}</h2>
                <p>{{ $payment->label() }}</p>
                @php($words = ($money['url'] ?? null) === null ? $payment->instructions() : $payment->writtenInstructions())
                @if ($order->status->isOpen() && $words !== '' && ($money === null || $money['state'] === HataShop\Payment\OrderPaymentState::Awaiting))
                    <p class="shop-pay-text">{{ $words }}</p>
                @endif
                @include('hata-shop::site.partials.money')
            </section>
        @endif

        @if (filled($order->comment))
            <section class="shop-order-part" aria-labelledby="shop-order-comment">
                <h2 id="shop-order-comment">{{ __('hata-shop::shop.account.comment') }}</h2>
                <p class="shop-pay-text">{{ $order->comment }}</p>
            </section>
        @endif

        <div class="shop-order-part">
            @include('hata-shop::site.partials.phones', ['label' => __('hata-shop::shop.account.ask')])
        </div>
    </div>
@endsection
