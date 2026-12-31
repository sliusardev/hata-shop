{{-- How many, "Add to cart" and "Buy now"; the phones without JavaScript. Receives $variant, null when nothing is sold; one out of stock says so. --}}
@if ($variant !== null && ! $variant->in_stock)
    <p class="shop-muted">{{ __('hata-shop::shop.out_of_stock') }}</p>
@elseif ($variant !== null && HataShop\Shop::sells())
    <div class="shop-buy">
        <span class="shop-quantity">
            <button type="button" data-shop-step="-1" aria-label="{{ __('hata-shop::shop.cart.fewer') }}">−</button>
            <input id="shop-quantity" type="text" inputmode="numeric" maxlength="3" value="1" autocomplete="off" data-shop-quantity aria-label="{{ __('hata-shop::shop.cart.quantity') }}">
            <button type="button" data-shop-step="1" aria-label="{{ __('hata-shop::shop.cart.more') }}">+</button>
        </span>
        @if (HataShop\Shop::cartUrl() !== null)
            <button type="button" class="shop-button" data-shop-add="{{ $variant->id }}" data-shop-qty="#shop-quantity" data-shop-added-text="{{ __('hata-shop::shop.add.added') }}">{{ __('hata-shop::shop.add.button') }}</button>
        @endif
        @if (hata_feature('quick-order'))
            <button type="button" class="shop-button shop-button-plain" data-shop-buy="{{ $variant->id }}" data-shop-qty="#shop-quantity">{{ __('hata-shop::shop.quick.title') }}</button>
        @endif
    </div>
    <noscript>
        <style>.shop-buy { display: none; }</style>
        @include('hata-shop::site.partials.phones', ['label' => __('hata-shop::shop.checkout.no_script')])
    </noscript>
@elseif ($variant !== null)
    @include('hata-shop::site.partials.phones', ['label' => __('hata-shop::shop.by_phone')])
@endif
