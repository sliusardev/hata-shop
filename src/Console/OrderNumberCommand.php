<?php

namespace HataShop\Console;

use HataShop\Support\OrderNumbers;
use Illuminate\Console\Command;
use InvalidArgumentException;

class OrderNumberCommand extends Command
{
    protected $signature = 'hata:shop-order-number {next : The number the next order gets}';

    protected $description = 'Set where the numbering of orders continues';

    public function handle(OrderNumbers $numbers): int
    {
        $next = filter_var($this->argument('next'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($next === false) {
            $this->components->error('The next number must be a whole number above zero.');

            return self::FAILURE;
        }

        try {
            $numbers->continueFrom($next);
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("The next order gets the number {$next}.");

        return self::SUCCESS;
    }
}
