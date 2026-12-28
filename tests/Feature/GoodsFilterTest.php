<?php

use App\Hata\ShopAdminPanelProvider;
use HataShop\Filters\FieldFilter;
use HataShop\Filters\GoodsFilter;
use HataShop\Filters\Offer;
use HataShop\Models\Category;
use HataShop\Models\Product;
use HataShop\Models\Variant;
use HataShop\Resources\ProductResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    useLanguages('en', 'uk', 'ru');
    $this->food = category('Food');
    $this->flakes = category('Flakes', $this->food);
    $this->bars = category('Bars', $this->food);
    product('Oat', $this->flakes, ['published_at' => now()->subDays(3)], [['units' => 10, 'price' => '100'], ['units' => 20, 'price' => '900']]);
    product('Corn', $this->flakes, ['published_at' => now()->subDays(2)], [['units' => 10, 'price' => '300', 'old_price' => '350']]);
    product('Nut', $this->bars, ['published_at' => now()->subDays(1)], [['units' => 5, 'price' => '200'], ['units' => 40, 'price' => '1', 'is_active' => false]]);
    product('Gone', $this->bars, ['published_at' => now()->subDays(4)]);
});

/**
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function goodsIn(Category $category, array $query = []): array
{
    return shownTitles(test()->get($category->publicUrl().($query === [] ? '' : '?'.http_build_query($query)))->assertOk());
}

/**
 * What a filter of the page offers, `label => goods`; null when it is not offered.
 *
 * @param  array<string, mixed>  $query
 * @return array<string, int>|null
 */
function offeredBy(string $key, Category $category, array $query = []): ?array
{
    $filter = test()->get($category->publicUrl().'?'.http_build_query($query))->assertOk()->viewData('filter');
    expect($filter)->toBeInstanceOf(GoodsFilter::class);
    $offer = array_find($filter->offered(), fn (Offer $offer): bool => $offer->key === $key);

    return $offer === null ? null : array_column($offer->options, 'count', 'label');
}

it('narrows a category by its subcategories, packs, price and sale', function () {
    expect(goodsIn($this->food))->toBe(['Oat', 'Corn', 'Nut', 'Gone'])
        ->and(goodsIn($this->food, ['kind' => [$this->flakes->id]]))->toBe(['Oat', 'Corn'])
        ->and(goodsIn($this->food, ['units' => ['5', '20']]))->toBe(['Oat', 'Nut'])
        ->and(goodsIn($this->food, ['min' => '150', 'max' => '300']))->toBe(['Corn', 'Nut'])
        ->and(goodsIn($this->food, ['sale' => '1']))->toBe(['Corn'])
        ->and(goodsIn($this->food, ['kind' => [$this->flakes->id], 'max' => '200']))->toBe(['Oat']);
});

it('counts a subcategory with everything below it', function () {
    product('Deep', category('Small', $this->flakes), variants: [[]]);

    expect(goodsIn($this->food, ['kind' => [$this->flakes->id]]))->toBe(['Oat', 'Corn', 'Deep'])
        ->and(offeredBy('kind', $this->food))->toBe(['Flakes' => 3, 'Bars' => 2]);
});

it('asks one variant to meet everything together, and shows that one', function () {
    expect(goodsIn($this->food, ['units' => ['20'], 'max' => '500']))->toBe([])
        ->and(goodsIn($this->food, ['units' => ['20'], 'min' => '500']))->toBe(['Oat']);

    $filter = $this->get($this->food->publicUrl().'?units[]=20')->viewData('filter');
    $oat = Product::query()->where('title', 'Oat')->sole();
    expect($filter->variantOf($oat)?->units)->toBe(20)
        ->and($this->get($this->food->publicUrl())->viewData('filter')->variantOf($oat)?->units)->toBe(10);
});

it('shows and opens the variant that was found', function () {
    $this->get($this->food->publicUrl().'?units[]=20')->assertSee('Box of 20 packs')->assertSee('oat?variant='.Variant::query()->where('units', 20)->value('id'), false);
    $this->get($this->food->publicUrl())->assertDontSee('?variant=', false);
});

it('puts the goods in order, what is not sold last', function (string $sort, array $titles) {
    expect(goodsIn($this->food, ['sort' => $sort]))->toBe($titles);
})->with([
    ['cheap', ['Oat', 'Nut', 'Corn', 'Gone']],
    ['dear', ['Corn', 'Nut', 'Oat', 'Gone']],
    ['name', ['Corn', 'Gone', 'Nut', 'Oat']],
    ['new', ['Nut', 'Corn', 'Oat', 'Gone']],
    ['nonsense', ['Oat', 'Corn', 'Nut', 'Gone']],
]);

