<?php

namespace HataShop\Support;

use HataShop\Models\Order;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The numbers of orders, in a row of their own that stays locked to the end of the order's transaction: two orders at
 * once get two numbers, and one that is refused leaves no gap.
 */
final class OrderNumbers
{
    private const string KEY = 'orders';

    /**
     * Waits for whoever holds the numbers, then holds them until the transaction ends. A write, not `lockForUpdate()`,
     * which SQLite does not have.
     */
    public function lock(): void
    {
        $this->row()->increment('next_number', 0);
    }

    /**
     * The next number, taken. Call it under `lock()`.
     */
    public function take(): int
    {
        $number = $this->row()->value('next_number');

        if ($number === null) {
            // the row is gone (a table emptied by hand): go on after the last order
            $number = $this->highest() + 1;
            DB::table('shop_sequences')->insert(['key' => self::KEY, 'next_number' => $number]);
        }

        $this->row()->update(['next_number' => (int) $number + 1]);

        return (int) $number;
    }

    /**
     * Sets the number the next order gets.
     *
     * @throws InvalidArgumentException when an order already has it or a higher one
     */
    public function continueFrom(int $next): void
    {
        DB::transaction(function () use ($next): void {
            $this->lock();
            $highest = $this->highest();

            if ($next <= $highest) {
                throw new InvalidArgumentException("The next number must be above {$highest}, the highest an order has.");
            }

            DB::table('shop_sequences')->updateOrInsert(['key' => self::KEY], ['next_number' => $next]);
        });
    }

    private function highest(): int
    {
        return (int) Order::query()->max('number');
    }

    private function row(): Builder
    {
        return DB::table('shop_sequences')->where('key', self::KEY);
    }
}
