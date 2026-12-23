{{--
    The lines of a cart as the browser gets them with a quote. Receives $quote (HataShop\Cart\Quote), each line with its
    product's publicImage. Makes no query. A theme's own: shop/lines.
--}}
<ul class="shop-lines">
    @foreach ($quote->lines as $line)
        <li class="shop-line" data-shop-line="{{ $line->variant->id }}">
            <span class="shop-line-picture">
                @if ($line->product->publicImage)
                    <img src="{{ $line->product->publicImage->thumbUrl() ?? $line->product->publicImage->url() }}" alt="" loading="lazy" decoding="async">
                @endif
            </span>
            <span class="shop-line-name">
                <a href="{{ $line->url() }}">{{ $line->title() }}</a>
                <span class="shop-muted">@if ($line->variantName() !== null){{ $line->variantName() }}, @endif{{ $line->price()->format() }}</span>
            </span>
            <span class="shop-quantity">
                <button type="button" data-shop-step="-1" aria-label="{{ __('hata-shop::shop.cart.fewer') }}: {{ $line->title() }}">−</button>
                <input type="text" inputmode="numeric" maxlength="3" value="{{ $line->quantity }}" data-shop-quantity aria-label="{{ __('hata-shop::shop.cart.quantity') }}: {{ $line->title() }}">
                <button type="button" data-shop-step="1" aria-label="{{ __('hata-shop::shop.cart.more') }}: {{ $line->title() }}">+</button>
            </span>
            <span class="shop-line-total">{{ $line->total()->format() }}</span>
            <button type="button" class="shop-link" data-shop-remove aria-label="{{ __('hata-shop::shop.cart.remove') }}: {{ $line->title() }}">{{ __('hata-shop::shop.cart.remove') }}</button>
        </li>
    @endforeach
</ul>
