<?php

use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\ForceDeleteRecord;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => useLanguages('uk', 'en', 'ru'));

/**
 * The errors of a new product saved with these variants, by attribute.
 *
 * @param  list<array<string, mixed>>  $variants
 * @return list<string>
 */
function variantErrors(array $variants): array
{
    try {
        saveShopRecord('shop-products', ['title' => 'Пластівці', 'category_id' => category('Їжа', attributes: ['locale' => 'uk'])->id], children: ['variants' => $variants]);
    } catch (ValidationException $exception) {
        return array_keys($exception->errors());
    }

    return [];
}

it('keeps one set of variants for every language', function () {
    shopUser();
    $food = ['uk' => category('Їжа', attributes: ['locale' => 'uk']), 'en' => category('Food'), 'ru' => category('Еда', attributes: ['locale' => 'ru'])];

    Livewire::test('hata::admin.resources.create', ['resource' => 'shop-products'])
        ->set('data.title', 'Пластівці')->set('data.category_id', (string) $food['uk']->id)
        ->set('children.variants', [variantRow(['units' => '10', 'price' => '100']), variantRow(['units' => '25', 'price' => '230.50'])])
        ->call('save')->assertHasNoErrors();

    $uk = Product::query()->sole();
    $ids = $uk->variants->modelKeys();
    expect($ids)->toHaveCount(2);

    foreach (['en' => ['title' => 'Flakes', 'copy' => []], 'ru' => ['title' => 'Хлопья', 'copy' => ['copy' => '1']]] as $locale => ['title' => $title, 'copy' => $copy]) {
        Livewire::withQueryParams(['from' => (string) $uk->id, 'locale' => $locale, ...$copy])
            ->test('hata::admin.resources.create', ['resource' => 'shop-products'])
            ->set('data.title', $title)->set('data.category_id', (string) $food[$locale]->id)
            ->call('save')->assertHasNoErrors();

        expect(Variant::query()->orderBy('id')->pluck('id')->all())->toBe($ids);
    }

    $en = Product::query()->where('locale', 'en')->sole();
    Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-products', 'record' => $en->id])
        ->set('children.variants.0.price', '110.10')->call('save')->assertHasNoErrors();

    expect($uk->fresh()->variants->map(fn (Variant $variant): string => $variant->price()->toDecimal())->all())->toBe(['110.10', '230.50'])
        ->and(Variant::query()->orderBy('id')->pluck('id')->all())->toBe($ids);
});

it('gives a replicated product variants of its own, without the sku', function () {
    shopUser();
    $flakes = product('Пластівці', category('Їжа', attributes: ['locale' => 'uk']), variants: [['units' => 10, 'price' => '100', 'sku' => 'F-10'], ['units' => 25, 'price' => '230']]);
    product('Інше', $flakes->category);

    Livewire::test('hata::admin.resources.index', ['resource' => 'shop-products'])
        ->callAction('replicate', record: $flakes->id)->assertHasNoErrors();

    $copy = Product::query()->latest('id')->firstOrFail();
    expect($copy->title)->toBe('Пластівці')
        ->and($copy->position)->toBe(3)
        ->and($copy->translation_group)->not->toBe($flakes->translation_group)
        ->and($copy->variants->pluck('units')->all())->toBe([10, 25])
        ->and($copy->variants->pluck('sku')->all())->toBe([null, null])
        ->and($flakes->fresh()->variants->pluck('sku')->all())->toBe(['F-10', null]);
});

it('deletes the variants with the last language, not before', function () {
    $user = shopUser();
    $uk = product('Пластівці', category('Їжа', attributes: ['locale' => 'uk']), variants: [['price' => '100']]);
    $en = product('Flakes', category('Food'), ['translation_group' => $uk->translation_group]);
    $forGood = function (Product $product) use ($user): void {
        app(DeleteRecord::class)->handle($user, shopResource('shop-products'), $product);
        app(ForceDeleteRecord::class)->handle($user, shopResource('shop-products'), $product);
    };

    $forGood($uk);
    expect($en->fresh()->variants)->toHaveCount(1);

    $forGood($en);
    expect(Variant::query()->count())->toBe(0);
});