it('shows the price it is ordered by', function () {
    product('Rye', $this->food, variants: [['units' => 10, 'price' => '400'], ['units' => 10, 'price' => '20']]);
    $price = fn (string $query): ?string => $this->get($this->food->publicUrl().'?'.$query)->viewData('filter')
        ->variantOf(Product::query()->where('title', 'Rye')->sole())?->price()->toDecimal();

    expect(goodsIn($this->food, ['max' => '500', 'sort' => 'cheap']))->toBe(['Rye', 'Oat', 'Nut', 'Corn'])
        ->and($price('max=500&sort=cheap'))->toBe('20.00')
        ->and($price('max=500&sort=dear'))->toBe('20.00')
        ->and($price('sort=cheap'))->toBe('20.00')
        // the first one otherwise, as its own page opens
        ->and($price('max=500'))->toBe('400.00')
        ->and($price('min=100&sort=cheap'))->toBe('400.00');
});

it('looks variants up once and not for each of the goods', function () {
    DB::enableQueryLog();
    goodsIn($this->food, ['units' => ['10'], 'max' => '500']);
    $narrowed = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $sql): bool => str_contains($sql, 'shop_variants'));

    expect($narrowed)->not->toBeEmpty()->and(implode("\n", $narrowed))->not->toContain('exists');
});

it('keeps the order a buyer chose and counts categories where a site orders its goods', function () {
    config(['hata-shop.resources.products' => OrderedProducts::class]);
    $this->useAdminPanel(ShopAdminPanelProvider::class);

    expect(goodsIn($this->food))->toBe(['Oat', 'Nut', 'Gone', 'Corn'])
        ->and(goodsIn($this->food, ['sort' => 'cheap']))->toBe(['Oat', 'Nut', 'Corn', 'Gone'])
        ->and(offeredBy('kind', $this->food))->toBe(['Flakes' => 2, 'Bars' => 2]);
});

it('takes a name that is also a language file\'s, and shows a value without a colour by its name', function () {
    $auth = characteristic(['en' => 'auth'], options: ['Black' => '#000000', 'Clear' => null]);
    config(['hata-shop.catalogue.filters' => [['filter' => $auth->code, 'on' => true, 'look' => 'swatches', 'open' => true]]]);
    Product::query()->where('title', 'Oat')->sole()->update(['characteristics' => [$auth->id => ['black']]]);
    Product::query()->where('title', 'Corn')->sole()->update(['characteristics' => [$auth->id => ['clear']]]);

    $this->get($this->food->publicUrl())->assertOk()->assertSee('<summary>auth</summary>', false)
        ->assertSee('<span class="shop-hidden">Black</span>', false)->assertDontSee('<span class="shop-hidden">Clear</span>', false)->assertSee('Clear');
});

it('leaves out what makes no sense in the address', function (string $query) {
    expect(shownTitles($this->get($this->food->publicUrl()."?{$query}")->assertOk()))->toBe(['Oat', 'Corn', 'Nut', 'Gone']);
})->with(['kind=x', 'kind[][]=1', 'kind[]=999999', 'units[]=0', "units[]=1'%20or%201", 'min=-1&max=abc', 'min[]=1', 'sort[]=cheap', 'sale=no', 'sale[]=1', 'min=99999999999999999999']);

it('swaps the prices given the other way round and reads a comma', function () {
    expect(goodsIn($this->food, ['min' => '300,00', 'max' => '150']))->toBe(['Corn', 'Nut']);
});

it('offers only what there is a choice of, with the number of goods', function () {
    expect(offeredBy('units', $this->food))->toBe(['5 packs' => 1, '10 packs' => 2, '20 packs' => 1])
        // the others are taken into account, its own choice is not
        ->and(offeredBy('units', $this->food, ['kind' => [$this->flakes->id], 'units' => ['10']]))->toBe(['5 packs' => 0, '10 packs' => 2, '20 packs' => 1])
        ->and(offeredBy('sale', $this->food))->not->toBeNull()
        ->and(offeredBy('units', $this->bars))->toBeNull()
        ->and(offeredBy('price', $this->bars))->toBeNull()
        ->and(offeredBy('sale', $this->bars))->toBeNull()
        ->and(offeredBy('kind', $this->bars))->toBeNull()
        // on, it is there to be taken off
        ->and(offeredBy('sale', $this->bars, ['sale' => '1']))->not->toBeNull();
});

