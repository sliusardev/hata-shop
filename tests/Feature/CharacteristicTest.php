<?php

use App\Models\User;
use Hata\Actions\Resources\DeleteRecord;
use Hata\Actions\Resources\ForceDeleteRecord;
use HataShop\Characteristics\CharacteristicIndex;
use HataShop\Characteristics\Characteristics;
use HataShop\Characteristics\Fact;
use HataShop\Models\Characteristic;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    useLanguages('uk', 'en', 'ru');
    $this->food = category('Їжа', attributes: ['locale' => 'uk']);
});

/**
 * The names of a product's characteristics with their values.
 *
 * @return array<string, string>
 */
function factsOf(Product $product, ?Variant $variant = null): array
{
    app()->setLocale($product->locale);

    return array_column(array_map(fn (Fact $fact): array => ['name' => $fact->name, 'value' => $fact->value], app(Characteristics::class)->facts($product->fresh(), $variant)), 'value', 'name');
}

function indexed(): array
{
    return DB::table(CharacteristicIndex::TABLE)->orderBy('id')->get()->map(fn (stdClass $row): array => [$row->characteristic_id, $row->value ?? (float) $row->number])->all();
}

it('makes the code and the values\' keys from the names, once', function () {
    $color = characteristic(['uk' => 'Колір', 'en' => 'Colour'], options: ['Чорний' => '#000000', 'Білий' => null]);

    expect($color->code)->toBe('kolir')
        ->and($color->choices('uk'))->toBe(['chornyi' => 'Чорний', 'bilyi' => 'Білий'])
        ->and($color->colors())->toBe(['chornyi' => '#000000'])
        ->and($color->label('en'))->toBe('Colour')
        ->and($color->label('ru'))->toBe('Колір')
        ->and(characteristic(['uk' => 'Колір'])->code)->toBe('kolir-2')
        // the name of a ready filter and of what the lists use themselves
        ->and(characteristic(['uk' => 'Units'])->code)->toBe('units-2')
        ->and(characteristic(['uk' => 'Page'])->code)->toBe('page-2')
        ->and(characteristic(['uk' => '42'])->code)->toBe('c-42');

    $color->update(['name' => ['uk' => 'Барва'], 'options' => [['key' => 'chornyi', 'name' => ['uk' => 'Темний'], 'color' => null]]]);
    expect($color->code)->toBe('kolir')->and($color->choices('uk'))->toBe(['chornyi' => 'Темний']);
});

it('belongs to every category, or to the chosen ones with everything below', function () {
    $flakes = category('Пластівці', $this->food);
    $other = category('Посуд', attributes: ['locale' => 'uk']);
    characteristic(['uk' => 'Вага']);
    characteristic(['uk' => 'Смак'], attributes: ['categories' => [$this->food->translation_group]]);
    $names = fn (?int $category): array => array_values(array_map(fn (Characteristic $one): string => $one->label(), app(Characteristics::class)->ofCategory($category)));

    expect($names($flakes->id))->toBe(['Вага', 'Смак'])
        ->and($names($other->id))->toBe(['Вага'])
        ->and($names(null))->toBe(['Вага']);
});

