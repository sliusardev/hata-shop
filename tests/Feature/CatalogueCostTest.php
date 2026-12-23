<?php

use HataShop\Models\Category;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => useLanguages('en', 'uk'));

function queriesOf(string $url): int
{
    test()->get($url)->assertOk();
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->get($url)->assertOk();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

function filledCategory(string $title, int $products, int $variants): Category
{
    $category = category($title, category("{$title} parent"));

    foreach (range(1, $products) as $number) {
        product("{$title} {$number}", $category, variants: array_map(fn (int $units): array => ['units' => $units], range(1, $variants)));
    }

    return $category;
}

it('costs a fixed number of queries', function () {
    $few = filledCategory('Few', 3, 1);
    $many = filledCategory('Many', 20, 6);

    expect(queriesOf($many->publicUrl()))->toBe(queriesOf($few->publicUrl()))->toBeLessThanOrEqual(7)
        ->and(queriesOf($many->publicUrl().'/many-1'))->toBe(queriesOf($few->publicUrl().'/few-1'))->toBeLessThanOrEqual(6);
});