it('asks for at least one variant', function () {
    expect(variantErrors([]))->toBe(['children.variants']);
});

it('refuses a price that is not an amount', function (string $price) {
    expect(variantErrors([variantRow(['price' => $price])]))->toBe(['children.variants.0.price'])
        ->and(Variant::query()->count())->toBe(0);
})->with(['120,50', '-1', '1.005', '1e3', '10000000000', '']);

it('asks variants to differ when there is more than one', function (array $variants, array $errors) {
    expect(variantErrors(array_map(variantRow(...), $variants)))->toBe($errors);
})->with([
    'one without a name' => [[[]], []],
    'two without a name' => [[[], []], ['children.variants.0.label', 'children.variants.1.label']],
    'one of two without a name' => [[['units' => '10'], []], ['children.variants.1.label']],
    'a switched off one without a name' => [[[], ['is_active' => false]], []],
    'the same units' => [[['units' => '10'], ['units' => '10', 'label' => 'Big']], ['children.variants.1.label']],
    'the same label' => [[['label' => 'Big'], ['label' => ' big ']], ['children.variants.1.label']],
    'a label that reads as another\'s units' => [[['units' => '10'], ['label' => 'box of 10 packs']], ['children.variants.1.label']],
    'different ones' => [[['units' => '10'], ['units' => '25'], ['label' => 'Sample']], []],
]);

it('refuses an old price that is not higher', function () {
    expect(variantErrors([variantRow(['price' => '100', 'old_price' => '100'])]))->toBe(['children.variants.0.old_price'])
        ->and(variantErrors([variantRow(['price' => '100', 'old_price' => '99.99'])]))->toBe(['children.variants.0.old_price'])
        ->and(variantErrors([variantRow(['price' => '100', 'old_price' => '100.01'])]))->toBe([]);

    $variant = Variant::query()->sole();
    expect($variant->oldPrice()?->minor)->toBe(10001)
        ->and((new Variant(['price' => '5']))->oldPrice())->toBeNull()
        ->and((new Variant(['price' => '462.50', 'units' => 25]))->unitPrice()?->toDecimal())->toBe('18.50')
        ->and((new Variant(['price' => '5', 'units' => 1]))->unitPrice())->toBeNull()
        ->and((new Variant(['price' => '5']))->unitPrice())->toBeNull();
});

it('takes the first active variant as the default', function () {
    $category = category('Food');
    $flakes = product('Flakes', $category, variants: [['units' => 10, 'is_active' => false], ['units' => 25], ['units' => 50]]);
    $gone = product('Gone', $category, variants: [['is_active' => false]]);

    expect($flakes->defaultVariant()?->units)->toBe(25)
        ->and($flakes->activeVariants()->pluck('units')->all())->toBe([25, 50])
        ->and($gone->defaultVariant())->toBeNull();
});

it('names a variant by its units in each language', function () {
    $name = fn (?int $units, string $locale, ?string $label = null): ?string => (new Variant(['units' => $units, 'label' => $label]))->name($locale);

    expect($name(1, 'en'))->toBe('Box of 1 pack')
        ->and($name(25, 'en'))->toBe('Box of 25 packs')
        ->and($name(21, 'uk'))->toBe('Ящик, 21 упаковка')
        ->and($name(22, 'uk'))->toBe('Ящик, 22 упаковки')
        ->and($name(25, 'uk'))->toBe('Ящик, 25 упаковок')
        ->and($name(22, 'ru'))->toBe('Ящик, 22 упаковки')
        ->and($name(null, 'en', 'Sample'))->toBe('Sample')
        ->and($name(null, 'en'))->toBeNull();
});
