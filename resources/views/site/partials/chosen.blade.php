{{-- What is chosen, each with a link that takes it off. Receives $filter (HataShop\Filters\GoodsFilter). --}}
@if ($filter->count() > 0)
    <ul class="shop-chosen" aria-label="{{ __('hata-shop::shop.filters.chosen') }}">
        @foreach ($filter->chosen() as $chosen)
            <li><a href="{{ $chosen['url'] }}" rel="nofollow" aria-label="{{ __('hata-shop::shop.filters.remove', ['value' => $chosen['label']]) }}">{{ $chosen['label'] }} <span aria-hidden="true">×</span></a></li>
        @endforeach
        <li><a class="shop-link" href="{{ $filter->clearUrl() }}" rel="nofollow">{{ __('hata-shop::shop.filters.clear') }}</a></li>
    </ul>
@endif
