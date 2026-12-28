<?php

namespace HataShop\Models;

use Hata\Models\Media;
use HataShop\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line of an order: what was sold, as it was named and priced then.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $variant_id null once the variant is deleted
 * @property string $title
 * @property string|null $variant_name
 * @property string|null $sku
 * @property string|null $url
 * @property string $unit_price
 * @property int $quantity
 * @property string $total
 */
class OrderItem extends Model
{
    public $timestamps = false;

    protected $table = 'shop_order_items';

    protected $guarded = ['id'];

    /**
     * A line written out as an array does not carry the buyer with it.
     */
    protected $hidden = ['order'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'quantity' => 'integer',
            'total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * @return BelongsTo<Variant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class, 'variant_id');
    }

    /**
     * The product as it is now, in the order's language when it has one there; null once its variant is deleted.
     */
    public function product(): ?Product
    {
        $products = $this->variant?->products;

        return $products?->firstWhere('locale', $this->order?->locale) ?? $products?->first();
    }

    /**
     * The product's picture now: an order keeps none of its own.
     */
    public function picture(): ?Media
    {
        return $this->product()?->image;
    }

    public function unitPrice(): Money
    {
        return Money::fromDecimal($this->unit_price, $this->order?->currency);
    }

    public function total(): Money
    {
        return Money::fromDecimal($this->total, $this->order?->currency);
    }
}
