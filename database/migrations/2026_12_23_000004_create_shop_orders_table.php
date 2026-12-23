<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('number')->unique();
            // the thank-you page's address, in lower case
            $table->string('token', 26)->unique();
            $table->uuid('idempotency_key')->unique();
            $table->string('status', 20)->index();
            $table->string('source', 20);
            $table->string('locale', 20);
            $table->string('name', 120);
            $table->string('phone', 20)->index();
            $table->string('email')->nullable();
            $table->string('delivery_method', 64)->nullable();
            $table->json('delivery')->nullable();
            $table->string('payment_method', 64)->nullable();
            $table->text('comment')->nullable();
            $table->string('currency', 3);
            // wider than a price: 50 lines of 999 at the highest one
            $table->decimal('total', 18, 2);
            $table->text('manager_note')->nullable();
            $table->text('page_url')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_orders');
    }
};
