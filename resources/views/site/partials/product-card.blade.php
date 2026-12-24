{{-- One product of a list. Receives $product with its publicImage and variants loaded. Makes no query. --}}
<li>
    <a href="{{ $product->publicUrl() }}" class="shop-card">
        <span class="shop-card-picture">
            @if ($product->publicImage)
                <img src="{{ $product->publicImage->thumbUrl() ?? $product->publicImage->url() }}" alt="" loading="lazy" decoding="async">
            @endif
        </span>
        <span class="shop-card-title">{{ $product->title }}</span>
        <span @class(['shop-card-price', 'shop-muted' => $product->defaultVariant() === null])>{{ $product->priceLine() }}</span>
    </a>
</li>
