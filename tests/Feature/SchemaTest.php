<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('has an index for every foreign key, on every database', function (string $table, string $column) {
    expect(collect(Schema::getIndexes($table))->contains(fn (array $index): bool => $index['columns'][0] === $column))->toBeTrue();
})->with([
    ['shop_order_items', 'order_id'],
    ['shop_order_items', 'variant_id'],
    ['shop_order_events', 'order_id'],
    ['shop_order_events', 'user_id'],
    ['shop_orders', 'user_id'],
    ['shop_orders', 'email'],
    ['shop_customers', 'user_id'],
    ['shop_products', 'category_id'],
    ['shop_categories', 'parent_id'],
]);

it('refers to the table of the site\'s own users', function () {
    $statements = DB::pretend(function (): void {
        config(['auth.providers.users.model' => ShopMember::class]);
        (require __DIR__.'/../../database/migrations/2026_12_23_000006_create_shop_order_events_table.php')->up();
    });

    expect(implode(' ', array_column($statements, 'query')))->toContain('members');
});

it('gives the orders their buyer and takes it back, over orders that are there', function () {
    // tables of its own beside the suite's, so nothing here ends the test's transaction
    $default = DB::getDefaultConnection();
    config(['database.connections.back' => ['prefix' => 'back_', 'prefix_indexes' => true] + config("database.connections.{$default}")]);
    DB::setDefaultConnection('back');

    try {
        Schema::create('users', fn (Blueprint $table) => $table->id());
        Schema::create('shop_orders', function (Blueprint $table) {
            $table->id();
            $table->string('email')->nullable();
        });
        DB::table('shop_orders')->insert([['email' => 'Vira@Example.com'], ['email' => null]]);
        $migration = require __DIR__.'/../../database/migrations/2026_12_28_000012_give_shop_orders_a_buyer.php';

        $migration->up();
        $migration->down();
        expect(Schema::getColumnListing('shop_orders'))->toBe(['id', 'email']);

        $migration->up();
        expect(Schema::hasColumn('shop_orders', 'user_id'))->toBeTrue()
            ->and(DB::table('shop_orders')->orderBy('id')->pluck('email')->all())->toBe(['vira@example.com', null]);
    } finally {
        Schema::dropIfExists('shop_orders');
        Schema::dropIfExists('users');
        DB::setDefaultConnection($default);
        DB::purge('back');
    }
});

class ShopMember extends User
{
    protected $table = 'members';
}
