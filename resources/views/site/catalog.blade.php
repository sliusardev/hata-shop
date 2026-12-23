{{--
    The catalogue's first page: the top categories.
    Receives $resource and $records (a paginator of categories with their publicImage). Makes no query.
    A theme's own: resources/shop-categories/list.
--}}
@extends('hata::layouts.site')

@push('head')
    <link rel="stylesheet" href="{{ HataShop\Shop::stylesheet() }}">
@endpush

@section('page')
    <div class="shop">
        <h1 class="shop-title">{{ $resource->pluralModelLabel() }}</h1>

        @if ($records->isEmpty())
            <p class="shop-muted">{{ __('hata::content.public.list_empty') }}</p>
        @else
            @include('hata-shop::site.partials.category-cards', ['categories' => $records])
            @include('hata::partials.site.pagination', ['records' => $records, 'previousLabel' => __('hata::public.pager.previous'), 'nextLabel' => __('hata::public.pager.next')])
        @endif
    </div>
@endsection
