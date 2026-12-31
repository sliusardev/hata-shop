<?php

namespace HataShop\Actions;

use HataShop\Cart\Quote;
use HataShop\Cart\QuoteLine;
use HataShop\Enums\OrderStatus;
use HataShop\Models\Order;
use HataShop\Models\OrderEvent;
use HataShop\Models\OrderItem;
use HataShop\Models\Variant;
use HataShop\Payment\OrderPayments;
use HataShop\Shop;
use HataShop\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes what a `new` or `confirmed` order holds. A variant already in the order keeps the price and names it was sold
 * at; an added one gets today's, so an order in another currency than the shop's now is not changed. A row names a variant by its id, or `line:<id>` a line whose variant is gone.
 */
final class ChangeOrderGoods
{
    public function __construct(private readonly OrderPayments $payments) {}

    public static function allows(Order $order): bool
    {
        return in_array($order->status, [OrderStatus::New, OrderStatus::Confirmed], true) && $order->currency === Shop::currency();
    }

    /**
     * @return list<array{item: string, qty: int}>
     */
    public function rows(Order $order): array
    {
        return array_values($order->items()->get()->map(fn (OrderItem $line): array => ['item' => (string) self::key($line), 'qty' => $line->quantity])->all());
    }

    /**
     * What a row may name, by row key: the order's own lines under the names they were sold with, then every other
     * variant on sale, by product. The same queries for any number of products.
     *
     * @return array<array-key, string> PHP keeps a variant's id as an int
     */
    public function options(Order $order): array
    {
        $options = [];

        foreach ($order->items()->get() as $line) {
            $options[self::key($line)] = self::label($line->title, $line->variant_name);
        }

        $variants = Variant::query()->where('is_active', true)->orderBy('position')->orderBy('id')->get();
        $products = Quote::sold(array_values(array_unique($variants->pluck('product_group')->all())), $order->locale);
        $others = [];

        foreach ($variants as $variant) {
            [$product] = $products[$variant->product_group] ?? [null];

            if ($product !== null && ! isset($options[$variant->id])) {
                $others[$variant->id] = self::label($product->title, $variant->name($order->locale));
            }
        }

        asort($others, SORT_NATURAL | SORT_FLAG_CASE);

        return $options + $others;
    }

    /**
     * What a dialog was opened over: it writes only while the order is still this.
     */
    public function fingerprint(Order $order): string
    {
        $lines = $order->items()->get()->map(fn (OrderItem $line): array => [$line->id, $line->variant_id, $line->quantity, $line->unit_price])->all();

        return hash('xxh128', (string) json_encode([$order->status->value, $lines]));
    }

    /**
     * False when nothing is written because the order is not the one `$expected` was taken from, or is past changing.
     *
     * @param  array<int|string, mixed>  $rows  `item` and `qty`, as typed
     *
     * @throws ValidationException on `lines`
     */
    public function handle(Order $order, array $rows, ?int $userId, string $expected): bool
    {
        $done = DB::transaction(function () use ($order, $rows, $userId, $expected): bool {
            $stored = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! self::allows($stored) || $this->fingerprint($stored) !== $expected) {
                return false;
            }

            $this->write($stored, self::quantities($rows), $userId);

            return true;
        });

        $order->refresh()->unsetRelation('items')->unsetRelation('events');

        if ($done) {
            // an open payment follows the new total
            rescue(fn () => $this->payments->sync($order));
        }

        return $done;
    }

    /**
     * @param  array<string, int>  $quantities  by row key
     */
    private function write(Order $order, array $quantities, ?int $userId): void
    {
        $lines = $order->items()->get()->keyBy(self::key(...));

        if ($lines->map(fn (OrderItem $line): int => $line->quantity)->all() == $quantities) {
            return;
        }

        $added = $this->quote(array_diff_key($quantities, $lines->all()), $order->locale);
        $before = $lines->values()->map(fn (OrderItem $line): array => $line->only(['variant_id', 'title', 'variant_name', 'sku', 'unit_price', 'quantity', 'total']))->all();
        $oldTotal = $order->total;

        foreach ($lines as $key => $line) {
            if (! isset($quantities[$key])) {
                $line->delete();
            } elseif ($line->quantity !== $quantities[$key]) {
                $line->update(['quantity' => $quantities[$key], 'total' => $line->unitPrice()->times($quantities[$key])->toDecimal()]);
            }
        }

        $order->items()->createMany($added->map(fn (QuoteLine $line): array => [
            'variant_id' => $line->variant->id,
            'title' => $line->title(),
            'variant_name' => $line->variantName(),
            'sku' => $line->variant->sku,
            'url' => $line->url(),
            'unit_price' => $line->price()->toDecimal(),
            'quantity' => $line->quantity,
            'total' => $line->total()->toDecimal(),
        ])->all());

        $total = $order->items()->get()->reduce(fn (Money $sum, OrderItem $line): Money => $sum->plus($line->total()), new Money(0));
        $order->update(['total' => $total->toDecimal()]);
        $order->events()->create(['type' => OrderEvent::GOODS, 'user_id' => $userId, 'data' => ['lines' => $before, 'total' => $oldTotal, 'new_total' => $total->toDecimal()]]);
    }

    /**
     * The added rows at today's prices, in the order's language.
     *
     * @param  array<string, int>  $quantities
     * @return Collection<int, QuoteLine>
     */
    private function quote(array $quantities, string $locale): Collection
    {
        $items = [];

        foreach ($quantities as $key => $quantity) {
            // a `line:` key that is not the order's names nothing
            $items[] = ['id' => ctype_digit((string) $key) ? (int) $key : 0, 'qty' => $quantity];
        }

        $quote = Quote::of($items, $locale, anyStock: true);

        return $quote->gone === [] ? $quote->lines : throw self::refused('gone');
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @return array<string, int> quantity by row key, a key named twice summed
     */
    private static function quantities(array $rows): array
    {
        $quantities = [];

        foreach ($rows as $row) {
            $item = is_array($row) && is_scalar($row['item'] ?? null) ? (string) $row['item'] : '';
            $quantity = is_array($row) ? filter_var($row['qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => Quote::MAX_QUANTITY]]) : false;

            if ($item === '') {
                throw self::refused('gone');
            }

            if ($quantity === false) {
                throw self::refused('quantity');
            }

            $quantities[$item] = ($quantities[$item] ?? 0) + $quantity;

            if ($quantities[$item] > Quote::MAX_QUANTITY) {
                throw self::refused('quantity');
            }
        }

        if ($quantities === []) {
            throw self::refused('empty');
        }

        return count($quantities) > Quote::MAX_LINES ? throw self::refused('many') : $quantities;
    }

    private static function label(string $title, ?string $variant): string
    {
        return $variant === null ? $title : "{$title} · {$variant}";
    }

    private static function key(OrderItem $line): int|string
    {
        return $line->variant_id ?? "line:{$line->id}";
    }

    private static function refused(string $reason): ValidationException
    {
        return ValidationException::withMessages(['lines' => __("hata-shop::orders.goods.errors.{$reason}")]);
    }
}
