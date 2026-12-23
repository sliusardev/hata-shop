<?php

namespace HataShop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of an order's history.
 *
 * @property int $id
 * @property int $order_id
 * @property string $type
 * @property array<string, mixed>|null $data
 * @property int|null $user_id null when nobody signed in did it
 * @property Carbon|null $created_at
 */
class OrderEvent extends Model
{
    public const string PLACED = 'placed';

    public const null UPDATED_AT = null;

    protected $table = 'shop_order_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
