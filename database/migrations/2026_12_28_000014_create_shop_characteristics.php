<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_characteristics', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            // by content language
            $table->json('name');
            $table->string('kind', 20);
            $table->json('unit')->nullable();
            // a list of `key`, `name` by language, `color`
            $table->json('options')->nullable();
            $table->boolean('is_multiple')->default(false);
            $table->boolean('of_variant')->default(false);
            // the categories' groups of translations; null is every category
            $table->json('categories')->nullable();
            $table->boolean('is_shown')->default(true);
            $table->boolean('is_filter')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // what the goods have, as a filter looks it up; the products and the variants hold it themselves
        Schema::create('shop_characteristic_index', function (Blueprint $table) {
            $table->id();
            $table->foreignId('characteristic_id')->constrained('shop_characteristics')->cascadeOnDelete();
            $table->ulid('product_group');
            $table->foreignId('variant_id')->nullable()->constrained('shop_variants')->cascadeOnDelete();
            $table->string('value', 60)->nullable();
            $table->decimal('number', 15, 3)->nullable();
            $table->index(['characteristic_id', 'value', 'product_group'], 'shop_characteristic_index_value');
            $table->index(['product_group', 'variant_id'], 'shop_characteristic_index_goods');
            $table->index('variant_id', 'shop_characteristic_index_variant');
        });

        Schema::table('shop_products', fn (Blueprint $table) => $table->json('characteristics')->nullable());
        Schema::table('shop_variants', fn (Blueprint $table) => $table->json('characteristics')->nullable());
    }

    public function down(): void
    {
        Schema::table('shop_variants', fn (Blueprint $table) => $table->dropColumn('characteristics'));
        Schema::table('shop_products', fn (Blueprint $table) => $table->dropColumn('characteristics'));
        Schema::dropIfExists('shop_characteristic_index');
        Schema::dropIfExists('shop_characteristics');
    }
};
