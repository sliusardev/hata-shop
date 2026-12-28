<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_orders', fn (Blueprint $table) => $table->searchable());

        // the orders already there are found as the new ones are; written out here, so the model may change
        DB::table('shop_orders')->select(['id', 'number', 'name', 'phone'])->chunkById(200, function ($orders): void {
            foreach ($orders as $order) {
                DB::table('shop_orders')->where('id', $order->id)->update(['search_index' => mb_strtolower("{$order->number} {$order->name} {$order->phone}")]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('shop_orders', fn (Blueprint $table) => $table->dropColumn('search_index'));
    }
};