it('keeps the values of a product and its variants through the form, one for all languages', function () {
    shopUser();
    $color = characteristic(['uk' => 'Колір'], options: ['Чорний' => null, 'Білий' => null], attributes: ['is_multiple' => true]);
    $weight = characteristic(['uk' => 'Вага', 'en' => 'Weight'], 'number', attributes: ['unit' => ['uk' => 'кг', 'en' => 'kg']]);
    $vegan = characteristic(['uk' => 'Веганське'], 'flag');
    $size = characteristic(['uk' => 'Розмір'], options: ['42' => null, '43' => null], attributes: ['of_variant' => true]);

    Livewire::test('hata::admin.resources.create', ['resource' => 'shop-products'])
        ->set('data.title', 'Черевики')->set('data.category_id', (string) $this->food->id)
        ->assertSeeHtml('data-test="characteristic-c'.$weight->id.'"')
        ->set("data.characteristics.c{$color->id}", ['bilyi', 'chornyi', 'forged'])
        ->set("data.characteristics.c{$weight->id}", '1,5')
        ->set("data.characteristics.c{$vegan->id}", true)
        ->set('children.variants', [
            variantRow(['characteristics' => ["c{$size->id}" => '42']]),
            variantRow(['characteristics' => ["c{$size->id}" => '43']]),
        ])
        ->call('save')->assertHasNoErrors();

    $product = Product::query()->sole();
    [$small, $large] = $product->variants->all();

    expect($product->characteristics)->toBe([$color->id => ['chornyi', 'bilyi'], $weight->id => '1.5', $vegan->id => true])
        ->and($small->name())->toBe('42')->and($large->name())->toBe('43')
        ->and(factsOf($product, $large))->toBe(['Колір' => 'Чорний, Білий', 'Вага' => '1,5 кг', 'Веганське' => 'Так', 'Розмір' => '43'])
        ->and(indexed())->toEqualCanonicalizing([[$color->id, 'chornyi'], [$color->id, 'bilyi'], [$weight->id, 1.5], [$vegan->id, 1.0], [$size->id, '42'], [$size->id, '43']]);

    $food = category('Food', attributes: ['translation_group' => $this->food->translation_group]);
    Livewire::withQueryParams(['from' => (string) $product->id, 'locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'shop-products'])
        ->set('data.title', 'Boots')->set('data.category_id', (string) $food->id)
        ->set("data.characteristics.c{$weight->id}", '2')
        ->call('save')->assertHasNoErrors();

    expect($product->fresh()->characteristics[$weight->id])->toBe('2')
        ->and(indexed())->toContain([$weight->id, 2.0])->toHaveCount(6);
});

it('forgets in the filters what a new translation takes off', function () {
    shopUser();
    $vegan = characteristic(['uk' => 'Веганське'], 'flag');
    $product = product('Горіхи', $this->food, ['characteristics' => [$vegan->id => true]]);
    $food = category('Food', attributes: ['translation_group' => $this->food->translation_group]);

    Livewire::withQueryParams(['from' => (string) $product->id, 'locale' => 'en'])->test('hata::admin.resources.create', ['resource' => 'shop-products'])
        ->set('data.title', 'Nuts')->set('data.category_id', (string) $food->id)->set("data.characteristics.c{$vegan->id}", false)
        ->call('save')->assertHasNoErrors();

    expect($product->fresh()->characteristics)->toBeNull()->and(indexed())->toBe([]);
});

it('keeps what the goods have when a translation is made in code without it', function () {
    $vegan = characteristic(['uk' => 'Веганське'], 'flag');
    $product = product('Горіхи', $this->food, ['characteristics' => [$vegan->id => true]]);
    product('Nuts', category('Food', attributes: ['translation_group' => $this->food->translation_group]), ['locale' => 'en', 'translation_group' => $product->translation_group]);

    expect(indexed())->toHaveCount(1);
});

it('is still edited when its category is in the trash, gone, or in another language only', function () {
    shopUser();
    $trashed = category('Взуття');
    $gone = category('Старе');
    $foreign = category('Tea', attributes: ['locale' => 'en']);
    $groups = [$trashed->translation_group, $gone->translation_group, $foreign->translation_group];
    $size = characteristic(['uk' => 'Розмір'], options: ['42' => null], attributes: ['categories' => $groups]);
    $trashed->delete();
    $gone->forceDelete();

    $page = Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-characteristics', 'record' => $size->id])
        ->assertSee(__('hata-shop::panel.characteristics.category_trashed', ['title' => 'Взуття']))->assertSee(__('hata-shop::panel.characteristics.category_gone'))->assertSee('Tea')
        ->set('data.name.uk', 'Розміри')->call('save')->assertHasNoErrors();
    expect($size->fresh()->label())->toBe('Розміри')->and($size->fresh()->categories)->toEqualCanonicalizing($groups);

    $page->set('data.categories', [$foreign->translation_group])->call('save')->assertHasNoErrors();
    expect($size->fresh()->categories)->toBe([$foreign->translation_group]);
});

it('refuses a number that is none and two variants on sale with the same values', function () {
    shopUser();
    $weight = characteristic(['uk' => 'Вага'], 'number');
    $size = characteristic(['uk' => 'Розмір'], options: ['42' => null, '43' => null], attributes: ['of_variant' => true]);
    $row = fn (string $size_): array => variantRow(['characteristics' => ["c{$size->id}" => $size_]]);

    Livewire::test('hata::admin.resources.create', ['resource' => 'shop-products'])
        ->set('data.title', 'Черевики')->set('data.category_id', (string) $this->food->id)
        ->set("data.characteristics.c{$weight->id}", 'важко')
        ->set('children.variants', [$row('42'), $row('42')])
        ->call('save')->assertHasErrors(["data.characteristics.c{$weight->id}", 'children.variants.1.label'])
        ->set("data.characteristics.c{$weight->id}", '')
        ->set('children.variants', [$row('42'), $row('43')])
        ->call('save')->assertHasNoErrors();
});

it('shows the characteristics of the category chosen and keeps the others\' values', function () {
    shopUser();
    $dishes = category('Посуд', attributes: ['locale' => 'uk']);
    $taste = characteristic(['uk' => 'Смак'], options: ['Солодкий' => null], attributes: ['categories' => [$this->food->translation_group]]);
    $product = product('Горіхи', $this->food, ['characteristics' => [$taste->id => ['solodkyi']]], [[]]);
    expect(factsOf($product))->toBe(['Смак' => 'Солодкий']);

    $page = Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-products', 'record' => $product->id])
        ->assertSeeHtml('data-test="characteristic-c'.$taste->id.'"')
        ->set('data.category_id', (string) $dishes->id)
        ->assertDontSeeHtml('data-test="characteristic-c'.$taste->id.'"')
        ->call('save')->assertHasNoErrors();

    expect(factsOf($product))->toBe([])->and($product->fresh()->characteristics)->toBe([$taste->id => ['solodkyi']]);

    $page->set('data.category_id', (string) $this->food->id)->call('save')->assertHasNoErrors();
    expect(factsOf($product))->toBe(['Смак' => 'Солодкий']);
});

it('gives a copy of a product its values', function () {
    shopUser();
    $size = characteristic(['uk' => 'Розмір'], options: ['42' => null], attributes: ['of_variant' => true]);
    $vegan = characteristic(['uk' => 'Веганське'], 'flag');
    $product = product('Горіхи', $this->food, ['characteristics' => [$vegan->id => true]], [['characteristics' => [$size->id => ['42']]]]);

    Livewire::test('hata::admin.resources.index', ['resource' => 'shop-products'])->callAction('replicate', record: $product->id)->assertHasNoErrors();

    $copy = Product::query()->latest('id')->firstOrFail();
    expect($copy->characteristics)->toBe([$vegan->id => true])
        ->and($copy->variants->sole()->characteristics)->toBe([$size->id => ['42']])
        ->and($vegan->goodsCount())->toBe(2)->and($size->goodsCount())->toBe(2);
});

it('locks what goods rely on, and only that', function () {
    shopUser();
    $size = characteristic(['uk' => 'Розмір'], options: ['42' => null], attributes: ['is_multiple' => true]);
    $edit = fn () => Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-characteristics', 'record' => $size->id])
        ->set('data.kind', 'choice')->set('data.code', 'size')->set('data.is_multiple', false)->set('data.of_variant', true)->call('save')->assertHasNoErrors();

    $product = product('Горіхи', $this->food, ['characteristics' => [$size->id => ['42']]]);
    $edit();
    expect($size->fresh()->only(['code', 'is_multiple', 'of_variant']))->toBe(['code' => 'rozmir', 'is_multiple' => true, 'of_variant' => false]);

    $product->update(['characteristics' => null]);
    $edit();
    expect($size->fresh()->only(['code', 'is_multiple', 'of_variant']))->toBe(['code' => 'size', 'is_multiple' => false, 'of_variant' => true]);
});

it('refuses the name of a ready filter and of another characteristic', function (string $code) {
    shopUser();
    characteristic(['uk' => 'Розмір']);

    Livewire::test('hata::admin.resources.create', ['resource' => 'shop-characteristics'])
        ->set('data.name.uk', 'Вага')->set('data.kind', 'number')->set('data.code', $code)
        ->call('save')->assertHasErrors('data.code');
})->with(['units', 'min', 'page', 'rozmir', 'Not a name', '9']);

it('is made in the admin with its values', function () {
    shopUser();

    Livewire::test('hata::admin.resources.create', ['resource' => 'shop-characteristics'])
        ->call('save')->assertHasErrors('data.name.uk')
        ->set('data.name.uk', 'Колір')
        ->set('data.options', [['key' => '', 'name' => ['uk' => 'Чорний'], 'color' => '#000000'], ['key' => '', 'name' => ['uk' => 'Чорний'], 'color' => '']])
        ->set('data.categories', [$this->food->translation_group])
        ->call('save')->assertHasNoErrors();

    $color = Characteristic::query()->sole();
    expect($color->choices())->toBe(['chornyi' => 'Чорний', 'chornyi-2' => 'Чорний'])
        ->and($color->categories)->toBe([$this->food->translation_group])
        ->and($color->is_filter)->toBeTrue();

    Livewire::test('hata::admin.resources.index', ['resource' => 'shop-characteristics'])->assertOk()->assertSee('Колір');
});

it('takes a removed value off the goods, asking first', function () {
    shopUser();
    $color = characteristic(['uk' => 'Колір'], options: ['Чорний' => null, 'Білий' => null], attributes: ['is_multiple' => true]);
    $both = product('Обидва', $this->food, ['characteristics' => [$color->id => ['chornyi', 'bilyi']]]);
    $one = product('Один', $this->food, ['characteristics' => [$color->id => ['bilyi']]]);

    $page = Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-characteristics', 'record' => $color->id])
        ->set('data.options', [['key' => 'chornyi', 'name' => ['uk' => 'Чорний'], 'color' => '']])
        ->call('mountAction', 'save', [], ['placement' => 'form'])->assertActionMounted('save')
        ->assertSee(trans_choice('hata-shop::resources.shop-characteristics.confirm.values', 2));
    expect($color->fresh()->choices())->toHaveCount(2);

    $page->callMountedAction()->assertHasNoErrors();
    expect($color->fresh()->choices())->toHaveCount(1)
        ->and($both->fresh()->characteristics)->toBe([$color->id => ['chornyi']])
        ->and($one->fresh()->characteristics)->toBeNull()
        ->and(indexed())->toBe([[$color->id, 'chornyi']]);
});

it('is taken off the goods as it is deleted, and says how many', function () {
    shopUser();
    $size = characteristic(['uk' => 'Розмір'], options: ['42' => null], attributes: ['of_variant' => true]);
    $weight = characteristic(['uk' => 'Вага'], 'number');
    $product = product('Горіхи', $this->food, ['characteristics' => [$weight->id => '5']], [['characteristics' => [$size->id => ['42']]]]);

    $list = Livewire::test('hata::admin.resources.index', ['resource' => 'shop-characteristics']);
    $list->mountAction('delete', record: $size->id)->assertSee(trans_choice('hata-shop::resources.shop-characteristics.confirm.delete', 1))->callMountedAction()->assertHasNoErrors();

    expect(Characteristic::query()->pluck('id')->all())->toBe([$weight->id])
        ->and($product->variants()->sole()->characteristics)->toBeNull()
        ->and($product->fresh()->characteristics)->toBe([$weight->id => '5']);
});

it('leaves out what was deleted while the product was being edited', function () {
    shopUser();
    $weight = characteristic(['uk' => 'Вага'], 'number');
    $color = characteristic(['uk' => 'Колір'], options: ['Чорний' => null, 'Білий' => null]);
    $product = product('Горіхи', $this->food, variants: [[]]);
    $page = Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-products', 'record' => $product->id])
        ->set("data.characteristics.c{$weight->id}", '5')->set("data.characteristics.c{$color->id}", 'bilyi');

    $color->update(['options' => [['key' => 'chornyi', 'name' => ['uk' => 'Чорний'], 'color' => null]]]);
    $weight->delete();

    $page->call('save')->assertHasNoErrors();
    expect($product->fresh()->characteristics)->toBeNull();
});

it('adds a value from the product\'s form', function () {
    shopUser();
    $color = characteristic(['uk' => 'Колір'], options: ['Чорний' => null]);
    $product = product('Горіхи', $this->food, variants: [[]]);
    $context = ['placement' => 'field', 'form' => 'data', 'path' => 'characteristics'];

    Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-products', 'record' => $product->id])
        ->call('mountAction', 'addCharacteristicValue', [], $context)
        ->set('mountedActionsData.0.characteristic', (string) $color->id)->set('mountedActionsData.0.name.uk', 'Синій')
        ->callMountedAction()->assertHasNoErrors()->assertSee('Синій')
        ->set("data.characteristics.c{$color->id}", 'synii')->call('save')->assertHasNoErrors();

    expect($product->fresh()->characteristics)->toBe([$color->id => ['synii']]);

    shopUser(['view']);
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'shop-products.view', 'shop-products.edit'])->create());
    Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-products', 'record' => $product->id])
        ->call('mountAction', 'addCharacteristicValue', [], $context)->assertForbidden();
});

