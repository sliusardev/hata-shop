{{-- The order's select, inside the form of the filters. Receives $filter (HataShop\Filters\GoodsFilter). --}}
@if (count($filter->sorts()) > 1)
    <p class="shop-sort">
        <label for="shop-sort">{{ __('hata-shop::shop.sorts.title') }}</label>
        <select id="shop-sort" name="sort">
            @foreach ($filter->sorts() as $key => $name)
                <option value="{{ $key }}" @selected($key === $filter->sort)>{{ $name }}</option>
            @endforeach
        </select>
        <button type="submit" class="shop-button shop-button-plain">{{ __('hata-shop::shop.filters.apply') }}</button>
    </p>
@endif
