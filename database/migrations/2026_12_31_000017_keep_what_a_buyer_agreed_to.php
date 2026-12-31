<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_orders', function (Blueprint $table) {
            // the pages an order named under its button, and when it was placed by them
            $table->timestamp('terms_accepted_at')->nullable();
            $table->json('terms')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shop_orders', fn (Blueprint $table) => $table->dropColumn(['terms_accepted_at', 'terms']));
    }
};
