{{--
    The cart at a glance, beside the link to it, both inside a data-shop-peek. The script opens it under the mouse and for
    a few seconds after something is added, and asks for the lines only then.
--}}
<div class="shop-peek" data-shop-panel role="group" aria-label="{{ __('hata-shop::shop.cart.goods') }}" hidden>
    <p class="shop-status" data-shop-status role="status"></p>
    <p data-shop-empty hidden>{{ __('hata-shop::shop.cart.empty') }}</p>
    <div class="shop-peek-goods" data-shop-filled hidden>
        <div data-shop-cart></div>
        <p class="shop-price"><span>{{ __('hata-shop::shop.cart.total') }}:</span> <span data-shop-total></span></p>
        <a class="shop-button" href="{{ HataShop\Shop::cartUrl() }}">{{ __('hata-shop::shop.cart.open') }}</a>
    </div>
</div>
