{{--
    A list of goods with its filters beside it: a category's, the search's. Receives $records and $filter
    (HataShop\Filters\GoodsFilter). The filters and the order are one form, sent by its button, so nothing needs a script.
--}}
@php($offers = $filter->offered())
<form @class(['shop-goods', 'shop-goods-wide' => $offers === []]) method="get" action="{{ $filter->action() }}">
    @foreach ($filter->kept as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    @if ($offers !== [])
        <details class="shop-filters" @if ($records->isEmpty()) open @endif>
            <summary>{{ __('hata-shop::shop.filters.title') }}@if ($filter->count() > 0) ({{ $filter->count() }})@endif</summary>
            <div class="shop-filters-body">
                @include('hata-shop::site.partials.filters')
                <button type="submit" class="shop-button">{{ __('hata-shop::shop.filters.apply') }}</button>
            </div>
        </details>
    @endif

    <div class="shop-goods-list">
        @include('hata-shop::site.partials.sort')
        @include('hata-shop::site.partials.chosen')

        @if ($records->isEmpty())
            <p class="shop-muted">{{ __('hata-shop::shop.filters.nothing') }}</p>
        @else
            <ul class="shop-grid">
                @foreach ($records as $product)
                    @include('hata-shop::site.partials.product-card')
                @endforeach
            </ul>
            @include('hata::partials.site.pagination', ['records' => $records, 'previousLabel' => __('hata::public.pager.previous'), 'nextLabel' => __('hata::public.pager.next')])
        @endif
    </div>
</form>
