{{--
    The catalogue's first page: the top categories.
    Receives $resource and $records (a paginator of categories with their publicImage). The best sellers are asked for on the first page.
    A theme's own: resources/shop-categories/list.
--}}
@extends('hata::layouts.site')

@push('head')
    @include('hata-shop::site.partials.head')
@endpush

@section('page')
    <div class="shop">
        @include('hata-shop::site.partials.cart-link')
        <h1 class="shop-title">{{ $resource->pluralModelLabel() }}</h1>

        @if ($records->isEmpty())
            <p class="shop-muted">{{ __('hata::content.public.list_empty') }}</p>
        @else
            @include('hata-shop::site.partials.category-cards', ['categories' => $records])
            @include('hata::partials.site.pagination', ['records' => $records, 'previousLabel' => __('hata::public.pager.previous'), 'nextLabel' => __('hata::public.pager.next')])
        @endif

        @php($popular = $records->currentPage() === 1 ? HataShop\Shop::popular() : collect())
        @if ($popular->isNotEmpty())
            <section class="shop-more">
                <h2>{{ __('hata-shop::shop.popular') }}</h2>
                <ul class="shop-grid">
                    @foreach ($popular as $product)
                        @include('hata-shop::site.partials.product-card')
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
