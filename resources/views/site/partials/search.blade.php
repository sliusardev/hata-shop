{{-- The search box of goods, for a page or a layout; nothing while the search is off. Optional: $q, the words there are. --}}
@if (HataShop\Shop::searchUrl() !== null)
    <form class="shop-search" role="search" method="get" action="{{ HataShop\Shop::searchUrl() }}">
        <input type="search" name="q" value="{{ $q ?? '' }}" maxlength="100" required placeholder="{{ __('hata-shop::shop.search.words') }}" aria-label="{{ __('hata-shop::shop.search.words') }}">
        <button type="submit" class="shop-button">{{ __('hata-shop::shop.search.find') }}</button>
    </form>
@endif
