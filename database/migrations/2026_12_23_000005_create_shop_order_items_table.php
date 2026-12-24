<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('shop_variants')->nullOnDelete();
            // what was sold, as it was then: a later change of the product changes no order
            $table->string('title');
            $table->string('variant_name')->nullable();
            $table->string('sku')->nullable();
            $table->text('url')->nullable();
            $table->decimal('unit_price', 12, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('total', 18, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_order_items');
    }
};
