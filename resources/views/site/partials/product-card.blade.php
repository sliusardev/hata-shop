{{--
    One product of a list. Receives $product with its publicImage and variants loaded, and in a list with filters $filter:
    when they ask something of a variant, the card shows and opens the one that was found. Makes no query.
--}}
@php($found = isset($filter) ? $filter->matched($product) : null)
<li>
    <a href="{{ $product->publicUrl() }}@if ($found !== null)?variant={{ $found->id }}@endif" class="shop-card">
        <span class="shop-card-picture">
            @if ($product->publicImage)
                <img src="{{ $product->publicImage->thumbUrl() ?? $product->publicImage->url() }}" alt="" loading="lazy" decoding="async">
            @endif
        </span>
        <span class="shop-card-title">{{ $product->title }}</span>
        @if ($found !== null)
            @if (filled($found->name()))
                <span class="shop-muted">{{ $found->name() }}</span>
            @endif
            <span class="shop-card-price">{{ $found->price()->format() }} @if ($found->oldPrice() !== null)<del class="shop-muted"><span class="shop-hidden">{{ __('hata-shop::shop.old_price') }}</span> {{ $found->oldPrice()->format() }}</del>@endif</span>
            @unless ($found->in_stock)
                <span class="shop-muted">{{ __('hata-shop::shop.out_of_stock') }}</span>
            @endunless
        @else
            <span @class(['shop-card-price', 'shop-muted' => ! $product->defaultVariant()?->in_stock])>{{ $product->priceLine() }}</span>
        @endif
    </a>
</li>
