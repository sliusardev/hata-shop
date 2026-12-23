{{-- The shop's phones after a line of text, nothing when it has none. Receives $label. --}}
@if (HataShop\Shop::phones() !== [])
    <p class="shop-phones">
        {{ $label }}
        @foreach (HataShop\Shop::phones() as $phone)
            <a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $phone }}</a>@if (! $loop->last), @endif
        @endforeach
    </p>
@endif
