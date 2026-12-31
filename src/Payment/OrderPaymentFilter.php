<?php

namespace HataShop\Payment;

use Hata\Payments\Currency;
use HataShop\Enums\OrderStatus;
use HataShop\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The list's payment filter, in SQL: what `OrderPayments::state()` says of one order, asked of all of them. An order paid
 * outside the site is in none of them.
 */
final class OrderPaymentFilter
{
    private const string OF_ORDER = "payments.subject_type = 'shop_order' and payments.subject_id = shop_orders.id and payments.currency = shop_orders.currency";

    /**
     * @param  Builder<*>  $query  of the orders
     * @param  string  $value  `awaiting`, `held`, `paid` or `check`
     */
    public static function apply(Builder $query, string $value): void
    {
        // an order's total in the minor units of the shop's currency
        // rounded: SQLite multiplies decimals as floating point
        $total = 'round(shop_orders.total * ?)';
        $minor = [10 ** Currency::decimals(Shop::currency())];
        $kept = '(select coalesce(sum(captured_amount - refunded_amount), 0) from payments where '.self::OF_ORDER.self::real().')';
        $held = '(select coalesce(sum(payment_attempts.amount), 0) from payment_attempts inner join payments on payments.id = payment_attempts.payment_id where '.self::OF_ORDER.self::real()." and payment_attempts.state = 'held')";
        $flagged = fn (QueryBuilder $payments) => self::payments($payments)->whereNotNull('flag');

        match ($value) {
            'awaiting' => $query->where('shop_orders.payment_method', 'like', 'online-%')
                ->where('shop_orders.status', '!=', OrderStatus::Cancelled->value)
                ->whereNotExists($flagged)
                ->whereNotExists(fn (QueryBuilder $payments) => self::payments($payments)->where('refunded_amount', '>', 0))
                ->whereRaw("{$kept} + {$held} < {$total}", $minor),
            'held' => $query->whereNotExists($flagged)
                ->whereNotExists(fn (QueryBuilder $payments) => self::payments($payments)->where('refunded_amount', '>', 0))
                ->whereRaw("{$kept} < {$total}", $minor)
                ->whereRaw("{$held} > 0")
                ->whereRaw("{$kept} + {$held} >= {$total}", $minor),
            'paid' => $query->whereNotExists($flagged)->whereRaw("{$kept} >= {$total}", $minor)->whereRaw("{$kept} > 0"),
            'check' => $query->whereExists($flagged),
            default => null,
        };
    }

    private static function payments(QueryBuilder $query): QueryBuilder
    {
        return $query->from('payments')->whereRaw(self::OF_ORDER.self::real());
    }

    /**
     * In production a test is no money.
     *
     * @return literal-string
     */
    private static function real(): string
    {
        return app()->isProduction() ? ' and not payments.test' : '';
    }
}
