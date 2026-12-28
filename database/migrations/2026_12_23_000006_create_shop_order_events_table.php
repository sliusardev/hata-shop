<?php

use Hata\Hata;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->string('type', 64);
            $table->json('data')->nullable();
            // the site's own user model, whatever its table
            $table->foreignId('user_id')->nullable()->constrained((new (Hata::userModel()))->getTable())->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_order_events');
    }
};