it('is seen and changed by who may', function () {
    $size = characteristic(['uk' => 'Розмір']);
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'shop-products.edit', 'shop-products.view'])->create());
    $list = shopResource('shop-characteristics')->getUrl();
    $this->get($list)->assertForbidden();

    shopUser(['view']);
    $this->get($list)->assertOk();
    Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-characteristics', 'record' => $size->id])->call('save')->assertForbidden();
});

it('forgets a product deleted for good, once its last language is', function () {
    $user = shopUser();
    $vegan = characteristic(['uk' => 'Веганське'], 'flag');
    $uk = product('Горіхи', $this->food, ['characteristics' => [$vegan->id => true]]);
    $en = product('Nuts', category('Food'), ['translation_group' => $uk->translation_group, 'characteristics' => [$vegan->id => true]]);

    foreach ([$uk, $en] as $left => $product) {
        app(DeleteRecord::class)->handle($user, shopResource('shop-products'), $product);
        expect($vegan->goodsCount())->toBe(1);
        app(ForceDeleteRecord::class)->handle($user, shopResource('shop-products'), $product->fresh());
        expect($vegan->goodsCount())->toBe(1 - $left);
    }
});

it('is told on the product\'s page and to search engines', function () {
    $color = characteristic(['uk' => 'Колір'], options: ['Чорний' => '#000000']);
    $secret = characteristic(['uk' => 'Партія'], 'number', attributes: ['is_shown' => false]);
    $size = characteristic(['uk' => 'Розмір'], options: ['42' => null, '43' => null], attributes: ['of_variant' => true]);
    $product = product('Черевики', $this->food, ['characteristics' => [$color->id => ['chornyi'], $secret->id => '777']], [['characteristics' => [$size->id => ['42']]], ['characteristics' => [$size->id => ['43']]]]);

    $page = $this->get($product->publicUrl().'?variant='.$product->variants[1]->id)->assertOk()
        ->assertSee('<dt>Колір</dt>', false)->assertSee('#000000')->assertDontSee('777')
        ->assertSee('"additionalProperty":[{"@type":"PropertyValue","name":"Колір","value":"Чорний"}]', false);
    expect(array_column($page->viewData('characteristics'), 'value'))->toBe(['Чорний', '43']);
});
