<?php

use HataShop\Models\Category;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Testing\TestResponse;

beforeEach(fn () => useLanguages('en', 'uk'));

/**
 * @return list<string>
 */
function shownTitles(TestResponse $response, string $variable = 'records'): array
{
    $records = $response->viewData($variable);

    return collect($records instanceof LengthAwarePaginator ? $records->items() : $records)->pluck('title')->all();
}

it('lists the top categories at the base', function () {
    category('Cereals', category('Food'));
    category('Drinks');
    category('Hidden', attributes: ['status' => 'draft']);
    category('Їжа', attributes: ['locale' => 'uk']);

    $response = $this->get('/catalog')->assertOk()->assertViewIs('hata-shop::site.catalog')->assertSee('Categories');
    expect(shownTitles($response))->toBe(['Food', 'Drinks']);
});

it('lists the products of a category and of everything below it, a page at a time', function () {
    $food = category('Food');
    $cereals = category('Cereals', $food);
    $flakes = category('Flakes', $cereals);

    foreach (range(1, 25) as $number) {
        product("Product {$number}", [$food, $cereals, $flakes][$number % 3], variants: [['price' => '10']]);
    }

    $first = $this->get($food->publicUrl())->assertOk()->assertViewIs('hata-shop::site.category');
    expect(shownTitles($first))->toHaveCount(24)
        ->and(shownTitles($first, 'subcategories'))->toBe(['Cereals']);

    $second = $this->get($food->publicUrl().'?page=2')->assertOk();
    expect(shownTitles($second))->toBe(['Product 25']);
});

it('leaves out drafts, trash, other languages and what sits in a draft subcategory', function () {
    $food = category('Food');
    $hidden = category('Hidden', $food, ['status' => 'draft']);
    product('Shown', $food);
    product('Draft', $food, ['status' => 'draft']);
    product('Trashed', $food)->delete();
    product('Inside a draft', $hidden);
    product('Below a draft', category('Public below', $hidden));
    product('Їжа', category('Їжа', attributes: ['locale' => 'uk']));

    $response = $this->get($food->publicUrl())->assertOk();
    expect(shownTitles($response))->toBe(['Shown'])->and(shownTitles($response, 'subcategories'))->toBe([]);
});

it('shows the parent category in the trail of a flat address', function () {
    $food = category('Food');
    $cereals = category('Cereals', $food);
    $flakes = product('Oat', $cereals);
    $list = url('/catalog');

    $response = $this->get($flakes->publicUrl())->assertOk();
    $trail = [
        ['label' => 'Categories', 'url' => $list],
        ['label' => 'Food', 'url' => $food->publicUrl()],
        ['label' => 'Cereals', 'url' => $cereals->publicUrl()],
        ['label' => 'Oat', 'url' => null],
    ];
    expect($response->viewData('breadcrumbs'))->toBe($trail);

    $trail[2]['url'] = null;
    expect($this->get($cereals->publicUrl())->assertOk()->viewData('breadcrumbs'))->toBe(array_slice($trail, 0, 3));
});

it('keeps the public parents in the trail of a product whose own category is hidden', function () {
    $food = category('Food');
    $hidden = category('Hidden', $food);
    $inside = product('Inside', $hidden);
    $hidden->update(['status' => 'draft']);

    expect(collect($this->get($inside->publicUrl())->assertOk()->viewData('breadcrumbs'))->pluck('label')->all())->toBe(['Categories', 'Food', 'Inside']);
});

it('is in Russian too', function () {
    useLanguages('ru');

    $this->get('/katalog')->assertOk()->assertSee('<h1 class="shop-title">Категории</h1>', false);
});

it('says that an empty category is empty', function () {
    $this->get(category('Food')->publicUrl())->assertOk()->assertSee(__('hata::content.public.list_empty'));
});

it('answers 404 for a draft category', function () {
    $food = category('Food');
    $url = $food->publicUrl();
    Category::query()->whereKey($food->id)->update(['status' => 'draft']);

    $this->get($url)->assertNotFound();
});
