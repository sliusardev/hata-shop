{{-- The menu of the buyer's account. Receives $current (orders or details), $ordersUrl and $detailsUrl. --}}
<nav class="shop-account-nav" aria-label="{{ __('hata-shop::shop.account.title') }}">
    <a href="{{ $ordersUrl }}" @if ($current === 'orders') aria-current="page" @endif>{{ __('hata-shop::shop.account.orders') }}</a>
    <a href="{{ $detailsUrl }}" @if ($current === 'details') aria-current="page" @endif>{{ __('hata-shop::shop.account.details') }}</a>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="shop-link">{{ __('hata-shop::shop.account.sign_out') }}</button>
    </form>
</nav>
