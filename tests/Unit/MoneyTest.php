<?php

use HataShop\Support\Money;
use Tests\TestCase;

pest()->extend(TestCase::class);

it('counts money without floats', function () {
    expect(Money::fromDecimal('0.10')->times(3)->minor)->toBe(30)
        ->and(Money::fromDecimal('19.99')->minor)->toBe(1999)
        ->and(Money::fromDecimal('19.9')->minor)->toBe(1990)
        ->and(Money::fromDecimal(5)->minor)->toBe(500)
        ->and(Money::fromDecimal('-0.05')->minor)->toBe(-5)
        ->and(Money::fromDecimal('9999999999.99')->minor)->toBe(999999999999)
        ->and(Money::fromDecimal('0.10')->plus(Money::fromDecimal('0.20'))->minor)->toBe(30)
        ->and(Money::fromDecimal('340.90')->per(10)->minor)->toBe(3409)
        ->and(Money::fromDecimal('100')->per(3)->minor)->toBe(3333);
});

it('gives the decimal the database and search engines read', function (string $given, string $decimal) {
    expect(Money::fromDecimal($given)->toDecimal())->toBe($decimal);
})->with([['120.5', '120.50'], ['0.05', '0.05'], ['-0.05', '-0.05'], ['1250', '1250.00']]);

it('refuses what is not an amount', function (string $given) {
    Money::fromDecimal($given);
})->with(['120,50', '1.005', '', 'abc', '1e3', "12\n"])->throws(InvalidArgumentException::class);

it('is printed in the language, without a fraction when it is zero', function () {
    $printed = fn (string $amount, ?string $locale = null): string => str_replace(["\u{a0}", "\u{202f}"], ' ', Money::fromDecimal($amount)->format($locale));

    expect($printed('1250.50', 'uk'))->toBe('1 250,50 ₴')
        ->and($printed('1250', 'uk'))->toBe('1 250 ₴')
        ->and($printed('1250.50', 'en'))->toBe('UAH 1,250.50');

    app()->setLocale('uk');
    config(['hata-shop.currency' => 'EUR']);
    expect($printed('3'))->toMatch('/^3 (€|EUR)$/');
});
