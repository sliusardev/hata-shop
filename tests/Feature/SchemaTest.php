<?php

use App\Models\User;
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

class ShopMember extends User
{
    protected $table = 'members';
}
