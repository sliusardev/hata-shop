<?php

namespace HataShop\Support;

use HataShop\Models\Order;
use HataShop\Models\OrderItem;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use HataShop\Shop;

/**
 * What `window.hataTrack()` is given of the goods (Hata's analytics): never anything of the buyer. A line's `item_id` is
 * the variant's SKU, else its id.
 */
final class ShopEvents
{
    /**
     * @return array{currency: string, value: float, items: list<array<string, mixed>>}
     */
    public static function view(Product $product, Variant $variant): array
    {
        $price = (float) $variant->price()->toDecimal();

        return [
            'currency' => Shop::currency(),
            'value' => $price,
            'items' => [self::item($variant->sku, $variant->id, $product->title, $variant->name(), $price, 1)],
        ];
    }

    /**
     * @return array{transaction_id: string, currency: string, value: float, items: list<array<string, mixed>>}
     */
    public static function purchase(Order $order): array
    {
        return [
            'transaction_id' => (string) $order->number,
            'currency' => $order->currency,
            'value' => (float) $order->total,
            'items' => array_values($order->items->map(fn (OrderItem $line): array => self::item($line->sku, $line->variant_id, $line->title, $line->variant_name, (float) $line->unit_price, $line->quantity))->all()),
        ];
    }

    /**
     * @return array{item_id: string, item_name: string, item_variant: ?string, price: float, quantity: int}
     */
    private static function item(?string $sku, ?int $variant, string $name, ?string $variantName, float $price, int $quantity): array
    {
        return ['item_id' => filled($sku) ? $sku : (string) $variant, 'item_name' => $name, 'item_variant' => $variantName, 'price' => $price, 'quantity' => $quantity];
    }
}
