<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_products', function (Blueprint $table) {
            // the translation groups of the goods picked by hand, one list for all languages
            $table->json('related')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shop_products', fn (Blueprint $table) => $table->dropColumn('related'));
    }
};
