{{--
    The search of goods. Receives $q (the words, '' without any), $records (the goods found, their publicImage and variants
    loaded) and $filter (HataShop\Filters\GoodsFilter), both null without words, and $catalogueUrl. A theme's own: shop/search.
--}}
@extends('hata::layouts.site')

@push('head')
    @include('hata-shop::site.partials.head')
@endpush

@section('page')
    <div class="shop">
        @include('hata-shop::site.partials.cart-link')

        <h1 class="shop-title">{{ __('hata-shop::shop.search.title') }}</h1>
        @include('hata-shop::site.partials.search')

        @if ($filter !== null && ($filter->isNarrowed() || $records->isNotEmpty()))
            @include('hata-shop::site.partials.goods')
        @elseif ($q !== '')
            <p>{{ __('hata-shop::shop.search.nothing', ['words' => $q]) }}</p>
            @if ($catalogueUrl !== null)
                <p><a class="shop-link" href="{{ $catalogueUrl }}">{{ __('hata-shop::shop.cart.catalogue') }}</a></p>
            @endif
        @endif
    </div>
@endsection
