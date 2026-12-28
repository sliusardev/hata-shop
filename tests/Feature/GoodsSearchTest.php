<?php

use Hata\Hata;
use HataShop\Models\Category;
use HataShop\Models\Product;
use HataShop\Search\GoodsSearch;
use HataShop\Shop;
use Illuminate\Database\Eloquent\Builder;

beforeEach(function () {
    useLanguages('en', 'uk', 'ru');
    $this->food = category('Food');
    $this->flakes = category('Flakes', $this->food);
    foundable('Oat flakes with honey', $this->flakes, [['units' => 10, 'price' => '100', 'sku' => 'OAT-10']]);
    foundable('Honey bar, oat', $this->food, [['units' => 5, 'price' => '20'], ['units' => 6, 'price' => '24', 'sku' => 'GONE-1', 'is_active' => false]]);
    foundable('100% nut_mix', $this->food, [['units' => 5, 'price' => '300']]);
});

/**
 * A product as the admin saves it: its title in the search index.
 *
 * @param  list<array<string, mixed>>  $variants
 */
function foundable(string $title, Category $category, array $variants = []): Product
{
    return product($title, $category, ['search_index' => mb_strtolower($title)], $variants);
}

/**
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function found(string $q, array $query = [], string $path = '/search'): array
{
    return shownTitles(test()->get($path.'?'.http_build_query(['q' => $q, ...$query]))->assertOk());
}

it('finds goods by every word of the title or by an article', function () {
    expect(found('oat'))->toBe(['Oat flakes with honey', 'Honey bar, oat'])
        ->and(found('HONEY oat'))->toBe(['Oat flakes with honey', 'Honey bar, oat'])
        ->and(found('oat nut'))->toBe([])
        ->and(found('oat-10'))->toBe(['Oat flakes with honey'])
        ->and(found('honey oat-1'))->toBe(['Oat flakes with honey'])
        // an article that is not sold
        ->and(found('gone-1'))->toBe([]);
});

it('puts the whole phrase first, unless another order is asked', function () {
    expect(found('honey bar'))->toBe(['Honey bar, oat'])
        ->and(found('bar, oat'))->toBe(['Honey bar, oat'])
        ->and(found('honey'))->toBe(['Oat flakes with honey', 'Honey bar, oat']);
    foundable('Honey oat', $this->food, [['price' => '500']]);

    expect(found('honey oat'))->toBe(['Honey oat', 'Oat flakes with honey', 'Honey bar, oat'])
        ->and(found('honey oat', ['sort' => 'cheap']))->toBe(['Honey bar, oat', 'Oat flakes with honey', 'Honey oat']);
});

it('takes the signs of a pattern as text', function () {
    expect(found('100%'))->toBe(['100% nut_mix'])
        ->and(found('nut_mix'))->toBe(['100% nut_mix'])
        ->and(found('%'))->toBe(['100% nut_mix'])
        ->and(found('nut%mix'))->toBe([])
        ->and(found("' or 1=1 --"))->toBe([]);
});

it('narrows and orders what it found, keeping the words', function () {
    expect(found('oat', ['units' => ['5']]))->toBe(['Honey bar, oat'])
        ->and(found('oat', ['kind' => [$this->food->id]]))->toBe(['Oat flakes with honey', 'Honey bar, oat']);

    $page = $this->get('/search?q=oat&units[]=5')->assertOk()->assertSee('<input type="hidden" name="q" value="oat">', false);
    $filter = $page->viewData('filter');
    expect($filter->clearUrl())->toEndWith('/search?q=oat')
        ->and($filter->chosen()[0]['url'])->toEndWith('/search?q=oat');
});

it('has pages that keep the words', function () {
    config(['hata-shop.catalogue.per_page' => 1]);

    expect(found('oat', ['page' => 2]))->toBe(['Honey bar, oat']);
    $this->get('/search?q=oat')->assertSee('q=oat&amp;page=2', false);
});

it('shows the box alone without a word, and says when nothing is found', function (mixed $q) {
    $page = $this->get('/search?'.http_build_query(['q' => $q]))->assertOk()->assertSee('type="search"', false);

    expect($page->viewData('records'))->toBeNull()->and($page->viewData('filter'))->toBeNull();
})->with([null, '', '   ', [['a', 'b']]]);

it('says when nothing is found, with the way to the catalogue', function () {
    $this->get('/search?q=zzz')->assertOk()->assertSee('Nothing was found for “zzz”')->assertSee('/catalog"', false);
});

it('takes a long text as its first words', function () {
    expect(found(str_repeat('oat ', 200)))->toBe(['Oat flakes with honey', 'Honey bar, oat'])
        ->and($this->get('/search?q='.urlencode(str_repeat('ї', 5000)))->assertOk()->viewData('q'))->toHaveLength(100);
    $this->get('/search?q=%ff%fe')->assertOk();
});

it('finds public goods of the page\'s language alone', function () {
    $food = category('Їжа', attributes: ['locale' => 'uk']);
    foundable('Oat ВІВСЯНІ пластівці', $food, [[]]);
    foundable('Oat hidden', $this->food, [[]])->update(['status' => 'draft']);

    expect(found('oat'))->toBe(['Oat flakes with honey', 'Honey bar, oat'])
        ->and(found('вівсяні', path: '/uk/poshuk'))->toBe(['Oat ВІВСЯНІ пластівці']);
});

it('finds a product made in code, without the admin', function () {
    product('Каша ГРЕЧАНА', category('Каші', attributes: ['locale' => 'uk']), variants: [[]]);

    expect(found('гречана', path: '/uk/poshuk'))->toBe(['Каша ГРЕЧАНА']);
});

it('is out of search engines, and links itself in the other languages', function () {
    $page = $this->get('/search?q=oat')->assertOk()->assertSee('noindex', false)->assertSee('/uk/poshuk', false)->assertDontSee('rel="canonical"', false);
    expect((string) $page->headers->get('Cache-Control'))->not->toContain('no-store');
});

it('has an address while it is on and the language has one', function () {
    expect(Shop::searchUrl())->toEndWith('/search');
    $this->get('/search/more')->assertNotFound();

    Hata::features()->switch(['goods-search' => false]);
    expect(Shop::searchUrl())->toBeNull();
    $this->get('/search?q=oat')->assertNotFound();

    Hata::features()->switch(['goods-search' => true]);
    config(['hata-shop.search_bases' => ['uk' => 'poshuk']]);
    expect(Shop::searchUrl())->toBeNull();
});

it('lets a site look the words up its own way', function () {
    app()->bind(GoodsSearch::class, fn () => new class implements GoodsSearch
    {
        public function narrow(Builder $goods, string $text): void
        {
            $goods->where($goods->qualifyColumn('title'), 'like', '%nut%');
        }

        public function order(Builder $goods, string $text): void {}
    });

    expect(found('anything'))->toBe(['100% nut_mix']);
});

it('costs a fixed number of queries', function () {
    $before = queriesOf('/search?q=oat');

    foreach (range(1, 10) as $n) {
        foundable("Oat {$n}", $this->flakes, [['units' => $n], ['units' => 100 + $n]]);
    }

    expect(queriesOf('/search?q=oat'))->toBe($before);
});
