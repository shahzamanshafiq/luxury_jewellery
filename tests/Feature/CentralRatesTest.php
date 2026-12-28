<?php

namespace Tests\Feature;

use App\Models\BarPremium;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\RateInput;
use App\Models\Setting;
use App\Services\BarPricing;
use App\Services\ProductPricing;
use App\Services\RateEngine;
use App\Services\RateTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The central live-rate calculation: one margin, applied once, gram rate taken from the final tola rate. */
class CentralRatesTest extends TestCase
{
    use RefreshDatabase;

    protected const TOLA = 11.664;

    protected function setUp(): void
    {
        parent::setUp();
        $this->central(['gold_24k' => 399000, 'gold_22k' => 365750, 'gold_21k' => 349125, 'gold_18k' => 299250, 'silver_999' => 8000], margin: 1.0);
    }

    protected function central(array $raw, float $margin = 0.0, float $sellMargin = 0.0): void
    {
        RateInput::query()->delete();
        foreach ($raw as $key => $value) {
            RateInput::create(['key' => $key, 'metal' => str_starts_with($key, 'gold') ? 'gold' : 'silver', 'label' => strtoupper(substr($key, str_starts_with($key, 'gold') ? 5 : 0)), 'raw_per_tola' => $value]);
        }
        Setting::set(RateEngine::MARGIN_BUY, (string) $margin);
        Setting::set(RateEngine::MARGIN_SELL, (string) $sellMargin);
        Setting::set(RateEngine::SETTING, 'central');
        RateEngine::forget();
        BarPricing::forget();
    }

    protected function category(string $group, string $slug): Category
    {
        return Category::where('slug', $slug)->whereHas('parent', fn ($q) => $q->where('slug', $group))->firstOrFail();
    }

    protected function product(string $group, string $size, array $over = []): Product
    {
        static $n = 0;
        $n++;
        $metal = str_starts_with($group, 'gold') ? 'Gold' : 'Silver';

        return Product::create($over + [
            'category_id' => $this->category($group, $size)->id, 'name' => "Central {$n}", 'slug' => "central-{$n}", 'stock' => 5, 'is_active' => true,
            'metal' => $metal, 'purity' => $metal === 'Gold' ? '24K' : '999', 'weight' => 1, 'weight_unit' => 'gram', 'pricing_method' => 'live', 'price' => 1,
        ]);
    }

    protected function premium(string $metal, float $grams, string $type, float $value): void
    {
        BarPricing::sync();
        BarPremium::where('metal', $metal)->where('weight_key', BarPricing::key($grams))->firstOrFail()->update(['type' => $type, 'value' => $value]);
        BarPricing::forget();
    }

    // ------------------------------------------------------------------ the calculation

    public function test_the_margin_is_added_once_to_the_tola_rate_and_the_gram_rate_comes_from_it(): void
    {
        $line = app(RateEngine::class)->line('gold_24k');

        $this->assertSame(399000.0, $line['raw']);
        $this->assertSame(402990.0, $line['buy_tola']);                       // 399,000 + 1%
        $this->assertSame(round(402990 / self::TOLA, 2), $line['buy_gram']);  // final tola / 11.664
        $this->assertSame(34549.9, $line['buy_gram']);                      // 402,990 / 11.664 = 34,549.897...
        $this->assertEqualsWithDelta(402990 / self::TOLA, $line['buy_gram_exact'], 1e-9);
    }

    public function test_every_karat_uses_its_own_raw_rate_with_the_same_single_margin(): void
    {
        $lines = app(RateEngine::class)->goldLines();

        foreach (['gold_24k' => 399000, 'gold_22k' => 365750, 'gold_21k' => 349125, 'gold_18k' => 299250] as $key => $raw) {
            $this->assertSame(round($raw * 1.01, 2), $lines[$key]['buy_tola'], $key);
            $this->assertSame(round($raw * 1.01 / self::TOLA, 2), $lines[$key]['buy_gram'], $key);
        }
    }

