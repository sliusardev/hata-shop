<?php

use HataShop\Enums\OrderStatus;
use HataShop\Models\Product;
use HataShop\Shop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->food = category('Food');
    $this->baby = category('Baby', $this->food);
    $this->drink = category('Drinks');
    $this->goods = fn (string $title, $category = null, array $attributes = [], array $variant = []): Product => product(
        $title,
        $category ?? $this->food,
        ['position' => Product::query()->count(), ...$attributes],
        [['price' => '10', ...$variant]],
    );
});

/** @return list<string> */
function titles(iterable $products): array
{
    return collect($products)->pluck('title')->all();
}

it('takes the goods of the category and below where none are picked', function () {
    $oats = ($this->goods)('Oats');
    ($this->goods)('Rice');
    ($this->goods)('Puree', $this->baby);
    ($this->goods)('Juice', $this->drink);
    ($this->goods)('Gone', variant: ['in_stock' => false]);
    ($this->goods)('Draft', attributes: ['status' => 'draft', 'published_at' => null]);

    expect(titles(Shop::related($oats)))->toBe(['Rice', 'Puree'])
        ->and(titles(Shop::related($oats, 1)))->toBe(['Rice']);
});

it('shows the picked ones, in the order of the pick, and the category\'s when none of them can be shown', function () {
    ($this->goods)('Rice');
    $juice = ($this->goods)('Juice', $this->drink);
    $gone = ($this->goods)('Gone', variant: ['in_stock' => false]);
    $oats = ($this->goods)('Oats', attributes: ['related' => [$juice->translation_group, $gone->translation_group, 'deleted-long-ago']]);

    expect(titles(Shop::related($oats)))->toBe(['Juice']);

    $oats->update(['related' => [$gone->translation_group]]);
    expect(titles(Shop::related($oats->fresh())))->toBe(['Rice']);
});

it('puts the marked first and fills with the most ordered of late', function () {
    $rarely = ($this->goods)('Rarely');
    $often = ($this->goods)('Often');
    $old = ($this->goods)('Old');
    $refused = ($this->goods)('Refused');
    $junk = ($this->goods)('Junk');
    ($this->goods)('Marked', attributes: ['is_featured' => true]);
    ($this->goods)('Never');
    $order = fn (Product $product, int $quantity) => placedOrder(['items' => [['id' => $product->variants()->value('id'), 'qty' => $quantity]], 'seenTotal' => $product->variants()->first()->price()->times($quantity)]);

    $order($rarely, 1);
    $order($often, 5);
    $order($old, 9)->forceFill(['created_at' => now()->subDays(91)])->save();
    $order($refused, 9)->forceFill(['status' => OrderStatus::Cancelled])->save();
    $order($junk, 9)->forceFill(['is_suspect' => true])->save();
    Cache::flush();

    expect(titles(Shop::popular()))->toBe(['Marked', 'Often', 'Rarely']);
});

it('asks the database the same for any number of goods, and the orders once an hour', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Shop::popular(12);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    ($this->goods)('One', attributes: ['is_featured' => true]);
    $count();
    $one = $count();
    foreach (['Two', 'Three', 'Four'] as $title) {
        ($this->goods)($title, attributes: ['is_featured' => true]);
    }

    expect($count())->toBe($one)
        ->and(collect(DB::getQueryLog())->pluck('query')->implode(' '))->not->toContain('shop_order_items');
});

it('shows them on the product\'s page and the catalogue\'s first', function () {
    $oats = ($this->goods)('Oats', attributes: ['is_featured' => true]);
    ($this->goods)('Rice');

    $this->get($oats->publicUrl())->assertOk()->assertSeeInOrder(['Related goods', 'Rice']);
    $this->get(list_url('shop-categories'))->assertOk()->assertSeeInOrder(['Best sellers', 'Oats']);
});

it('saves the picked goods for every language', function () {
    $juice = ($this->goods)('Juice', $this->drink);
    $oats = ($this->goods)('Oats');

    $saved = saveShopRecord('shop-products', ['title' => 'Oats', 'category_id' => $oats->category_id, 'related' => [$juice->translation_group]], $oats, children: ['variants' => [variantRow(['id' => $oats->variants()->value('id')])]]);

    expect($saved->fresh()->related)->toBe([$juice->translation_group]);
});

it('still saves a product whose picked one is gone', function () {
    shopUser();
    $juice = ($this->goods)('Juice', $this->drink);
    $oats = ($this->goods)('Oats', attributes: ['related' => [$juice->translation_group]]);
    $juice->delete();

    Livewire::test('hata::admin.resources.edit', ['resource' => 'shop-products', 'record' => $oats->id])
        ->set('data.title', 'Rolled oats')
        ->call('save')
        ->assertHasNoErrors();

    expect($oats->fresh()->title)->toBe('Rolled oats')->and($oats->fresh()->related)->toBe([]);
});

it('loads no more best sellers than it shows', function () {
    foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $title) {
        $product = ($this->goods)($title);
        placedOrder(['items' => [['id' => $product->variants()->value('id'), 'qty' => 1]], 'seenTotal' => $product->variants()->first()->price()]);
    }
    Cache::flush();
    $loaded = 0;
    Product::retrieved(function () use (&$loaded) {
        $loaded++;
    });

    expect(Shop::popular(2))->toHaveCount(2)->and($loaded)->toBe(2);
});
