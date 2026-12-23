{{-- The cart. The script fills the lines: the cart lives in the browser. A theme's own: shop/cart. --}}
@extends('hata::layouts.site')

@push('head')
    <link rel="stylesheet" href="{{ HataShop\Shop::stylesheet() }}">
@endpush

@section('page')
    <div class="shop shop-narrow">
        <h1 class="shop-title">{{ __('hata-shop::shop.cart.title') }}</h1>

        <noscript>@include('hata-shop::site.partials.phones', ['label' => __('hata-shop::shop.checkout.no_script')])</noscript>

        <p class="shop-status" data-shop-status role="status"></p>
        <div data-shop-cart aria-busy="true"></div>

        <div data-shop-empty hidden>
            <p class="shop-lead">{{ __('hata-shop::shop.cart.empty') }}</p>
            @if (list_url('shop-categories'))
                <p><a class="shop-button" href="{{ list_url('shop-categories') }}">{{ __('hata-shop::shop.cart.catalogue') }}</a></p>
            @endif
        </div>

        <div class="shop-sum" data-shop-filled hidden>
            <p class="shop-price"><span>{{ __('hata-shop::shop.cart.total') }}:</span> <span data-shop-total></span></p>
            <p class="shop-muted">{{ __('hata-shop::shop.cart.delivery_note') }}</p>
            <p><a class="shop-button" href="{{ HataShop\Shop::checkoutUrl() }}">{{ __('hata-shop::shop.cart.checkout') }}</a></p>
        </div>
    </div>
@endsection