    public function test_no_second_margin_is_put_on_the_gram_rate(): void
    {
        $line = app(RateEngine::class)->line('gold_24k');

        // gram x tola-grams is the tola rate again: nothing was added on the way
        $this->assertEqualsWithDelta($line['buy_tola'], $line['buy_gram_exact'] * self::TOLA, 1e-6);
    }

    public function test_changing_the_margin_moves_every_rate(): void
    {
        $this->central(['gold_24k' => 399000, 'gold_22k' => 365750, 'gold_21k' => 349125, 'gold_18k' => 299250, 'silver_999' => 8000], margin: 2.5);
        $e = app(RateEngine::class);

        $this->assertSame(408975.0, $e->line('gold_24k')['buy_tola']);
        $this->assertSame(round(365750 * 1.025, 2), $e->line('gold_22k')['buy_tola']);
        $this->assertSame(8200.0, $e->silverLine()['buy_tola']);
    }

    public function test_the_sell_rate_never_goes_above_the_buy_rate(): void
    {
        $this->central(['gold_24k' => 399000], margin: 1.0, sellMargin: 3.0);

        $line = app(RateEngine::class)->line('gold_24k');
        $this->assertSame($line['buy_tola'], $line['sell_tola']);
    }

    public function test_a_category_without_a_rate_is_left_out_not_made_up(): void
    {
        $this->central(['gold_24k' => 399000], margin: 1.0);

        $this->assertNull(app(RateEngine::class)->line('gold_22k'));
        $this->assertCount(1, app(RateEngine::class)->goldLines());
    }

    // ------------------------------------------------------------------ the pages and tables

    public function test_the_gold_table_has_the_four_karats_with_gram_and_tola(): void
    {
        $gold = app(RateTables::class)->gold();

        $this->assertSame(['24K', '22K', '21K', '18K'], array_column($gold['rows'], 'label'));
        $this->assertSame(402990.0, (float) $gold['rows'][0]['tola']);
        $this->assertSame(34549.9, $gold['rows'][0]['gram_exact']);
        $this->assertSame(34550.0, (float) $gold['rows'][0]['gram']);
        $this->assertNull($gold['rawa']);
    }

    public function test_the_live_rates_json_carries_the_same_numbers_without_any_bar_premium(): void
    {
        $this->premium('gold', 11.664, 'percent', 5);   // a 1 tola bar premium
        $row = collect($this->getJson('/rates/live')->json('prices'))->firstWhere('key', 'gold_1_tola');

        $this->assertEquals(402990, $row['buy']);   // the bar premium is not in the rate
        $this->assertArrayNotHasKey('_live_buy', $row);
    }

    // ------------------------------------------------------------------ bars

    public function test_a_gold_bar_is_the_final_24k_rate_times_its_weight_plus_its_own_premium(): void
    {
        $this->premium('gold', 10, 'percent', 2);
        $bar = $this->product('gold-bars', '10-grams', ['weight' => 10]);

        $base = 402990 / self::TOLA * 10;
        $this->assertEquals(round($base * 1.02), $bar->fresh()->price);
        $b = app(ProductPricing::class)->breakdown($bar);
        $this->assertEqualsWithDelta($base, $b['base'], 1e-6);
        $this->assertSame('+2%', $b['premium_text']);
        $this->assertSame('bar', $b['premium_source']);
    }

    public function test_each_bar_weight_has_its_own_premium_and_a_fixed_premium_is_per_bar(): void
    {
        $this->premium('gold', 1, 'percent', 3);
        $this->premium('gold', 11.664, 'fixed', 5000);
        $gram = $this->product('gold-bars', '1-gram', ['weight' => 1]);
        $tola = $this->product('gold-bars', '1-tola', ['weight' => 1, 'weight_unit' => 'tola']);
        $ten = $this->product('gold-bars', '10-tola', ['weight' => 10, 'weight_unit' => 'tola']);

        $perGram = 402990 / self::TOLA;
        $this->assertEquals(round($perGram * 1.03), $gram->fresh()->price);
        $this->assertEquals(402990 + 5000, $tola->fresh()->price);
        $this->assertEquals(4029900, $ten->fresh()->price);           // no premium row set: base value only
    }

