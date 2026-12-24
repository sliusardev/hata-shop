{{--
    A category: what is below it, and the products of its whole branch.
    Receives Hata's variables of a record's page and $subcategories (with their publicImage); $records holds the
    products, their publicImage and variants loaded. Makes no query. A theme's own: resources/shop-categories/show.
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

        @if ($records !== null && $records->isNotEmpty())
            <ul class="shop-grid">
                @foreach ($records as $product)
                    @include('hata-shop::site.partials.product-card')
                @endforeach
            </ul>
            @include('hata::partials.site.pagination', ['records' => $records, 'previousLabel' => __('hata::public.pager.previous'), 'nextLabel' => __('hata::public.pager.next')])
        @elseif ($subcategories->isEmpty())
            <p class="shop-muted">{{ __('hata::content.public.list_empty') }}</p>
        @endif
    </div>
@endsection
