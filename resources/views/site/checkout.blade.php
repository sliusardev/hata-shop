{{--
    The checkout: the buyer's contacts and what is ordered. Receives $methods (the delivery methods offered). A theme's
    own: shop/checkout.
--}}
@extends('hata::layouts.site')

@push('head')
    @include('hata-shop::site.partials.head')
@endpush

@section('page')
    <div class="shop">
        <h1 class="shop-title">{{ __('hata-shop::shop.checkout.title') }}</h1>
        <p class="shop-lead">{{ __('hata-shop::shop.checkout.lead') }}</p>

        <noscript>@include('hata-shop::site.partials.phones', ['label' => __('hata-shop::shop.checkout.no_script')])</noscript>

        <p class="shop-status" data-shop-status role="status"></p>

        <div data-shop-empty hidden>
            <p class="shop-lead">{{ __('hata-shop::shop.cart.empty') }}</p>
        </div>

        <div class="shop-checkout" data-shop-filled hidden>
            @include('hata-shop::site.partials.order-form', ['source' => 'cart'])

            <section aria-labelledby="shop-goods">
                <h2 id="shop-goods">{{ __('hata-shop::shop.cart.goods') }}</h2>
                <div data-shop-cart></div>
                <p class="shop-price"><span>{{ __('hata-shop::shop.cart.total') }}:</span> <span data-shop-total></span></p>
                <p class="shop-muted">{{ __('hata-shop::shop.cart.delivery_note') }}</p>
            </section>
        </div>
    </div>
@endsection
