{{--
    The page after an order. Receives $order with its items, $accountUrl (the orders of who is signed in, or null)
    and $registerUrl (sign-up for a guest, or null). The address may be shared, so nothing here tells who ordered:
    no name, phone, delivery or comment. A theme's own: shop/thanks.
--}}
@extends('hata::layouts.site')

@push('head')
    @include('hata-shop::site.partials.head')
@endpush

@section('page')
    <div class="shop shop-narrow">
        <h1 class="shop-title">{{ __('hata-shop::shop.thanks.title') }}</h1>
        <p class="shop-lead">{{ __('hata-shop::shop.thanks.number', ['number' => $order->number]) }}. {{ __('hata-shop::shop.thanks.next') }}</p>

        <ul class="shop-lines">
            @foreach ($order->items as $item)
                <li class="shop-line shop-line-plain">
                    <span class="shop-line-name">{{ $item->title }} <span class="shop-muted">@if ($item->variant_name !== null){{ $item->variant_name }}, @endif{{ $item->unitPrice()->format() }} × {{ $item->quantity }}</span></span>
                    <span class="shop-line-total">{{ $item->total()->format() }}</span>
                </li>
            @endforeach
        </ul>

        @include('hata-shop::site.partials.payment')

        <div class="shop-sum">
            <p class="shop-price"><span>{{ __('hata-shop::shop.cart.total') }}:</span> <span>{{ $order->total()->format() }}</span></p>
            <p class="shop-muted">{{ __('hata-shop::shop.cart.delivery_note') }}</p>
            @if (list_url('shop-categories'))
                <p><a class="shop-button" href="{{ list_url('shop-categories') }}">{{ __('hata-shop::shop.thanks.back') }}</a></p>
            @endif
            @if ($accountUrl !== null)
                <p><a href="{{ $accountUrl }}">{{ __('hata-shop::shop.thanks.orders') }}</a></p>
            @elseif ($registerUrl !== null)
                <p><a href="{{ $registerUrl }}">{{ __('hata-shop::shop.thanks.register') }}</a> {{ __('hata-shop::shop.thanks.register_note') }}</p>
            @endif
        </div>
    </div>
@endsection
