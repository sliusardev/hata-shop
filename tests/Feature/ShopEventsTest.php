<?php

use HataShop\Models\Order;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->product = product('Oats', category('Food'), [], [['price' => '120.50', 'units' => 10, 'sku' => 'OA-10'], ['price' => '280', 'units' => 25]]);
    [$this->small, $this->large] = $this->product->variants->all();
});

it('describes the chosen variant on a product\'s page', function () {
    preg_match('~<script type="application/json" data-shop-view>(.*?)</script>~s', (string) $this->get($this->product->publicUrl())->assertOk()->getContent(), $found);

    expect(json_decode($found[1] ?? 'null', true))->toBe([
        'currency' => 'UAH',
        'value' => 120.5,
        'items' => [['item_id' => 'OA-10', 'item_name' => 'Oats', 'item_variant' => 'Box of 10 packs', 'price' => 120.5, 'quantity' => 1]],
    ]);
});

it('gives the browser the sku of each line', function () {
    $items = ask('quote', ['items' => [['id' => $this->small->id, 'qty' => 1], ['id' => $this->large->id, 'qty' => 1]]])->assertOk()->json('items');

    expect(array_column($items, 'sku'))->toBe(['OA-10', null]);
});

it('answers an order with what was bought and nothing of the buyer', function () {
    $form = orderForm($this->large, 2, ['name' => 'Ann Buyer', 'email' => 'ann@example.com', 'comment' => 'Ring twice']);
    $answer = ask('orders', $form)->assertCreated();
    $order = Order::query()->sole();

    expect($answer->json('purchase'))->toEqual([
        'transaction_id' => (string) $order->number,
        'currency' => 'UAH',
        'value' => 560,
        'items' => [['item_id' => (string) $this->large->id, 'item_name' => 'Oats', 'item_variant' => 'Box of 25 packs', 'price' => 280, 'quantity' => 2]],
    ])->and($answer->getContent())->not->toContain('Ann', 'ann@example.com', '380671234567', 'Kyiv', 'Ring');

    // the same answer to the same key, so a lost one is not a lost purchase
    expect(ask('orders', $form)->assertCreated()->json('purchase.transaction_id'))->toBe((string) $order->number);
});
