<?php

use Hata\Hata;

beforeEach(function () {
    useLanguages('en', 'uk');
    $this->variant = product('Oats', category('Food'), [], [['price' => '120.50', 'units' => 10]])->variants[0];
});

it('answers with current prices, drawn lines and no cookie', function () {
    $response = ask('quote', ['items' => [['id' => $this->variant->id, 'qty' => '2', 'price' => '1', 'title' => 'Forged'], ['id' => 999999, 'qty' => 1]], 'total' => '1'])
        ->assertOk()
        ->assertJson(['gone' => [999999], 'count' => 2, 'total' => '241.00'])
        ->assertJsonPath('items.0.title', 'Oats')
        ->assertJsonPath('items.0.price', '120.50')
        ->assertHeaderMissing('Set-Cookie');

    expect($response->json('html'))->toContain('Oats', 'Box of 10 packs')->not->toContain('Forged')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('speaks the language of its address', function () {
    expect(ask('quote', ['items' => [['id' => $this->variant->id, 'qty' => 1]]], 'uk')->assertOk()->json('items.0.variant'))->toBe('Ящик, 10 упаковок');

    ask('quote', ['items' => []], 'pl')->assertNotFound();
});

it('refuses another site\'s request', function (array $headers) {
    ask('quote', ['items' => []], 'en', $headers)->assertForbidden();
})->with([
    'cross-site' => [['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'http://localhost']],
    'a foreign origin' => [['Origin' => 'https://evil.example']],
    'another port' => [['Origin' => 'http://localhost:8080']],
    'no word of it' => [[]],
]);

it('takes a browser that names only the origin, and only JSON', function () {
    ask('quote', ['items' => []], 'en', ['Origin' => 'http://localhost'])->assertOk()->assertJson(['count' => 0, 'total' => '0.00']);

    $this->post('/_shop/en/quote', ['items' => []], ['Sec-Fetch-Site' => 'same-origin'])->assertForbidden();
});

it('refuses lines no cart has', function (mixed $items) {
    ask('quote', ['items' => $items])->assertUnprocessable()->assertJsonStructure(['errors' => ['items']]);
})->with([
    'none' => [null],
    'a word' => ['x'],
    'not a list of lines' => [[1, 2]],
    'zero' => [[['id' => 1, 'qty' => 0]]],
    'too many' => [[['id' => 1, 'qty' => 1000]]],
    'a power' => [[['id' => 1, 'qty' => '1e2']]],
    'an array' => [[['id' => [1], 'qty' => 1]]],
    'a fraction' => [[['id' => 1, 'qty' => 1.5]]],
    '51 lines' => [fn () => array_map(fn (int $id): array => ['id' => $id, 'qty' => 1], range(1, 51))],
]);

it('works while the cart or the quick order is on', function () {
    Hata::features()->switch(['cart' => false]);
    ask('quote', ['items' => []])->assertOk();

    Hata::features()->switch(['quick-order' => false]);
    ask('quote', ['items' => []])->assertNotFound();
});
