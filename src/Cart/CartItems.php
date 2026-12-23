<?php

namespace HataShop\Cart;

/**
 * The lines a browser sends, read strictly: only ids and quantities, whatever else is there.
 */
final class CartItems
{
    /**
     * @return list<array{id: int, qty: int}>
     *
     * @throws InvalidCart
     */
    public static function read(mixed $items): array
    {
        if (! is_array($items) || count($items) > Quote::MAX_LINES) {
            throw new InvalidCart('The lines are not a list of up to '.Quote::MAX_LINES.'.');
        }

        return array_values(array_map(fn (mixed $item): array => [
            'id' => self::whole(is_array($item) ? $item['id'] ?? null : null),
            'qty' => self::whole(is_array($item) ? $item['qty'] ?? null : null),
        ], $items));
    }

    private static function whole(mixed $value): int
    {
        $number = is_int($value) || is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        return $number === false ? throw new InvalidCart('An id and a quantity are whole numbers above zero.') : $number;
    }
}
