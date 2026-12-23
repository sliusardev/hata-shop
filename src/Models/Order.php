<?php

namespace HataShop\Models;

use HataShop\Enums\OrderStatus;
use HataShop\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An order as the buyer left it, with a snapshot of its goods. Made by `PlaceOrder` alone.
 *
 * @property int $id
 * @property int $number
 * @property string $token the thank-you page's address
 * @property string $idempotency_key
 * @property OrderStatus $status
 * @property string $source `cart` or `quick`
 * @property string $locale
 * @property string $name
 * @property string $phone
 * @property string|null $email
 * @property string|null $delivery_method
 * @property array<string, string>|null $delivery
 * @property string|null $payment_method
 * @property string|null $comment
 * @property string $currency
 * @property string $total
 * @property string|null $manager_note
 * @property string|null $page_url
 * @property string|null $ip masked
 * @property Carbon|null $created_at
 * @property-read Collection<int, OrderItem> $items
 * @property-read Collection<int, OrderEvent> $events
 */
class Order extends Model
{
    protected $table = 'shop_orders';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => OrderStatus::class,
            'delivery' => 'array',
            'total' => 'decimal:2',
        ];
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id')->orderBy('id');
    }

    /**
     * @return HasMany<OrderEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class, 'order_id')->orderBy('id');
    }

    public function total(): Money
    {
        return Money::fromDecimal($this->total);
    }
}
