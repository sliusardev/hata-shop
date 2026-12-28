{{--
    A category: what is below it, and the products of its whole branch.
    Receives Hata's variables of a record's page and $subcategories (with their publicImage); $records holds the
    products, their publicImage and variants loaded; $filter what is asked of them (HataShop\Filters\GoodsFilter). A theme's own: resources/shop-categories/show.
--}}
@extends('hata::layouts.site')

@push('head')
    @include('hata-shop::site.partials.head')
@endpush

@section('strip')
    @include('hata::partials.site.preview-strip')
@endsection

@section('page')
    <div class="shop">
        @include('hata-shop::site.partials.cart-link')
        @include('hata::partials.site.breadcrumbs')

        <div class="shop-head">
            <h1 class="shop-title">{{ $record->title }}</h1>
            @include('hata::partials.site.edit-link')
        </div>

        @if (filled($record->description) && ($records?->currentPage() ?? 1) === 1)
            <p class="shop-lead">{{ $record->description }}</p>
        @endif

        @if ($subcategories->isNotEmpty())
            @include('hata-shop::site.partials.category-cards', ['categories' => $subcategories])
        @endif

        @if ($filter !== null && ($filter->isNarrowed() || $records?->isNotEmpty()))
            @include('hata-shop::site.partials.goods')
        @elseif ($subcategories->isEmpty())
            <p class="shop-muted">{{ __('hata::content.public.list_empty') }}</p>
        @endif
    </div>
@endsection
