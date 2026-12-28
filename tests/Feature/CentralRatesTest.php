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
        $row = collect($this->getJson('/rates/live')->json('prices'))->firstWhere('key', 'gold_24k:tola');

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

    // ------------------------------------------------------------------ the public board (premium hidden)

    protected function board(): \Illuminate\Support\Collection
    {
        return collect($this->getJson('/rates/live')->json('prices'));
    }

    public function test_the_gold_card_has_a_tab_for_every_size_and_the_six_rows(): void
    {
        RateInput::create(['key' => 'gold_rawa', 'metal' => 'gold', 'label' => 'Rawa', 'raw_per_tola' => 395000]);
        RateInput::create(['key' => 'silver_tezabi', 'metal' => 'silver', 'label' => 'Tezabi', 'raw_per_tola' => 7000]);
        RateEngine::forget();

        $html = $this->get(route('rates.index'))->assertOk()->getContent();
        foreach (['1 Tola', '1 Gram', '2.5 Gram', '5 Gram', '10 Gram', '1 KG'] as $tab) {
            $this->assertStringContainsString('>'.$tab.'</button>', $html, "tab $tab");
        }
        foreach (['24K', '24K ARY Millat', 'Rawa', '22K', '21K', '18K'] as $row) {
            $this->assertStringContainsString('>'.$row, $html, "row $row");
        }
        $this->assertSame(36, $this->board()->where('metal', 'gold')->count());   // six rows at six sizes
    }

    public function test_one_tola_rate_is_divided_for_every_size_and_each_size_has_its_own_difference(): void
    {
        $this->ratePremium('gold', 'tola', 'percent', 2);
        $this->ratePremium('gold', '1', 'percent', 3);
        $this->ratePremium('gold', '10', 'percent', 1);
        $perGram = 402990 / 11.664;
        $b = $this->board()->where('row', 'gold_24k')->keyBy('tab');

        $this->assertEquals(round(402990 * 1.02), $b['tola']['buy']);          // 1 tola: +2%
        $this->assertEquals(round($perGram * 1.03), $b['1']['buy']);           // 1 gram: +3%
        $this->assertEquals(round($perGram * 10 * 1.01), $b['10']['buy']);     // 10 gram: +1%
        $this->assertEquals(round($perGram * 5), $b['5']['buy']);              // no premium set: the plain division
        $this->assertEquals(round($perGram * 1000), $b['1000']['buy']);
    }

    public function test_the_karat_rows_take_the_same_size_difference_on_their_own_raw_rate(): void
    {
        $this->ratePremium('gold', '1', 'percent', 3);
        $rows = $this->board()->where('tab', '1')->keyBy('row');

        $this->assertEquals(round(365750 * 1.01 / 11.664 * 1.03), $rows['gold_22k']['buy']);
        $this->assertEquals(round(349125 * 1.01 / 11.664 * 1.03), $rows['gold_21k']['buy']);
        $this->assertEquals(round(299250 * 1.01 / 11.664 * 1.03), $rows['gold_18k']['buy']);
    }

    public function test_the_ary_millat_row_has_its_own_premium_per_size_and_prices_the_bar_products(): void
    {
        $this->ratePremium('gold', '10', 'percent', 1);       // the ordinary rows at 10 gram
        $this->premium('gold', 10, 'percent', 4);             // the ARY Millat bar at 10 gram
        $bar = $this->product('gold-bars', '10-grams', ['weight' => 10]);
        $rows = $this->board()->where('tab', '10')->keyBy('row');

        $perGram10 = 402990 / 11.664 * 10;
        $this->assertEquals(round($perGram10 * 1.01), $rows['gold_24k']['buy']);
        $this->assertEquals(round($perGram10 * 1.04), $rows['gold_millat']['buy']);
        $this->assertEquals($rows['gold_millat']['buy'], (float) $bar->fresh()->price);   // the bar is the Millat row
    }

    public function test_silver_has_six_rows_in_the_requested_order_and_no_tabs(): void
    {
        RateInput::create(['key' => 'silver_tezabi', 'metal' => 'silver', 'label' => 'Tezabi', 'raw_per_tola' => 7000]);
        RateEngine::forget();
        $this->premium('silver', 58.32, 'percent', 6);
        $rows = $this->board()->where('metal', 'silver')->values();

        $this->assertSame(['silver_10t_pack', 'silver_10t_999', 'silver_5t', 'silver_1t', 'silver_1kg', 'silver_tezabi'], $rows->pluck('row')->all());
        $this->assertEquals(round(8080 / 11.664 * 58.32 * 1.06), $rows->firstWhere('row', 'silver_5t')['buy']);
        $this->assertEquals(round(7070 / 11.664 * 11.664), $rows->firstWhere('row', 'silver_tezabi')['buy']);   // Tezabi: its own raw rate, no premium
        $page = $this->get(route('rates.index'))->getContent();
        $this->assertStringContainsString('Tezabi', $page);
        $this->assertSame(0, substr_count($page, 'data-board-tab="silver'));
    }

    public function test_no_premium_or_making_charge_is_shown_or_sent_to_customers_anywhere(): void
    {
        $this->premium('gold', 10, 'percent', 7.77);
        $this->ratePremium('gold', 'tola', 'fixed', 1234);
        $this->product('gold-bars', '10-grams', ['weight' => 10]);

        foreach ([$this->get(route('rates.index'))->getContent(), $this->get(route('rate.gold'))->getContent(), $this->get(route('rate.silver'))->getContent()] as $html) {
            // the tables and the board (the pages' explanatory articles are not tables)
            preg_match_all('#<table\b.*?</table>#is', $html, $tables);
            $text = $this->visibleText(implode(' ', $tables[0]));
            $this->assertSame(0, preg_match('/premium|making charge|7\.77|1,?234/i', $text, $m), 'found: '.($m[0] ?? '').' ... '.(isset($m[0]) ? substr($text, max(0, strpos($text, $m[0]) - 80), 200) : ''));
        }
        $json = $this->get('/rates/live')->getContent().$this->get('/api/v1/rates')->getContent();
        $this->assertDoesNotMatchRegularExpression('/premium|7\.77|_live_buy/i', $json);
    }

    public function test_the_extension_and_the_gold_page_show_the_same_tola_rate_as_the_board(): void
    {
        $this->ratePremium('gold', 'tola', 'percent', 2);
        $board = $this->board()->where('row', 'gold_24k')->keyBy('tab')['tola']['buy'];

        $this->assertEquals($board, app(RateTables::class)->gold()['rows'][0]['tola']);
        $this->assertEquals($board, $this->getJson('/api/v1/rates')->json('gold.rows.0.per_tola'));
    }

    /** The words a visitor can read: no scripts, styles or tags. */
    protected function visibleText(string $html): string
    {
        $html = preg_replace('#<(script|style|noscript)\b.*?</\1>#is', ' ', $html);

        return html_entity_decode(strip_tags((string) $html));
    }

    protected function ratePremium(string $metal, string $size, string $type, float $value): void
    {
        BarPricing::sync();
        BarPremium::where('metal', $metal)->where('weight_key', 'rate:'.$size)->firstOrFail()->update(['type' => $type, 'value' => $value]);
        BarPricing::forget();
    }
}
