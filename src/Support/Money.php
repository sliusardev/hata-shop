<?php

namespace HataShop\Support;

use HataShop\Shop;
use InvalidArgumentException;
use NumberFormatter;

/**
 * An amount in the shop's one currency, counted in whole minor units (kopiykas), so a sum is never off by a fraction.
 * It comes from and goes to the database as a decimal text; a float is met only where an amount is printed.
 */
final readonly class Money
{
    public function __construct(public int $minor) {}

    /**
     * @param  string|int  $amount  `120`, `120.5` or `120.50`
     *
     * @throws InvalidArgumentException when it is anything else (`120,50`, three decimals)
     */
    public static function fromDecimal(string|int $amount): self
    {
        if (preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/D', (string) $amount, $parts) !== 1) {
            throw new InvalidArgumentException("[{$amount}] is not an amount of money: a number with at most two decimals after a point is.");
        }

        $minor = (int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0');

        return new self($parts[1] === '-' ? -$minor : $minor);
    }

    public function times(int $quantity): self
    {
        return new self($this->minor * $quantity);
    }

    /**
     * One part of several, rounded to the nearest minor unit: to print, never to add up.
     */
    public function per(int $parts): self
    {
        return new self((int) round($this->minor / $parts));
    }

    public function plus(self $other): self
    {
        return new self($this->minor + $other->minor);
    }

    /**
     * `'120.50'`: what the database and structured data take.
     */
    public function toDecimal(): string
    {
        return sprintf('%s%d.%02d', $this->minor < 0 ? '-' : '', intdiv(abs($this->minor), 100), abs($this->minor) % 100);
    }

    /**
     * As a visitor reads it in the language (the current one by default), without a fraction when it is zero:
     * `1 250 ₴`.
     */
    public function format(?string $locale = null): string
    {
        $formatter = new NumberFormatter($locale ?? app()->getLocale(), NumberFormatter::CURRENCY);
        $formatter->setTextAttribute(NumberFormatter::CURRENCY_CODE, Shop::currency());
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $this->minor % 100 === 0 ? 0 : 2);

        return (string) $formatter->format($this->minor / 100);
    }
}
