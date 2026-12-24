<?php

use HataShop\Models\Category;
use HataShop\Shop;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => useLanguages('en', 'uk'));

it('counts what a category\'s page lists', function () {
    $food = category('Food');
    $cereals = category('Cereals', $food);
    $hidden = category('Hidden', $food, ['status' => 'draft']);
    $drinks = category('Drinks');
    category('Їжа', attributes: ['locale' => 'uk']);
    product('Bread', $food);
    product('Oats', $cereals);
    product('Rice', $cereals);
    product('Draft', $cereals, ['status' => 'draft']);
    product('Unseen', $hidden);
    DB::enableQueryLog();

    $catalogue = Shop::catalogue();

    expect($catalogue->top()->pluck('title')->all())->toBe(['Food', 'Drinks'])
        ->and($catalogue->below($food)->pluck('title')->all())->toBe(['Cereals'])
        ->and($catalogue->below($cereals)->all())->toBe([])
        ->and([$catalogue->count($food), $catalogue->count($cereals), $catalogue->count($drinks)])->toBe([3, 2, 0])
        ->and(count(DB::getQueryLog()))->toBeLessThanOrEqual(3);

    $this->get($food->publicUrl())->assertViewHas('records', fn ($records): bool => $records->total() === 3);
});

it('ends on a loop of parents', function () {
    $food = category('Food');
    $cereals = category('Cereals', $food);
    product('Oats', $cereals);
    Category::query()->whereKey($food->id)->update(['parent_id' => $cereals->id]);

    expect(Shop::catalogue()->count($food))->toBe(1);
});
