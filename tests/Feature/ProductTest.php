<?php

use Hata\Actions\Resources\ReorderRecords;
use Hata\Models\Media;
use Hata\Resources\NewTranslation;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(fn () => useLanguages('en', 'uk'));

it('asks for a category of its language', function () {
    shopUser();
    $uk = category('Їжа', attributes: ['locale' => 'uk']);

    Livewire::test('hata::admin.resources.create', ['resource' => 'shop-products'])
        ->set('data.title', 'Flakes')->set('children.variants', [variantRow()])->call('save')
        ->assertHasErrors('data.category_id')
        ->set('data.category_id', (string) $uk->id)->call('save')
        ->assertHasErrors('data.category_id')
        ->set('data.category_id', (string) category('Food')->id)->call('save')
        ->assertHasNoErrors();
});

it('shares the pictures, the weight and the mark between languages, not the texts', function () {
    shopUser();
    [$picture, $second] = Media::factory()->count(2)->create()->all();
    $en = saveShopRecord('shop-products', [
        'title' => 'Flakes', 'category_id' => category('Food')->id, 'summary' => 'Oat flakes', 'body' => '<p>Text</p>',
        'sections' => [['title' => 'Storage', 'text' => '<p>Dry place</p>']],
    ], children: ['variants' => [variantRow()]]);
    $uk = saveShopRecord('shop-products', [
        'title' => 'Пластівці', 'category_id' => category('Їжа', attributes: ['locale' => 'uk'])->id,
        'image_id' => $picture->id, 'gallery' => [$second->id, $picture->id], 'weight_g' => 400, 'is_featured' => true,
    ], translation: new NewTranslation('uk', $en));

    $en = $en->fresh();
    expect([$en->image_id, $en->gallery, $en->weight_g, $en->is_featured, $en->position])->toBe([$picture->id, [$second->id, $picture->id], 400, true, $uk->position])
        ->and($en->summary)->toBe('Oat flakes')
        // MySQL keeps a JSON object's keys in an order of its own
        ->and($en->sections)->toEqual([['title' => 'Storage', 'text' => '<p>Dry place</p>']])
        ->and($uk->fresh()->summary)->toBeNull();
});

it('keeps a product with its translations', function () {
    expect(shopResource('shop-products')->allowsTranslationRegrouping())->toBeFalse();
});

it('is put in order by hand', function () {
    $user = shopUser();
    $food = category('Food');
    product('Flakes', $food);
    $grain = product('Grain', $food);

    app(ReorderRecords::class)->handle($user, shopResource('shop-products'), 'en', $grain->id, 0);

    expect(Product::query()->orderBy('position')->pluck('title')->all())->toBe(['Grain', 'Flakes']);
});

it('sits at the address of its category', function () {
    $flakes = product('Flakes', category('Cereals', category('Food')));

    expect(parse_url($flakes->publicUrl(), PHP_URL_PATH))->toEndWith('/catalog/cereals/flakes');
});

it('shows the lowest price of what is sold', function () {
    shopUser();
    $food = category('Food');
    product('Several', $food, variants: [['units' => 1, 'price' => '5', 'is_active' => false], ['units' => 25, 'price' => '230.50'], ['units' => 10, 'price' => '100']]);
    product('Single', $food, variants: [['price' => '70']]);
    product('Gone', $food, variants: [['price' => '80', 'is_active' => false]]);

    Livewire::test('hata::admin.resources.index', ['resource' => 'shop-products'])
        ->assertSeeInOrder(['Several', 'from UAH', '100', 'Single', '70', 'Gone', 'Not available'])
        ->assertDontSee('230.50');
});

it('filters by category and by the mark', function () {
    shopUser();
    $food = category('Food');
    product('Flakes', $food, ['is_featured' => true]);
    product('Juice', category('Drinks'));

    $list = fn () => Livewire::test('hata::admin.resources.index', ['resource' => 'shop-products']);
    $list()->set('filters.category', (string) $food->id)->assertSee('Flakes')->assertDontSee('Juice');
    $list()->set('filters.is_featured', '1')->assertSee('Flakes')->assertDontSee('Juice');
});

it('reads the list in a fixed number of queries', function () {
    shopUser();
    $food = category('Food');
    $queries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test('hata::admin.resources.index', ['resource' => 'shop-products'])->assertOk();

        return count(DB::getQueryLog());
    };

    product('First', $food, variants: [['price' => '1']]);
    $queries();
    $one = $queries();

    foreach (range(2, 8) as $number) {
        product("Product {$number}", $food, variants: [['units' => 1, 'price' => '1'], ['units' => 2, 'price' => '2']]);
    }

    expect($queries())->toBe($one)->and(Variant::query()->count())->toBe(15);
});

it('names every column and field in the user\'s language', function (string $locale, array $texts) {
    app()->setLocale($locale);
    shopUser();
    $flakes = product('Flakes', category('Food'), ['sections' => [['title' => 'Storage', 'text' => '<p>Dry</p>']]], [['units' => 10]]);

    Livewire::test('hata::admin.resources.index', ['resource' => 'shop-products'])->assertSee($texts[0])->assertDontSee('hata-shop::');
    Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-products', 'record' => $flakes->id])
        ->assertSee($texts)->assertDontSee('hata-shop::');
})->with([['en', ['Price', 'Variants', 'Packs in a box', 'Section title']], ['uk', ['Ціна', 'Варіанти', 'Упаковок у ящику', 'Назва розділу']]]);
