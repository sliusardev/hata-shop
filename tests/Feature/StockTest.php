<?php

use HataShop\Actions\ChangeOrderGoods;
use HataShop\Cart\Quote;
use HataShop\Models\Order;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->product = product('Flakes', category('Food'), [], [
        ['units' => 10, 'price' => '120', 'in_stock' => false],
        ['units' => 25, 'price' => '280'],
    ]);
    [$this->out, $this->in] = $this->product->variants->all();
});

it('does not sell what is not in stock', function () {
    $quote = Quote::of([['id' => $this->out->id, 'qty' => 1], ['id' => $this->in->id, 'qty' => 1]], 'en');

    expect($quote->gone)->toBe([$this->out->id])
        ->and($quote->lines->pluck('variant.id')->all())->toBe([$this->in->id]);

    ask('orders', orderForm($this->out))->assertConflict();
    expect(Order::query()->count())->toBe(0);
});

it('lets a manager add it to an order all the same', function () {
    $order = placedOrder(['items' => [['id' => $this->in->id, 'qty' => 2]], 'seenTotal' => $this->in->price()->times(2)]);
    $line = $order->items()->firstOrFail();

    $action = app(ChangeOrderGoods::class);
    $action->handle($order, [['item' => (string) $line->variant_id, 'qty' => 2], ['item' => (string) $this->out->id, 'qty' => 1]], shopUser()->id, $action->fingerprint($order));

    expect($order->items()->pluck('variant_id')->all())->toContain($this->out->id);
});

it('opens on a variant in stock and shows the other marked, with no way to buy it', function () {
    $this->get($this->product->publicUrl())->assertOk()
        ->assertSee('data-shop-add="'.$this->in->id.'"', false)
        ->assertSee('Out of stock');

    $this->get($this->product->publicUrl()."?variant={$this->out->id}")->assertOk()
        ->assertDontSee('data-shop-add=', false)
        ->assertDontSee('data-shop-buy=', false)
        ->assertDontSee('data-shop-dialog', false)
        ->assertSee('Out of stock');
});

it('tells search engines which offer is out of stock', function () {
    expect(array_column(productSchema($this->get($this->product->publicUrl()))['offers'], 'availability'))
        ->toBe(['https://schema.org/OutOfStock', 'https://schema.org/InStock']);
});

it('says so of a product with nothing in stock, on its card and page', function () {
    $this->in->update(['in_stock' => false]);
    $product = $this->product->fresh();

    expect($product->priceLine())->toBe('Out of stock')->and($product->defaultVariant()?->id)->toBe($this->out->id);
    $this->get($product->category->publicUrl())->assertOk()->assertSee('Out of stock');
});

it('sorts by the price of what is in stock, with nothing in stock last', function () {
    $category = $this->product->category;
    $this->in->update(['price' => '900']);
    product('Rice', $category, ['position' => 1], [['price' => '100']]);
    product('Gone', $category, ['position' => 2], [['price' => '1', 'in_stock' => false]]);

    expect(shownTitles($this->get($category->publicUrl().'?sort=cheap')->assertOk()))->toBe(['Rice', 'Flakes', 'Gone'])
        ->and(shownTitles($this->get($category->publicUrl().'?sort=dear')->assertOk()))->toBe(['Flakes', 'Rice', 'Gone']);
});
