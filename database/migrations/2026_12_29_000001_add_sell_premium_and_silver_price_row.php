<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two additions to the live rates board (nothing existing is changed or deleted):
 *
 *  1. A premium on the SELL rate as well as the buy rate (Admin -> Rate premium). The new columns default to "no premium",
 *     so every sell rate stays exactly as it is until the owner sets one.
 *  2. A "Silver price (not bar)" row, the silver counterpart of the Rawa gold row. It follows the live 1 tola silver rate
 *     (same market price and margins) and starts with NO premium, while the bar rates carry theirs, so it begins lower than
 *     the bar rates. It never prices products. An existing row with this key is left alone.
 */
return new class extends Migration
{
    private const KEY = 'silver_price_1_tola';

    public function up(): void
    {
        if (! Schema::hasColumn('metal_rates', 'sell_premium_type')) {
            Schema::table('metal_rates', function (Blueprint $table) {
                $table->string('sell_premium_type', 10)->default('percent');
                $table->decimal('sell_premium_value', 14, 6)->default(0);
            });
        }

        if (DB::table('metal_rates')->where('key', self::KEY)->exists()) {
            return;
        }

        $base = DB::table('metal_rates')->where('metal', 'silver')->where('unit', 'tola')->where('quantity', 1)
            ->where('key', '!=', self::KEY)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->first();
        if (! $base) {
            return;
        }

        DB::table('metal_rates')->insert([
            'key' => self::KEY,
            'metal' => 'silver',
            'label' => '1 Tola',
            'note' => 'Silver price (not bar)',
            'unit' => 'tola',
            'quantity' => 1,
            'pricing' => $base->pricing,
            'buy_margin' => $base->buy_margin,
            'sell_margin' => $base->sell_margin,
            'buy' => $base->buy,
            'sell' => $base->sell,
            'premium_type' => 'percent',
            'premium_value' => 0,
            'sell_premium_type' => 'percent',
            'sell_premium_value' => 0,
            'sort_order' => (int) DB::table('metal_rates')->max('sort_order') + 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('metal_rates')->where('key', self::KEY)->delete();
        if (Schema::hasColumn('metal_rates', 'sell_premium_type')) {
            Schema::table('metal_rates', function (Blueprint $table) {
                $table->dropColumn(['sell_premium_type', 'sell_premium_value']);
            });
        }
    }
};
