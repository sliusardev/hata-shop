<?php

use Hata\Hata;
use HataShop\Models\Order;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    useLanguages('en', 'uk', 'ru');
    $this->variant = product('Oats', category('Food'), [], [['price' => '120.50', 'units' => 10]])->variants[0];
});

it('stores the order at the server\'s prices, without a session', function () {
    $form = orderForm($this->variant, 2, ['email' => 'ann@example.com', 'comment' => "Ring\r\ntwice\0", 'number' => 77, 'status' => 'completed', 'manager_note' => 'x']);
    $form['items'][0] += ['price' => '0.01', 'title' => 'Forged', 'total' => '0.02'];

    $response = ask('orders', $form, 'en', ['Sec-Fetch-Site' => 'same-origin', 'Referer' => 'http://localhost/cart/checkout?x=1'])
        ->assertCreated()->assertHeaderMissing('Set-Cookie');
    $order = Order::query()->with('items')->sole();

    expect($order->only(['number', 'total', 'phone', 'email', 'comment', 'manager_note', 'page_url', 'source']))->toBe([
        'number' => 1, 'total' => '241.00', 'phone' => '+380671234567', 'email' => 'ann@example.com', 'comment' => "Ring\ntwice",
        'manager_note' => null, 'page_url' => 'http://localhost/cart/checkout', 'source' => 'cart',
    ])
        ->and($order->status->value)->toBe('new')
        ->and($order->items[0]->title)->toBe('Oats')
        ->and($response->json('url'))->toEndWith("/cart/{$order->token}");
});

it('keeps an order whose trap is filled, marked, since a browser\'s autofill may do it too', function () {
    $url = ask('orders', orderForm($this->variant, 1, ['_gotcha' => 'http://spam.example']))->assertCreated()->json('url');
    $order = Order::query()->sole();

    expect($url)->toEndWith("/cart/{$order->token}")->and($order->is_suspect)->toBeTrue()->and($order->looksLikeSpam())->toBeTrue()
        ->and(json_encode($order->getAttributes()))->not->toContain('spam.example');

    ask('orders', orderForm($this->variant))->assertCreated();
    expect(Order::query()->latest('id')->first()->is_suspect)->toBeFalse();
});

it('hides the trap from the browser\'s autofill', function () {
    expect(file_get_contents(dirname(__DIR__, 2).'/resources/views/site/partials/order-form.blade.php'))->toMatch('~<div hidden>\s*<label[^>]*>.*?</label>\s*<input[^>]*name="_gotcha"~s');
});

it('names what is wrong in the visitor\'s language', function (array $changes, string $field, string $message) {
    ask('orders', orderForm($this->variant, 1, $changes), 'ru')->assertUnprocessable()->assertJsonPath('errors', [$field => $message]);

    expect(Order::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => '  '], 'name', 'Укажите имя'],
    'a long name' => [['name' => str_repeat('я', 121)], 'name', 'Слишком длинный текст'],
    'a name that is a list' => [['name' => ['x']], 'name', 'Неправильное значение'],
    'no phone' => [['phone' => ''], 'phone', 'Укажите номер телефона, чтобы мы могли позвонить'],
    'a wrong phone' => [['phone' => '12345'], 'phone', 'Проверьте номер телефона: похоже, в нём ошибка'],
    'a wrong email' => [['email' => 'a@b'], 'email', 'Проверьте email: похоже, в нём ошибка'],
    'a long comment' => [['comment' => str_repeat('x', 2001)], 'comment', 'Слишком длинный текст'],
    'a forged method' => [['delivery_method' => 'pigeon'], 'delivery_method', 'Выберите способ доставки'],
    'a method that is a list' => [['delivery_method' => ['nova-poshta']], 'delivery_method', 'Выберите способ доставки'],
    'nothing ordered' => [['items' => 'x'], 'items', 'Проверьте товары и их количество'],
    'a total that is no amount' => [['total' => '120,50'], 'total', 'Неправильное значение'],
    'a key that is none' => [['key' => 'x'], 'key', 'Неправильное значение'],
]);

it('names a wrong field of the delivery', function () {
    $errors = ask('orders', orderForm($this->variant, 1, ['delivery' => ['city' => str_repeat('x', 301)]]))->assertUnprocessable()->json('errors');

    expect($errors)->toBe(['delivery.city' => 'Too long']);
});

it('asks to confirm when a price has changed', function () {
    $form = orderForm($this->variant);
    $this->variant->update(['price' => '130']);

    ask('orders', $form)->assertConflict()->assertJsonPath('quote.total', '130.00');
    expect(Order::query()->count())->toBe(0);

    ask('orders', [...$form, 'total' => '130.00'])->assertCreated();
});

it('answers a sending again with the order it made', function () {
    $form = orderForm($this->variant);
    $url = ask('orders', $form)->json('url');
    $this->variant->update(['price' => '130']);

    expect(ask('orders', $form)->assertCreated()->json('url'))->toBe($url)->and(Order::query()->count())->toBe(1);
});

