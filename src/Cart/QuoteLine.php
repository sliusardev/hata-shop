<?php

namespace HataShop\Cart;

use HataShop\Models\Product;
use HataShop\Models\Variant;
use HataShop\Support\Money;

/**
 * One variant of a quote, as it is named and priced now.
 */
final readonly class QuoteLine
{
    public function __construct(
        public Variant $variant,
        public Product $product,
        public int $quantity,
        private string $url,
        private string $locale,
    ) {}

    public function title(): string
    {
        return $this->product->title;
    }

    public function variantName(): ?string
    {
        return $this->variant->name($this->locale);
    }

    /**
     * The product's page with this variant chosen.
     */
    public function url(): string
    {
        return "{$this->url}?variant={$this->variant->id}";
    }

    public function price(): Money
    {
        return $this->variant->price();
    }

    public function total(): Money
    {
        return $this->price()->times($this->quantity);
    }
}
