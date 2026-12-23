<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_variants', function (Blueprint $table) {
            $table->id();
            // the products' translation_group: no foreign key, since a group is not a row; Hata deletes the variants
            // with the group's last product
            $table->ulid('product_group')->index();
            $table->string('sku')->nullable()->unique();
            $table->unsignedInteger('units')->nullable();
            $table->string('label')->nullable();
            $table->decimal('price', 12, 2);
            $table->decimal('old_price', 12, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_variants');
    }
};
