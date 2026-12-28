<?php

use HataShop\Filters\GoodsFilter;
use HataShop\Filters\Offer;

beforeEach(function () {
    useLanguages('en', 'uk', 'ru');
    $this->shoes = category('Shoes');
    $this->boots = category('Boots', $this->shoes);
    $this->color = characteristic(['en' => 'Colour'], options: ['Black' => '#000000', 'White' => '#ffffff', 'Red' => null], attributes: ['is_multiple' => true]);
    $this->size = characteristic(['en' => 'Size'], options: ['42' => null, '43' => null], attributes: ['of_variant' => true]);
    $this->height = characteristic(['en' => 'Height'], 'number', attributes: ['unit' => ['en' => 'cm']]);
    $this->warm = characteristic(['en' => 'Warm'], 'flag');
    product('Alpha', $this->boots, ['characteristics' => [$this->color->id => ['black', 'white'], $this->height->id => '10.5', $this->warm->id => true]], [
        ['price' => '100', 'characteristics' => [$this->size->id => ['42']]],
        ['price' => '900', 'characteristics' => [$this->size->id => ['43']]],
    ]);
    product('Beta', $this->boots, ['characteristics' => [$this->color->id => ['black'], $this->height->id => '20']], [['price' => '500', 'characteristics' => [$this->size->id => ['43']]]]);
    product('Gamma', $this->shoes, variants: [['price' => '50', 'is_active' => true], ['price' => '60', 'is_active' => false, 'characteristics' => [$this->size->id => ['42']]]]);
});

/**
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function shoesWith(array $query): array
{
    return shownTitles(test()->get(test()->shoes->publicUrl().'?'.http_build_query($query))->assertOk());
}

/**
 * @param  array<string, mixed>  $query
 */
function shoeOffer(string $key, array $query = []): ?Offer
{
    $filter = test()->get(test()->shoes->publicUrl().'?'.http_build_query($query))->assertOk()->viewData('filter');
    expect($filter)->toBeInstanceOf(GoodsFilter::class);

    return array_find($filter->offered(), fn (Offer $offer): bool => $offer->key === $key);
}

it('narrows by each kind', function () {
    expect(shoesWith(['colour' => ['white']]))->toBe(['Alpha'])
        ->and(shoesWith(['colour' => ['white', 'black']]))->toBe(['Alpha', 'Beta'])
        ->and(shoesWith(['height' => ['min' => '11']]))->toBe(['Beta'])
        ->and(shoesWith(['height' => ['min' => '20', 'max' => '10,5']]))->toBe(['Alpha', 'Beta'])
        ->and(shoesWith(['warm' => '1']))->toBe(['Alpha'])
        // a variant that is not sold is no answer
        ->and(shoesWith(['size' => ['42']]))->toBe(['Alpha'])
        ->and(shoesWith(['size' => ['43'], 'colour' => ['black'], 'warm' => '1']))->toBe(['Alpha']);
});

it('asks one variant for everything that differs by variant', function () {
    expect(shoesWith(['size' => ['43'], 'max' => '500']))->toBe(['Beta'])
        ->and(shoesWith(['size' => ['42'], 'max' => '500']))->toBe(['Alpha']);
});

it('offers the values there are with the goods each would give', function () {
    $counts = fn (string $key, array $query = []): ?array => ($offer = shoeOffer($key, $query)) === null ? null : array_column($offer->options, 'count', 'label');

    expect($counts('colour'))->toBe(['Black' => 2, 'White' => 1])
        ->and($counts('size'))->toBe(['42' => 1, '43' => 2])
        ->and($counts('size', ['colour' => ['white']]))->toBe(['42' => 1, '43' => 1])
        // its own choice does not empty the others
        ->and($counts('colour', ['colour' => ['white']]))->toBe(['Black' => 2, 'White' => 1])
        ->and($counts('warm'))->toBe([(string) __('hata-shop::shop.characteristics.yes') => 1]);

    $height = shoeOffer('height');
    expect([$height->lowest, $height->highest, $height->unit, $height->fromName, $height->toName])->toBe(['10.5', '20', 'cm', 'height[min]', 'height[max]'])
        ->and(array_column(shoeOffer('colour')->options, 'color', 'value'))->toBe(['black' => '#000000', 'white' => '#ffffff']);
});

it('leaves out what a category\'s goods no more have, and what is no filter', function () {
    $dishes = category('Dishes');
    $this->color->update(['categories' => [$dishes->translation_group]]);
    $this->warm->update(['is_filter' => false]);

    expect(shoeOffer('colour'))->toBeNull()
        ->and(shoeOffer('warm'))->toBeNull()
        ->and(shoesWith(['warm' => '1']))->toBe(['Alpha', 'Beta', 'Gamma']);
});

it('takes a crafted address for nothing', function (array $query) {
    expect(shoesWith($query))->toBe(['Alpha', 'Beta', 'Gamma']);
})->with([
    'a word for a list' => [['height' => 'x', 'warm' => ['1']]],
    'unknown values' => [['colour' => ['zzz', ['deep' => 'x']]]],
    'hundreds of values' => [['colour' => array_map(fn (int $n): string => "v{$n}", range(1, 400))]],
    'numbers that are none' => [['height' => ['min' => '1e9', 'max' => str_repeat('9', 40)]]],
    'numbers in a list' => [['height' => ['min' => ['1'], 'max' => ['x' => '2']]]],
]);

it('costs the same number of queries however many characteristics there are', function () {
    $url = $this->shoes->publicUrl();
    $before = queriesOf($url);

    foreach (range(1, 5) as $n) {
        $more = characteristic(['en' => "More {$n}"], options: ['A' => null, 'B' => null]);
        product("P{$n}", $this->shoes, ['characteristics' => [$more->id => ['a']]], [[]]);
        product("Q{$n}", $this->shoes, ['characteristics' => [$more->id => ['b']]], [[]]);
    }

    expect(queriesOf($url))->toBe($before);
});
