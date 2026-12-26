<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who changed which premium, and when (Admin -> Rate premium and the phone page). One row per line per save, holding the
 * buy and sell premium before and after and the final rates that resulted. Nothing is ever edited or deleted from it by
 * the app; it is the record of the daily rate updates when several people do them from their phones.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rate_premium_changes')) {
            return;
        }

        Schema::create('rate_premium_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('metal_rate_id')->nullable()->constrained('metal_rates')->nullOnDelete();
            $table->string('key', 80);
            $table->string('metal', 20);
            $table->string('label', 120);
            $table->string('buy_type_before', 10)->nullable();
            $table->decimal('buy_value_before', 14, 6)->nullable();
            $table->string('buy_type', 10);
            $table->decimal('buy_value', 14, 6);
            $table->string('sell_type_before', 10)->nullable();
            $table->decimal('sell_value_before', 14, 6)->nullable();
            $table->string('sell_type', 10);
            $table->decimal('sell_value', 14, 6);
            $table->decimal('final_buy', 14, 2)->nullable();
            $table->decimal('final_sell', 14, 2)->nullable();
            $table->string('via', 10)->default('admin');   // admin | phone
            $table->timestamps();
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_premium_changes');
    }
};
