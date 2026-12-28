<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The central live-rate system (Admin -> Live Rates & Bar Pricing).
 *
 *   rate_inputs   the raw market rate per tola the staff type in: 24K, 22K, 21K, 18K gold and 999 silver.
 *   bar_premiums  one premium per bar weight, for gold and for silver. The only place a bar premium lives.
 *   rate_audit    every change to a raw rate, the margin or a bar premium: who, when, before and after.
 *   users.rate_permissions  what each rate-staff account may change (JSON list); owners may change everything.
 *
 * Nothing here is removed or rewritten: products, orders and the older rate tables are untouched. The new system only
 * takes over once it is switched on (php artisan rates:adopt-central), and that can be reversed (rates:release-central).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rate_inputs')) {
            Schema::create('rate_inputs', function (Blueprint $table) {
                $table->id();
                $table->string('key', 20)->unique();          // gold_24k, gold_22k, gold_21k, gold_18k, silver_999
                $table->string('metal', 10);
                $table->string('label', 40);
                $table->decimal('raw_per_tola', 16, 2)->default(0);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('bar_premiums')) {
            Schema::create('bar_premiums', function (Blueprint $table) {
                $table->id();
                $table->string('metal', 10);                  // gold | silver
                $table->string('weight_key', 20);             // grams without trailing zeros: 1, 2.5, 11.664 ...
                $table->decimal('grams', 14, 4);
                $table->string('label', 40);
                $table->string('type', 10)->default('none');  // none | percent | fixed
                $table->decimal('value', 14, 6)->default(0);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['metal', 'weight_key']);
            });
        }

        if (! Schema::hasTable('rate_audit')) {
            Schema::create('rate_audit', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('scope', 20);                  // raw_rate | margin | bar_premium
                $table->string('subject', 60);                // gold_24k, margin_buy, gold:11.664 ...
                $table->string('label', 80);
                $table->string('before_value', 60)->nullable();
                $table->string('after_value', 60);
                $table->string('via', 10)->default('admin');
                $table->timestamps();
                $table->index(['scope', 'created_at']);
            });
        }

        if (! Schema::hasColumn('users', 'rate_permissions')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('rate_permissions')->nullable()->after('is_blocked');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'rate_permissions')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('rate_permissions'));
        }
        Schema::dropIfExists('rate_audit');
        Schema::dropIfExists('bar_premiums');
        Schema::dropIfExists('rate_inputs');
    }
};