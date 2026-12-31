<?php

use HataShop\Models\Category;

beforeEach(fn () => useLanguages('en', 'uk'));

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

    expect(queriesOf($many->publicUrl()))->toBe(queriesOf($few->publicUrl()))->toBeLessThanOrEqual(10)
        ->and(queriesOf($many->publicUrl().'/many-1'))->toBe(queriesOf($few->publicUrl().'/few-1'))->toBeLessThanOrEqual(9); // the related goods take three
});
