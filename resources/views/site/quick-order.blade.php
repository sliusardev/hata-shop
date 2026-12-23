{{-- "Buy now": one variant and the buyer's form in a dialog, which the script opens and fills. A theme's own: shop/quick-order. --}}
<dialog class="shop shop-dialog" data-shop-dialog aria-labelledby="shop-quick-title">
    <div class="shop-head">
        <h2 class="shop-title" id="shop-quick-title">{{ __('hata-shop::shop.quick.title') }}</h2>
        <button type="button" class="shop-link" data-shop-close>{{ __('hata-shop::shop.quick.close') }}</button>
    </div>
    <p class="shop-muted">{{ __('hata-shop::shop.checkout.lead') }}</p>
    <div data-shop-cart></div>
    <p class="shop-price"><span>{{ __('hata-shop::shop.cart.total') }}:</span> <span data-shop-total></span></p>
    <p class="shop-muted">{{ __('hata-shop::shop.cart.delivery_note') }}</p>
    @include('hata-shop::site.partials.order-form', ['source' => 'quick', 'methods' => HataShop\Shop::deliveryMethods()->enabled()])
</dialog>
