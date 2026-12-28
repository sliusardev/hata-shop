<?php

use Hata\Hata;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who placed the order, when they were signed in. An account goes, its orders stay. Emails are compared, so they are stored
 * in lower case from now on, and the old ones become so.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_orders', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->index()->constrained((new (Hata::userModel()))->getTable())->nullOnDelete();
            $table->index('email');
        });

        DB::table('shop_orders')->whereNotNull('email')->update(['email' => DB::raw('lower(email)')]);
    }

    public function down(): void
    {
        Schema::table('shop_orders', function (Blueprint $table) {
            $table->dropIndex(['email']);
            $table->dropForeign(['user_id']);
            // SQLite does not drop a column that is indexed
            $table->dropIndex(['user_id']);
            $table->dropColumn('user_id');
        });
    }
};
