{{--
    What the buyer agrees to by ordering, under the button of an order form; nothing while the shop names no page. Receives
    $source (cart or quick). A theme's own order forms include it: the script sends the tick as `accept`.
--}}
@php($links = array_filter(HataShop\Support\Terms::links(app()->getLocale())))
@if ($links !== [])
    @php($documents = collect($links)->map(fn (string $url, string $name): string => '<a href="'.e($url).'" target="_blank" rel="noopener">'.e(__("hata-shop::shop.terms.{$name}")).'</a>')->implode(e(__('hata-shop::shop.terms.and'))))
    <div class="shop-terms">
        {{-- says the form showed this: an order keeps no agreement to what it did not show --}}
        <input type="hidden" name="terms_shown" value="1">
        @if (HataShop\Support\Terms::needsTick(app()->getLocale()))
            <label class="shop-choice"><input type="checkbox" name="accept" value="1" aria-describedby="shop-{{ $source }}-accept-error"> <span>{!! __('hata-shop::shop.terms.tick', ['documents' => $documents]) !!}</span></label>
            <p class="shop-error" id="shop-{{ $source }}-accept-error" data-shop-error="accept"></p>
        @else
            <p class="shop-muted">{!! __('hata-shop::shop.terms.line', ['documents' => $documents]) !!}</p>
        @endif
    </div>
@endif