    public function test_a_silver_bar_uses_the_silver_rate_and_its_own_premium(): void
    {
        $this->premium('silver', 116.64, 'percent', 4);
        $bar = $this->product('silver-bars', '10-tola', ['weight' => 10, 'weight_unit' => 'tola']);

        $this->assertEquals(round(8080 / self::TOLA * 116.64 * 1.04), $bar->fresh()->price);   // 8,000 + 1% margin, then +4%
        $this->assertEquals(round(8080 * 10 * 1.04), $bar->fresh()->price);
    }

    public function test_changing_a_premium_reprices_the_bar_and_the_bar_table_from_the_same_row(): void
    {
        $this->premium('gold', 5, 'percent', 1);
        $bar = $this->product('gold-bars', '5-grams', ['weight' => 5]);
        $before = $bar->fresh()->price;

        $this->premium('gold', 5, 'percent', 4);
        app(ProductPricing::class)->repriceAll();

        $table = collect(BarPricing::table('gold'))->firstWhere('key', '5');
        $this->assertGreaterThan($before, $bar->fresh()->price);
        $this->assertEquals($table['final'], $bar->fresh()->price);        // the table and the product agree
        $this->assertSame(1, BarPremium::where('metal', 'gold')->where('weight_key', '5')->count());   // one row, one source of truth
    }

    public function test_packaging_is_separate_from_the_metal_value_and_the_premium(): void
    {
        $this->premium('gold', 1, 'none', 0);
        $bar = $this->product('gold-bars', '1-gram', ['weight' => 1, 'packaging_fee' => 3500]);

        $this->assertEquals(round(402990 / self::TOLA), $bar->fresh()->price);   // the 3,500 is not in the price
        $this->assertSame(3500.0, $bar->packagingCharge());
    }

    // ------------------------------------------------------------------ jewellery

    public function test_a_bar_premium_never_reaches_jewellery(): void
    {
        $this->premium('gold', 10, 'percent', 50);
        $ring = $this->product('gold-jewellery', 'rings', ['weight' => 10, 'purity' => '22K']);

        // 22K has its own rate: 365,750 + 1% = 369,407.50 a tola, no premium on top
        $this->assertEquals(round(369407.5 / self::TOLA * 10), $ring->fresh()->price);
    }

    public function test_the_21k_rule_prices_21k_jewellery_at_the_24k_rate(): void
    {
        $ring = $this->product('gold-jewellery', 'rings', ['weight' => 10, 'purity' => '21K']);

        $this->assertEquals(round(402990 / self::TOLA * 10), $ring->fresh()->price);
    }

    // ------------------------------------------------------------------ history

    public function test_an_order_keeps_the_price_it_was_placed_at(): void
    {
        $bar = $this->product('gold-bars', '10-grams', ['weight' => 10]);
        $placed = (float) $bar->fresh()->price;
        $order = Order::create(['user_id' => \App\Models\User::create(['name' => 'C', 'email' => 'c@test.com', 'password' => 'password'])->id, 'status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cod', 'subtotal' => $placed, 'total' => $placed, 'ship_name' => 'x', 'ship_phone' => '1', 'ship_address' => 'a', 'ship_city' => 'c', 'ship_country' => 'PK']);
        $order->items()->create(['product_id' => $bar->id, 'product_name' => $bar->name, 'price' => $placed, 'quantity' => 1, 'line_total' => $placed]);

        $this->central(['gold_24k' => 500000], margin: 3.0);
        app(ProductPricing::class)->repriceAll();

        $this->assertNotEquals($placed, (float) $bar->fresh()->price);
        $this->assertEquals($placed, (float) $order->items()->first()->price);
    }

    public function test_the_older_system_is_untouched_until_the_central_one_is_switched_on(): void
    {
        Setting::set(RateEngine::SETTING, 'legacy');
        RateEngine::forget();

        $this->assertFalse(RateEngine::active());
        $this->assertSame([], collect(app(\App\Services\LiveRates::class)->prices())->where('key', 'gold_24k')->all());
    }
}