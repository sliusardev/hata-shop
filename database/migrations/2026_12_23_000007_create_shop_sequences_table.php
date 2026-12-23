<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_sequences', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->unsignedBigInteger('next_number');
        });

        DB::table('shop_sequences')->insert(['key' => 'orders', 'next_number' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_sequences');
    }
};
