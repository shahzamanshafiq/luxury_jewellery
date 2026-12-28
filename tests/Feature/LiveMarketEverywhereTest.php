<?php

namespace Tests\Feature;

use App\Models\MetalRate;
use App\Models\Setting;
use App\Services\LiveRates;
use App\Services\MetalPricing;
use App\Services\SpotRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The live market (spot prices in US dollars) shows on the Gold and Silver rate pages and in the extension feed. */
class LiveMarketEverywhereTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::flushCache();
        foreach (MetalPricing::SECTIONS as $section) {
            MetalPricing::save($section, MetalPricing::defaults($section));
        }
        MetalRate::query()->delete();
        foreach ([['gold', '1 Tola', 'tola', 1, 403000], ['gold', '1 Gram', 'gram', 1, 34900], ['silver', '1 Tola', 'tola', 1, 6100], ['silver', '1 KG', 'kg', 1, 520000]] as $i => [$metal, $label, $unit, $qty, $buy]) {
            MetalRate::create(['key' => "{$metal}_{$qty}_{$unit}", 'metal' => $metal, 'label' => $label, 'unit' => $unit, 'quantity' => $qty, 'buy' => $buy, 'sell' => $buy - 1000, 'sort_order' => $i, 'is_active' => true]);
        }
        LiveRates::forget();
    }

    protected function spot(): void
    {
        app(SpotRates::class)->saveManual([
            'XAU' => ['bid' => 3636.55, 'ask' => 3638.55],
            'XAG' => ['bid' => 42.45, 'ask' => 42.70],
            'USDPKR' => ['bid' => 276.45, 'ask' => 276.55],
        ]);
        LiveRates::forget();
    }

    public function test_the_gold_page_shows_the_live_gold_market_card_and_keeps_it_live(): void
    {
        $this->spot();
        $html = $this->get('/gold-rate')->assertOk()->getContent();

        $this->assertStringContainsString('data-spot="gold"', $html);
        $this->assertStringNotContainsString('data-spot="silver"', $html);
        foreach (['XAU/USD', '$3,636.55', 'Bid / Ask', '$3,636.55 / $3,638.55', 'Live market price', 'US dollars per troy ounce'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        // The card sits in a [data-rates] block with the feed address, and the script that keeps it moving is loaded.
        $this->assertStringContainsString('data-endpoint="'.route('rates.live').'"', $html);
        $this->assertStringContainsString('js/rates.js', $html);
        $this->assertStringContainsString('css/rates.css', $html);
        // The rupee tables are still there.
        $this->assertStringContainsString('Gold rate by purity', $html);
    }

    public function test_the_silver_page_shows_the_live_silver_market_card_and_not_the_gold_one(): void
    {
        $this->spot();
        $html = $this->get('/silver-rate')->assertOk()->getContent();

        $this->assertStringContainsString('data-spot="silver"', $html);
        $this->assertStringNotContainsString('data-spot="gold"', $html);
        foreach (['XAG/USD', '$42.45', '$42.45 / $42.70', 'js/rates.js'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertStringContainsString('Silver rate by size', $html);
    }

    public function test_the_live_rates_page_still_shows_both_cards(): void
    {
        $this->spot();
        $html = $this->get('/rates')->assertOk()->getContent();
        $this->assertStringContainsString('data-spot="gold"', $html);
        $this->assertStringContainsString('data-spot="silver"', $html);
        $this->assertStringContainsString('$3,636.55', $html);
        $this->assertStringContainsString('$42.45', $html);
    }

    public function test_the_pages_still_load_before_any_market_price_exists(): void
    {
        $this->get('/gold-rate')->assertOk();
        $this->get('/silver-rate')->assertOk();
        $this->get('/rates')->assertOk();
    }

    public function test_the_extension_feed_carries_the_live_market_in_dollars(): void
    {
        $this->spot();
        $j = $this->getJson('/api/v1/rates')->assertOk()->json();

        $m = $j['market'];
        $this->assertSame('USD', $m['currency']);
        $this->assertSame('troy ounce', $m['unit']);
        $this->assertEquals(276.45, $m['usd_pkr']);
        $this->assertEquals(3636.55, $m['gold']['price']);
        $this->assertEquals(3636.55, $m['gold']['bid']);
        $this->assertEquals(3638.55, $m['gold']['ask']);
        $this->assertEquals(42.45, $m['silver']['price']);
        $this->assertEquals(round(3636.55 / config('rates.grams_per_troy_ounce'), 4), $m['gold']['per_gram']);
        $this->assertEquals(round(3636.55 / config('rates.grams_per_troy_ounce') * 11.6638, 2), $m['gold']['per_tola']);
        $this->assertIsArray($m['gold']['history']);
        $this->assertArrayHasKey('change_pct', $m['gold']);
        $this->assertNotNull($m['updated_at']);

        // The rupee figures are untouched.
        $this->assertSame('PKR', $j['currency']);
        $this->assertCount(4, $j['gold']['rows']);
    }
}
