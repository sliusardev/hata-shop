<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The foreign key 000009 left out; MySQL and MariaDB index one themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('shop_order_events', fn (Blueprint $table) => $table->index('user_id'));
        }
    }

    public function down(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('shop_order_events', fn (Blueprint $table) => $table->dropIndex(['user_id']));
        }
    }
};
