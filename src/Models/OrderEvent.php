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

    /**
     * The buyer sent the order again with other contacts or delivery; `data` holds what they were.
     */
    public const string CORRECTED = 'corrected';

    /**
     * The status was changed; `data` holds `from` and `to`.
     */
    public const string STATUS = 'status';

    /**
     * The goods were changed in the admin; `data` holds the `lines` and `total` before, and `new_total`.
     */
    public const string GOODS = 'goods';

    /**
     * Who the buyer is was erased from the order.
     */
    public const string ERASED = 'erased';

    public const null UPDATED_AT = null;

    protected $table = 'shop_order_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
