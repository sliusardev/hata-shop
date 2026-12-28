{{--
    The buyer's orders. Receives $orders (a paginator; an order has `pieces`), $again (order id => what the cart is given to order
    it again), $askToConfirm, $user, $ordersUrl and $detailsUrl. Makes no query. A theme's own: shop/account/orders.
--}}
@extends('hata::layouts.site')

@push('head')
    @include('hata-shop::site.partials.head')
@endpush

@section('page')
    <div class="shop shop-narrow">
        <h1 class="shop-title">{{ __('hata-shop::shop.account.orders') }}</h1>
        @include('hata-shop::site.partials.account-nav', ['current' => 'orders'])

        @if (session('shop-account') === 'confirm')
            <p class="shop-status" role="status">{{ __('hata-shop::shop.account.saved.confirm') }}</p>
        @elseif ($askToConfirm)
            <form class="shop-status shop-account-confirm" method="POST" action="{{ route('hata-shop.account.confirm', ['locale' => app()->getLocale()]) }}">
                @csrf
                <p>{{ __('hata-shop::shop.account.confirm', ['email' => $user->email]) }}</p>
                @error('email', 'confirm')
                    <p class="shop-error" role="alert">{{ $message }}</p>
                @enderror
                <button type="submit" class="shop-button shop-button-plain">{{ __('hata-shop::shop.account.send') }}</button>
            </form>
        @endif

        @if ($orders->isEmpty())
            <p class="shop-lead">{{ __('hata-shop::shop.account.empty') }}</p>
            @if (list_url('shop-categories'))
                <p class="shop-sum"><a class="shop-button" href="{{ list_url('shop-categories') }}">{{ __('hata-shop::shop.cart.catalogue') }}</a></p>
            @endif
        @else
            <ul class="shop-orders">
                @foreach ($orders as $order)
                    <li class="shop-order">
                        <h2 class="shop-order-number"><a href="{{ $ordersUrl }}/{{ $order->number }}">{{ __('hata-shop::shop.account.order', ['number' => $order->number]) }}</a></h2>
                        <span class="shop-badge shop-badge-{{ $order->status->value }}">{{ $order->status->buyerLabel() }}</span>
                        <p class="shop-muted">{{ $order->created_at?->tz(config('hata.panel.timezone'))->isoFormat('LL') }}, {{ trans_choice('hata-shop::shop.account.pieces', $order->pieces) }}</p>
                        <p class="shop-order-total">{{ $order->total()->format() }}</p>
                        @if ($again[$order->id] !== [])
                            <a class="shop-button shop-button-plain" href="{{ HataShop\Shop::cartUrl() }}" data-shop-again="{{ json_encode($again[$order->id]) }}">{{ __('hata-shop::shop.account.again') }}<span class="shop-hidden">: {{ __('hata-shop::shop.account.order', ['number' => $order->number]) }}</span></a>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($orders->hasPages())
                <nav class="shop-pages" aria-label="{{ __('hata-shop::shop.account.pages') }}">
                    @if (! $orders->onFirstPage())
                        <a class="shop-button shop-button-plain" href="{{ $orders->previousPageUrl() }}" rel="prev">{{ __('hata-shop::shop.account.newer') }}</a>
                    @endif
                    <span class="shop-muted">{{ $orders->currentPage() }} / {{ $orders->lastPage() }}</span>
                    @if ($orders->hasMorePages())
                        <a class="shop-button shop-button-plain" href="{{ $orders->nextPageUrl() }}" rel="next">{{ __('hata-shop::shop.account.older') }}</a>
                    @endif
                </nav>
            @endif
        @endif
    </div>
@endsection
