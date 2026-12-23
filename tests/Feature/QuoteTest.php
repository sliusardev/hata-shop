<?php

use HataShop\Cart\InvalidCart;
use HataShop\Cart\Quote;
use HataShop\Cart\QuoteLine;
use Illuminate\Support\Facades\DB;

/**
 * @param  array<int, int>  $quantities
 * @return list<array{id: int, qty: int}>
 */
function lines(array $quantities): array
{
    return array_map(fn (int $id, int $qty): array => ['id' => $id, 'qty' => $qty], array_keys($quantities), $quantities);
}

it('counts at current prices and names what is no longer sold', function () {
    useLanguages('en', 'uk');
    $food = category('Food');
    [$small, $large, $off] = product('Oats', $food, [], [['price' => '120.50', 'units' => 10], ['price' => '99.99', 'units' => 25], ['is_active' => false]])->variants->all();
    $draft = product('Draft', $food, ['status' => 'draft'], [[]])->variants[0];

    $quote = Quote::of(lines([$small->id => 2, $off->id => 1, $large->id => 1, 999999 => 1, $draft->id => 3]), 'en');

    expect($quote->total()->toDecimal())->toBe('340.99')
        ->and($quote->count())->toBe(3)
        ->and($quote->gone)->toBe([$off->id, 999999, $draft->id])
        ->and($quote->lines->map(fn (QuoteLine $line): array => [$line->title(), $line->variantName(), $line->total()->toDecimal()])->all())
        ->toBe([['Oats', 'Box of 10 packs', '241.00'], ['Oats', 'Box of 25 packs', '99.99']])
        ->and($quote->lines[0]->url())->toEndWith("/catalog/food/oats?variant={$small->id}");
});

it('adds up a variant named twice and holds the bounds', function () {
    useLanguages('en');
    $variant = product('Oats', category('Food'), [], [[]])->variants[0];
    $twice = fn (int $a, int $b): Quote => Quote::of([['id' => $variant->id, 'qty' => $a], ['id' => $variant->id, 'qty' => $b]], 'en');

    expect($twice(2, 3)->lines)->toHaveCount(1)
        ->and($twice(2, 3)->count())->toBe(5)
        ->and(fn () => $twice(999, 1))->toThrow(InvalidCart::class)
        ->and(fn () => $twice(0, 1))->toThrow(InvalidCart::class)
        ->and(fn () => Quote::of(lines(array_fill(1, 51, 1)), 'en'))->toThrow(InvalidCart::class)
        ->and(Quote::of([], 'en')->total()->minor)->toBe(0);
});

it('names a line in a language the product has', function () {
    useLanguages('en', 'uk');
    $food = category('Food');
    $oats = product('Oats', $food, [], [['units' => 5]]);
    $rice = product('Rice', $food, [], [[]]);
    product('Рис', category('Їжа', null, ['locale' => 'uk']), ['translation_group' => $rice->translation_group]);

    $quote = Quote::of(lines([$oats->variants[0]->id => 1, $rice->variants[0]->id => 1]), 'uk');

    expect($quote->gone)->toBe([])
        ->and($quote->lines->map(fn (QuoteLine $line): string => $line->title())->all())->toBe(['Oats', 'Рис'])
        ->and($quote->lines[0]->variantName())->toBe('Ящик, 5 упаковок');
});

it('costs the same for 1 and 50 lines', function () {
    useLanguages('en', 'uk');
    $food = category('Food');
    $ids = [];

    foreach (range(1, 50) as $number) {
        $ids[] = product("Product {$number}", $food, ['image_id' => $number], [[]])->variants[0]->id;
    }

    $cost = function (array $ids): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $quote = Quote::of(lines(array_fill_keys($ids, 1)), 'en');
        $quote->lines->each(fn (QuoteLine $line): array => [$line->url(), $line->product->getRelation('publicImage')]);
        DB::disableQueryLog();
        expect($quote->lines)->toHaveCount(count($ids));

        return count(DB::getQueryLog());
    };

    expect($cost(array_slice($ids, 0, 1)))->toBe(3)->and($cost($ids))->toBe(3);
});