it('takes corrected contacts from a sending again while the order is new', function () {
    $form = orderForm($this->variant, 1, ['delivery' => ['city' => 'Kyiv', 'branch' => 'No. 5']]);
    $url = ask('orders', $form)->json('url');
    ask('orders', $form)->assertCreated();
    expect(Order::query()->sole()->events()->count())->toBe(1);

    $corrected = [...$form, 'phone' => '0501112233', 'delivery' => ['city' => 'Lviv', 'branch' => 'No. 5']];
    config(['hata-shop.delivery' => ['ukrposhta']]);
    expect(ask('orders', $corrected)->assertCreated()->json('url'))->toBe($url);
    $order = Order::query()->sole();
    expect($order->phone)->toBe('+380501112233')
        ->and($order->delivery['city'])->toBe('Lviv')
        ->and($order->events->pluck('type')->all())->toBe(['placed', 'corrected'])
        ->and($order->events[1]->data)->toEqual(['phone' => '+380671234567', 'delivery' => ['city' => 'Kyiv', 'branch' => 'No. 5']]);

    ask('orders', [...$form, 'phone' => '12'])->assertUnprocessable()->assertJsonPath('errors.phone', 'Check the phone: it looks wrong');
    $order->update(['status' => 'confirmed']);
    expect(ask('orders', $form)->assertCreated()->json('url'))->toBe($url)
        ->and($order->fresh()->phone)->toBe('+380501112233');
});

it('takes five orders in ten minutes, refused attempts aside', function () {
    foreach (range(1, 10) as $attempt) {
        ask('orders', orderForm($this->variant, 1, ['name' => '']))->assertUnprocessable();
    }

    foreach (range(1, 5) as $attempt) {
        ask('orders', $last = orderForm($this->variant))->assertCreated();
    }

    ask('orders', orderForm($this->variant))->assertTooManyRequests();
    // the last answer was lost: sent again it is not a sixth order
    ask('orders', $last)->assertCreated();
    ask('orders', [...$last, 'name' => 'Bob'])->assertTooManyRequests();

    $this->travel(11)->minutes();
    ask('orders', orderForm($this->variant))->assertCreated();
});

it('stores nothing in a language without a cart', function () {
    useLanguages('en', 'de');

    ask('orders', orderForm($this->variant), 'de')->assertNotFound();
    expect(Order::query()->count())->toBe(0);
});

it('closes each entrance with its feature', function () {
    Hata::features()->switch(['cart' => false]);
    ask('orders', orderForm($this->variant))->assertNotFound();
    ask('orders', orderForm($this->variant, 1, ['source' => 'quick']))->assertCreated();

    Hata::features()->switch(['cart' => true, 'quick-order' => false]);
    ask('orders', orderForm($this->variant, 1, ['source' => 'quick']))->assertNotFound();
    ask('orders', orderForm($this->variant))->assertCreated();
});

it('says that a phone looks wrong when one was typed', function () {
    ask('orders', orderForm($this->variant, 1, ['phone' => '12345']))->assertUnprocessable()
        ->assertJsonPath('errors.phone', 'Check the phone: it looks wrong');
    ask('orders', orderForm($this->variant, 1, ['phone' => '']))->assertUnprocessable()
        ->assertJsonPath('errors.phone', 'Enter a phone number so that we can call you');
});

it('holds everyone together to a ceiling of orders a minute', function () {
    config(['hata-shop.max_orders_per_minute' => 2]);
    $from = fn (string $ip) => test()->withServerVariables(['REMOTE_ADDR' => $ip]);

    $from('203.0.113.1');
    ask('orders', orderForm($this->variant))->assertCreated();
    $from('198.51.100.1');
    ask('orders', $last = orderForm($this->variant))->assertCreated();
    $from('192.0.2.1');
    Log::spy();
    ask('orders', orderForm($this->variant))->assertTooManyRequests()->assertJsonPath('message', 'Many orders are coming in right now. Try again in a minute or call us.');
    ask('orders', orderForm($this->variant))->assertTooManyRequests();
    // the shop can learn of it, once a minute
    Log::shouldHaveReceived('warning')->once();
    // a lost answer is given again all the same, and the contacts are corrected: it is no new order
    ask('orders', $last)->assertCreated();
    ask('orders', [...$last, 'phone' => '0501112233'])->assertCreated();
    expect(Order::query()->count())->toBe(2)->and(Order::query()->latest('id')->first()->phone)->toBe('+380501112233');

    $this->travel(61)->seconds();
    ask('orders', orderForm($this->variant))->assertCreated();
});

it('checks a repeat by the rules of the method the order has, though it is switched off', function () {
    $form = orderForm($this->variant);
    ask('orders', $form)->assertCreated();
    config(['hata-shop.delivery' => ['ukrposhta']]);

    ask('orders', [...$form, 'delivery' => ['city' => str_repeat('x', 100000), 'branch' => '']])->assertUnprocessable();
    expect(Order::query()->sole()->delivery['city'])->toBe('Kyiv');
});
