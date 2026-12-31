<?php

namespace HataShop\Models;

use Carbon\CarbonInterface;
use Hata\Channels\HasDeliveries;
use Hata\Contracts\HataUser;
use Hata\Hata;
use Hata\Payments\Currency;
use Hata\Payments\HasPayments;
use Hata\Payments\Payable;
use Hata\Payments\PaymentLine;
use Hata\Resources\Concerns\Searchable;
use HataShop\Delivery\DeliveryMethod;
use HataShop\Enums\OrderStatus;
use HataShop\Shop;
use HataShop\Support\Money;
use HataShop\Support\ShopPages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An order as the buyer left it, with a snapshot of its goods. Made by `PlaceOrder` alone.
 *
 * @property int $id
 * @property array{terms: ?string, privacy: ?string, tick: bool}|null $terms
 * @property CarbonInterface|null $terms_accepted_at
 * @property int $number
 * @property string $token the thank-you page's address
 * @property string $idempotency_key
 * @property int|null $user_id who was signed in when they placed it
 * @property OrderStatus $status
 * @property string $source `cart` or `quick`
 * @property bool $is_suspect its hidden field was filled in, as bots do
 * @property string $locale
 * @property string $name
 * @property string $phone
 * @property string|null $email
 * @property string|null $delivery_method
 * @property array<string, string>|null $delivery
 * @property string|null $payment_method
 * @property string|null $payment_moment `PaymentMoment` of an order paid online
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
class Order extends Model implements Payable
{
    use HasDeliveries;
    use HasPayments;
    use Searchable { scopeSearch as scopeSearchText; }

    protected $table = 'shop_orders';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'is_suspect' => 'boolean',
            'status' => OrderStatus::class,
            'delivery' => 'array',
            'total' => 'decimal:2',
            'terms' => 'array',
            'terms_accepted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // an order is written by the checkout, not by its resource
        static::saving(fn (Order $order) => $order->fillSearchIndex([]));
    }

    /**
     * A phone is searched as a person types it (`067 123-45-67` finds `+380671234567`), a number as it is shown
     * (`№ 1024`).
     *
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = (string) preg_replace('/^\s*[№#]\s*/u', '', trim((string) $term));
        $this->scopeSearchText($query, preg_match('/^\+?[\d\s().\-]*\d[\d\s().\-]*$/', $term) === 1 ? preg_replace('/\D/', '', $term) : $term);
    }

    /**
     * @param  array<int|string, mixed>  $texts
     */
    protected function searchIndexOf(array $texts): string
    {
        return static::searchableText([$this->number, $this->name, $this->phone, ...$texts]);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        // a line reads its order's currency
        return $this->hasMany(OrderItem::class, 'order_id')->chaperone('order')->orderBy('id');
    }

    /**
     * Who was signed in when they placed it.
     *
     * @return BelongsTo<HataUser&Authenticatable, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Hata::userModel(), 'user_id');
    }

    /**
     * @return HasMany<OrderEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class, 'order_id')->orderBy('id');
    }

    /**
     * The orders the user sees as their own: those placed while signed in, and those of a guest with the same email, once it
     * is known to be the user's. Never by a phone, which nobody checks; and not what a robot may have sent in the name of
     * the address, until the shop confirms it.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOfBuyer(Builder $query, HataUser $user): void
    {
        $query->where(function (Builder $query) use ($user): void {
            $query->where('user_id', $user->getKey());

            if ($user->hasConfirmedEmail()) {
                $query->orWhere(fn (Builder $guest) => $guest->whereNull('user_id')->where('email', Str::lower((string) $user->email))
                    ->where(fn (Builder $sure) => $sure->where('is_suspect', false)->orWhereNotIn('status', [OrderStatus::New->value, OrderStatus::Cancelled->value])));
            }
        });
    }

    /**
     * How the goods go; null for an order without delivery and for a method the site has no more.
     */
    public function deliveryMethod(): ?DeliveryMethod
    {
        return $this->delivery_method === null ? null : Shop::deliveryMethods()->find($this->delivery_method);
    }

    /**
     * Where they go, in one line without the method's name; null when the buyer named nothing.
     */
    public function deliveryPlace(): ?string
    {
        $place = implode(', ', array_filter($this->delivery ?? [], filled(...)));

        return $place === '' ? null : $place;
    }

    /**
     * What the buyer named for the delivery, by the method's labels; by the fields' names once the site has no such method.
     *
     * @return array<string, string>
     */
    public function deliveryRows(): array
    {
        $method = $this->deliveryMethod();
        $rows = [];

        foreach (array_filter($this->delivery ?? [], filled(...)) as $field => $text) {
            $rows[$method !== null && in_array($field, $method->fields(), true) ? $method->fieldLabel($field) : $field] = $text;
        }

        return $rows;
    }

    public function total(): Money
    {
        return Money::fromDecimal($this->total, $this->currency);
    }

    public function paymentAmount(): int
    {
        return $this->minor($this->total);
    }

    public function paymentCurrency(): string
    {
        return strtoupper($this->currency);
    }

    public function paymentDescription(string $locale): string
    {
        return (string) __('hata-shop::shop.payment.online.description', ['number' => $this->number], $locale);
    }

    public function paymentLines(string $locale): array
    {
        return array_values($this->items->map(fn (OrderItem $item): PaymentLine => new PaymentLine(
            trim("{$item->title} {$item->variant_name}"),
            $item->quantity,
            $this->minor($item->unit_price),
            $this->minor($item->total),
            $item->sku,
        ))->all());
    }

    public function paymentLocale(): string
    {
        return $this->locale;
    }

    public function paymentEmail(): ?string
    {
        return $this->email;
    }

    public function paymentPhone(): ?string
    {
        return $this->phone === '' ? null : $this->phone;
    }

    public function paymentReturnUrl(): ?string
    {
        return app(ShopPages::class)->thanksUrl($this->token, $this->locale);
    }

    /**
     * A stored amount in the minor units of its currency, which are not always hundredths.
     */
    private function minor(string $amount): int
    {
        return (int) Currency::toMinor((float) $amount, $this->currency);
    }

    /**
     * Whether to warn that a robot may have placed it: until somebody confirms the order or cancels it.
     */
    public function looksLikeSpam(): bool
    {
        return $this->is_suspect && $this->status === OrderStatus::New;
    }

    /**
     * Whether who the buyer is was erased (`EraseOrderBuyer`): no order is placed without a phone.
     */
    public function buyerErased(): bool
    {
        return $this->phone === '';
    }
}
