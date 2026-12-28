<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MySQL and MariaDB index a foreign key themselves; PostgreSQL and SQLite do not.
 */
return new class extends Migration
{
    private const array COLUMNS = [
        'shop_order_items' => ['order_id', 'variant_id'],
        'shop_order_events' => ['order_id'],
        'shop_products' => ['category_id'],
        'shop_categories' => ['parent_id'],
    ];

    public function up(): void
    {
        $this->each(fn (Blueprint $table, string $column) => $table->index($column));
    }

    public function down(): void
    {
        $this->each(fn (Blueprint $table, string $column) => $table->dropIndex([$column]));
    }

    private function each(Closure $change): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::COLUMNS as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns, $change): void {
                foreach ($columns as $column) {
                    $change($table, $column);
                }
            });
        }
    }
};