it('names what is chosen, each with the address without it', function () {
    $filter = $this->get($this->food->publicUrl().'?'.http_build_query(['units' => ['5', '10'], 'max' => '500', 'sort' => 'cheap']))->viewData('filter');
    $chosen = $filter->chosen();

    expect($filter->count())->toBe(2)
        ->and(array_column($chosen, 'label'))->toBe(["up to UAH\u{a0}500", '5 packs', '10 packs'])
        ->and($chosen[1]['url'])->toBe($this->food->publicUrl().'?'.http_build_query(['max' => '500', 'units' => ['10'], 'sort' => 'cheap']))
        ->and($filter->clearUrl())->toBe($this->food->publicUrl().'?sort=cheap');
});

it('keeps a narrowed page out of search engines and the plain one in', function (string $query, bool $narrowed) {
    $response = $this->get($this->food->publicUrl().$query)->assertOk();

    $narrowed
        ? $response->assertSee('noindex')->assertDontSee('rel="canonical"', false)
        : $response->assertDontSee('noindex')->assertSee('rel="canonical"', false);
})->with([['', false], ['?page=1', false], ['?units[]=x', false], ['?sale=1', true], ['?sort=cheap', true]]);

it('says when nothing is found and offers to clear', function () {
    $this->get($this->food->publicUrl().'?min=5000')->assertOk()->assertSee('Nothing found')->assertSee('Clear all');
    $this->get(category('Empty')->publicUrl())->assertOk()->assertDontSee('Nothing found')->assertDontSee('Clear all');
});

it('keeps the filter in the pager', function () {
    config(['hata-shop.catalogue.per_page' => 1]);

    $records = $this->get($this->food->publicUrl().'?units[]=10&sort=cheap')->viewData('records');
    expect($records->total())->toBe(2)->and(urldecode((string) $records->nextPageUrl()))->toContain('units[0]=10')->toContain('sort=cheap');
});

it('speaks the page\'s language', function (string $locale, string $word) {
    $category = category('Каша', attributes: ['locale' => $locale]);
    product('А', $category, variants: [['units' => 5, 'price' => '1']]);
    product('Б', $category, variants: [['units' => 10, 'price' => '2']]);

    $this->get($category->publicUrl())->assertOk()->assertSee($word)->assertSee('5 упаков');
})->with([['uk', 'Спочатку дешевші'], ['ru', 'Сначала дешевле']]);

it('takes filters over a site\'s own columns', function () {
    Schema::table('shop_products', fn (Blueprint $table) => $table->string('brand')->nullable());
    Schema::table('shop_variants', fn (Blueprint $table) => $table->json('tastes')->nullable());
    config(['hata-shop.resources.products' => FilteredProducts::class]);
    $this->useAdminPanel(ShopAdminPanelProvider::class);
    foreach (['Oat' => 'Alpha', 'Corn' => 'Beta', 'Nut' => 'Alpha'] as $title => $brand) {
        Product::query()->where('title', $title)->update(['brand' => $brand]);
    }
    Variant::query()->where('units', 10)->update(['tastes' => json_encode(['honey', 'milk'])]);
    Variant::query()->where('units', 5)->update(['tastes' => json_encode(['honey'])]);

    expect(goodsIn($this->food, ['brand' => ['Alpha']]))->toBe(['Oat', 'Nut'])
        ->and(goodsIn($this->food, ['taste' => ['milk']]))->toBe(['Oat', 'Corn'])
        ->and(goodsIn($this->food, ['taste' => ['milk'], 'min' => '500']))->toBe([])
        ->and(offeredBy('brand', $this->food))->toBe(['Alpha' => 2, 'Beta' => 1])
        ->and(offeredBy('taste', $this->food, ['brand' => ['Alpha']]))->toBe(['With honey' => 2, 'milk' => 1]);
});

it('refuses a filter whose name in the address is taken', function (string $key) {
    expect(fn () => GoodsFilter::named([FieldFilter::make($key)]))->toThrow(InvalidArgumentException::class, $key);
})->with(['page', 'variant', 'q', 'sort', 'Bad key']);

it('does not cost more with more goods', function () {
    $few = queriesOf($this->food->publicUrl());
    foreach (range(1, 15) as $number) {
        product("More {$number}", $this->flakes, variants: [['units' => $number], ['units' => $number + 20]]);
    }

    expect(queriesOf($this->food->publicUrl()))->toBe($few)->toBeLessThanOrEqual(13);
});

class FilteredProducts extends ProductResource
{
    public function publicFilters(): array
    {
        return [
            ...parent::publicFilters(),
            'brand' => FieldFilter::make('brand')->label('Brand'),
            'taste' => FieldFilter::make('taste', 'tastes')->label('Taste')->ofVariant()->multiple()->options(['honey' => 'With honey']),
        ];
    }
}

class OrderedProducts extends ProductResource
{
    public function getPublicEloquentQuery(): Builder
    {
        return parent::getPublicEloquentQuery()->orderByDesc('title');
    }
}
