{{--
    What the trackers are told of a product's page (`view_item`). Receives $record, a Product, and $variant, the chosen one
    or null. A theme's own product page includes it. Nothing where nothing can be ordered: the script that reads it is not there.
--}}
@if ($variant !== null && HataShop\Shop::sells())
    <script type="application/json" data-shop-view>{!! json_encode(HataShop\Support\ShopEvents::view($record, $variant), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
@endif
