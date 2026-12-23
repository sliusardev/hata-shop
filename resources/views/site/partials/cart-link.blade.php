{{-- The way to the cart with the number of things in it, which the script fills. Nothing while the cart is off. --}}
@if (HataShop\Shop::cartUrl() !== null)
    <p class="shop-cart-link"><a href="{{ HataShop\Shop::cartUrl() }}">{{ __('hata-shop::shop.cart.title') }} <span data-shop-count hidden></span></a></p>
@endif
