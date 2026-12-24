<?php

use Hata\Actions\Resources\ReorderRecords;
use Hata\Models\Media;
use Hata\Resources\NewTranslation;
use HataShop\Models\Category;
use HataShop\Support\CategoryTree;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => useLanguages('en', 'uk'));

/**
 * @return list<string>
 */
function subtreeTitles(Category $category): array
{
    return Category::query()->whereIn('id', app(CategoryTree::class)->subtreeIds($category))->orderBy('title')->pluck('title')->all();
}

/**
 * @return list<string>
 */
function parentTitles(Category $category): array
{
    return app(CategoryTree::class)->parents($category)->pluck('title')->all();
}

it('puts a new category last, and a translation in its group\'s place', function () {
    shopUser();
    $food = saveShopRecord('shop-categories', ['title' => 'Food']);
    $drinks = saveShopRecord('shop-categories', ['title' => 'Drinks']);
    $uk = saveShopRecord('shop-categories', ['title' => 'Їжа'], translation: new NewTranslation('uk', $food));

    expect([$food->position, $drinks->position, $uk->position])->toBe([1, 2, 1]);

    $drinks->delete();
    expect(category('Snacks')->position)->toBe(3)
        ->and(category('Given', attributes: ['position' => 40])->position)->toBe(40);
});

it('is put in order by hand', function () {
    $user = shopUser();
    category('Food');
    $drinks = category('Drinks');

    Livewire::test('hata::admin.resources.index', ['resource' => 'shop-categories'])->assertSeeHtml('data-test="toolbar-action-reorder"');
    app(ReorderRecords::class)->handle($user, shopResource('shop-categories'), 'en', $drinks->id, 0);

    expect(Category::query()->orderBy('position')->pluck('title')->all())->toBe(['Drinks', 'Food']);
});

it('answers a subcategory at a flat address', function () {
    $cereals = category('Cereals', category('Food'));

    expect(parse_url($cereals->publicUrl(), PHP_URL_PATH))->toEndWith('/catalog/cereals')
        ->and($cereals->publicUrl())->not->toContain('food');
    $this->get($cereals->publicUrl())->assertOk()->assertSee('Cereals');
});

it('refuses a category under itself or below itself', function () {
    shopUser();
    $food = category('Food');
    $cereals = category('Cereals', $food);
    $flakes = category('Flakes', $cereals, ['status' => 'draft']);
    $drinks = category('Drinks');

    foreach ([$food, $cereals, $flakes] as $parent) {
        expect(fn () => saveShopRecord('shop-categories', ['title' => 'Food', 'parent_id' => $parent->id], $food))
            ->toThrow(fn (ValidationException $exception) => expect(array_keys($exception->errors()))->toBe(['data.parent_id']));
    }

    Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-categories', 'record' => $food->id])
        ->set('data.parent_id', (string) $flakes->id)->call('save')->assertHasErrors('data.parent_id');
    expect($food->fresh()->parent_id)->toBeNull();

    saveShopRecord('shop-categories', ['title' => 'Food', 'parent_id' => $drinks->id], $food);
    expect($food->fresh()->parent_id)->toBe($drinks->id);
});

it('finds the public categories below and above', function () {
    $food = category('Food');
    $cereals = category('Cereals', $food);
    $flakes = category('Flakes', $cereals);
    $hidden = category('Hidden', $food, ['status' => 'draft']);
    $inside = category('Inside hidden', $hidden);
    category('Trashed', $food)->delete();
    category('Later', $food, ['published_at' => now()->addDay()]);
    category('Drinks');

    expect(subtreeTitles($food))->toBe(['Cereals', 'Flakes', 'Food'])
        ->and(subtreeTitles($flakes))->toBe(['Flakes'])
        ->and(parentTitles($flakes))->toBe(['Food', 'Cereals'])
        ->and(parentTitles($inside))->toBe(['Food'])
        ->and(parentTitles($food))->toBe([]);
});

it('reads the parents in one query, and none for a top category', function () {
    $food = category('Food');
    $flakes = category('Flakes', category('Cereals', $food));
    DB::enableQueryLog();

    parentTitles($flakes);
    expect(DB::getQueryLog())->toHaveCount(1);

    parentTitles($food);
    expect(DB::getQueryLog())->toHaveCount(1);
});

it('survives a loop already in the table', function () {
    $food = category('Food');
    $cereals = category('Cereals', $food);
    $flakes = category('Flakes', $cereals);
    Category::query()->whereKey($food->id)->toBase()->update(['parent_id' => $flakes->id]);

    expect(subtreeTitles($food->fresh()))->toBe(['Cereals', 'Flakes', 'Food'])
        ->and(parentTitles($flakes))->toBe(['Food', 'Cereals'])
        ->and(parentTitles($food->fresh()))->toBe(['Cereals', 'Flakes']);

    // a category that names itself
    Category::query()->whereKey($cereals->id)->toBase()->update(['parent_id' => $cereals->id]);
    expect(parentTitles($cereals->fresh()))->toBe([])->and(subtreeTitles($cereals->fresh()))->toBe(['Cereals', 'Flakes', 'Food']);
});

it('shares the picture between languages', function () {
    shopUser();
    $picture = Media::factory()->create();
    $food = saveShopRecord('shop-categories', ['title' => 'Food']);
    $uk = saveShopRecord('shop-categories', ['title' => 'Їжа'], translation: new NewTranslation('uk', $food));

    saveShopRecord('shop-categories', ['title' => 'Їжа', 'image_id' => $picture->id], $uk);

    expect($food->fresh()->image_id)->toBe($picture->id);
});

it('keeps a category with its translations', function () {
    expect(shopResource('shop-categories')->allowsTranslationRegrouping())->toBeFalse();
});

it('names every column and field in the user\'s language', function (string $locale, string $parent) {
    app()->setLocale($locale);
    shopUser();
    $cereals = category('Cereals', category('Food'));

    Livewire::test('hata::admin.resources.index', ['resource' => 'shop-categories'])
        ->assertSee($parent)->assertDontSee('hata-shop::');
    Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-categories', 'record' => $cereals->id])
        ->assertSee($parent)->assertDontSee('hata-shop::');
})->with([['en', 'Parent category'], ['uk', 'Батьківська категорія']]);
