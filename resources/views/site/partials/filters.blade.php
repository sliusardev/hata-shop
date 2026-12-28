{{-- The filters' inputs, for a form of a theme's own. Receives $filter (HataShop\Filters\GoodsFilter). --}}
@foreach ($filter->offered() as $offer)
    <details class="shop-filter" @if ($offer->open || $offer->active) open @endif>
        <summary>{{ $offer->label }}</summary>

        @if ($offer->look === 'range')
            <div class="shop-filter-range">
                <label><span>{{ __('hata-shop::shop.filters.min') }}</span><input type="text" inputmode="decimal" maxlength="13" autocomplete="off" name="{{ $offer->fromName }}" value="{{ $offer->from }}" placeholder="{{ $offer->lowest }}"></label>
                <label><span>{{ __('hata-shop::shop.filters.max') }}</span><input type="text" inputmode="decimal" maxlength="13" autocomplete="off" name="{{ $offer->toName }}" value="{{ $offer->to }}" placeholder="{{ $offer->highest }}"></label>
                @if ($offer->unit !== null)
                    <span>{{ $offer->unit }}</span>
                @endif
            </div>
        @elseif ($offer->look === 'dropdown')
            <select name="{{ $offer->options[0]->name ?? $offer->key }}" aria-label="{{ $offer->label }}">
                <option value="">{{ __('hata-shop::shop.filters.any') }}</option>
                @foreach ($offer->options as $option)
                    <option value="{{ $option->value }}" @selected($option->selected) @disabled($option->isDisabled())>{{ $option->label }}@if ($option->count !== null) ({{ $option->count }})@endif</option>
                @endforeach
            </select>
        @else
            <ul class="shop-filter-{{ $offer->look }}">
                @foreach ($offer->options as $option)
                    <li>
                        <label @if ($offer->look === 'swatches') title="{{ $option->label }}" @endif>
                            <input type="checkbox" name="{{ $option->name }}" value="{{ $option->value }}" @checked($option->selected) @disabled($option->isDisabled())>
                            @if ($offer->look === 'swatches' && $option->color !== null)
                                <span class="shop-swatch" style="background: {{ $option->color }}"></span>
                            @endif
                            <span @class(['shop-hidden' => $offer->look === 'swatches' && $option->color !== null])>{{ $option->label }}</span>
                            @if ($option->count !== null)
                                <small>{{ $option->count }}</small>
                            @endif
                        </label>
                    </li>
                @endforeach
            </ul>
        @endif
    </details>
@endforeach
