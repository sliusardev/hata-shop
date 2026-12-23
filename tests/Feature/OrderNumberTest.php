<?php

use HataShop\Models\Order;
use HataShop\Support\OrderNumbers;
use Illuminate\Support\Facades\DB;

function orderNumbered(int $number): void
{
    Order::query()->create([
        'number' => $number, 'token' => "token{$number}", 'idempotency_key' => fake()->uuid(), 'status' => 'new', 'source' => 'cart',
        'locale' => 'en', 'name' => 'Ann', 'phone' => '+380671234567', 'currency' => 'UAH', 'total' => '1',
    ]);
}

it('continues the numbering from a given number', function () {
    $this->artisan('hata:shop-order-number', ['next' => 1500])->assertSuccessful();

    expect(app(OrderNumbers::class)->take())->toBe(1500)->and(app(OrderNumbers::class)->take())->toBe(1501);
});

it('never goes back to a number an order has', function (string $next) {
    orderNumbered(1500);

    $this->artisan('hata:shop-order-number', ['next' => $next])->assertFailed();

    expect(DB::table('shop_sequences')->value('next_number'))->toEqual(1);
})->with(['1500', '7', '0', '-5', 'ten']);

it('goes on after the last order when its row is gone', function () {
    orderNumbered(41);
    DB::table('shop_sequences')->delete();

    expect(app(OrderNumbers::class)->take())->toBe(42)->and(app(OrderNumbers::class)->take())->toBe(43);
});
