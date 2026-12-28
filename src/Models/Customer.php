<?php

namespace HataShop\Models;

use Hata\Contracts\HataUser;
use HataShop\Delivery\DeliveryMethod;
use HataShop\Shop;
use Illuminate\Database\Eloquent\Model;

/**
 * A user as a buyer: the phone and the usual delivery that fill in the next order. The name and the email are the user's.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $phone
 * @property string|null $delivery_method
 * @property array<string, string>|null $delivery
 */
class Customer extends Model
{
    protected $table = 'shop_customers';

    protected $guarded = ['id'];

    protected $attributes = ['phone' => null, 'delivery_method' => null, 'delivery' => null];

    protected function casts(): array
    {
        return ['delivery' => 'array'];
    }

    /**
     * The user's record, a new one not saved yet when there is none.
     */
    public static function of(HataUser $user): self
    {
        return self::query()->firstOrNew(['user_id' => $user->getKey()]);
    }

    /**
     * How the goods usually go; null when the shop has stopped offering it.
     */
    public function deliveryMethod(): ?DeliveryMethod
    {
        return array_find(Shop::deliveryMethods()->enabled(), fn (DeliveryMethod $method): bool => $method->key === $this->delivery_method);
    }
}
