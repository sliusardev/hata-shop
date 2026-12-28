<?php

use Hata\Hata;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the shop knows of a user as a buyer; the name and the email are the user's own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained((new (Hata::userModel()))->getTable())->cascadeOnDelete();
            $table->string('phone', 20)->nullable();
            $table->string('delivery_method', 64)->nullable();
            $table->json('delivery')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_customers');
    }
};
