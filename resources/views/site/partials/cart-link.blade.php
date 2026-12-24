{{-- The way to the cart with the number of things in it, which the script fills, and the cart at a glance. Nothing while the cart is off. --}}
@if (HataShop\Shop::cartUrl() !== null)
    <div class="shop-cart-link" data-shop-peek>
        <a href="{{ HataShop\Shop::cartUrl() }}">{{ __('hata-shop::shop.cart.title') }} <span data-shop-count hidden></span></a>
        @include('hata-shop::site.partials.peek')
    </div>
@endif
