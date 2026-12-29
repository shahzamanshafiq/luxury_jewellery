<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\RateAudit;
use App\Models\RateInput;
use App\Models\Setting;
use App\Models\User;
use App\Services\BarPricing;
use App\Services\CentralRates;
use App\Services\ProductPricing;
use App\Services\RateEngine;
use App\Services\SpotRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Rates source: Auto follows the live market (plus a % adjustment); Manual holds what was typed. */
class RatesAutoSourceTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Owner', 'email' => 'o@test.com', 'password' => 'password', 'role' => 'admin']);
        foreach (['gold_24k' => ['gold', '24K', 399000], 'gold_22k' => ['gold', '22K', 365750], 'gold_21k' => ['gold', '21K', 349125], 'gold_18k' => ['gold', '18K', 299250], 'gold_rawa' => ['gold', 'Rawa', 396000], 'silver_999' => ['silver', 'Silver 999', 8000], 'silver_tezabi' => ['silver', 'Tezabi', 7200]] as $key => [$metal, $label, $raw]) {
            RateInput::create(['key' => $key, 'metal' => $metal, 'label' => $label, 'raw_per_tola' => $raw]);
        }
        Setting::set(RateEngine::MARGIN_BUY, '1');
        Setting::set(RateEngine::MARGIN_SELL, '0');
        Setting::set(RateEngine::SETTING, 'central');
        $this->market(3636.55, 42.45);
    }

    protected function market(float $gold, float $silver): void
    {
        app(SpotRates::class)->saveManual([
            'XAU' => ['bid' => $gold, 'ask' => $gold + 2],
            'XAG' => ['bid' => $silver, 'ask' => $silver + .25],
            'USDPKR' => ['bid' => 276.45, 'ask' => 276.55],
        ]);
        SpotRates::forget();
        RateEngine::forget();
    }

    protected function marketTola(string $metal): float
    {
        return RateEngine::marketTola($metal);
    }

    public function test_switching_to_auto_moves_no_rate(): void
    {
        CentralRates::switchSource('auto', null, null, $this->admin->id);
        $e = app(RateEngine::class);

        $this->assertEqualsWithDelta(399000, $e->line('gold_24k')['raw'], 0.05);
        $this->assertEqualsWithDelta(365750, $e->line('gold_22k')['raw'], 0.05);     // keeps its own ratio to 24K
        $this->assertEqualsWithDelta(396000, $e->line('gold_rawa')['raw'], 0.05);
        $this->assertEqualsWithDelta(8000, $e->line('silver_999')['raw'], 0.05);
        $this->assertEqualsWithDelta(7200, $e->line('silver_tezabi')['raw'], 0.05);
        $this->assertTrue(RateEngine::sourceAuto());
    }

    public function test_in_auto_the_rates_follow_the_market_and_the_adjustment(): void
    {
        CentralRates::switchSource('auto', 3.0, 5.0, $this->admin->id);
        $e = app(RateEngine::class);

        $this->assertEqualsWithDelta($this->marketTola('gold') * 1.03, $e->line('gold_24k')['raw'], 0.02);
        $this->assertEqualsWithDelta($this->marketTola('silver') * 1.05, $e->line('silver_999')['raw'], 0.02);

        $before = $e->line('gold_24k')['buy_tola'];
        $this->market(3700.00, 42.45);   // the world price moves
        $this->assertGreaterThan($before, app(RateEngine::class)->line('gold_24k')['buy_tola']);
        $this->assertEqualsWithDelta(3700.0 / 3636.55, app(RateEngine::class)->line('gold_24k')['raw'] / $e->line('gold_24k')['raw'] * 1, 0.5);   // moves with the market
    }

    public function test_auto_rates_are_always_fresh_so_the_extension_never_says_outdated(): void
    {
        RateInput::query()->update(['updated_at' => now()->subDays(5)]);   // typed five days ago
        CentralRates::switchSource('auto', null, null, $this->admin->id);

        $feed = $this->getJson('/api/v1/rates')->assertOk();
        $this->assertFalse($feed->json('stale'));
        $this->assertSame('Live market (auto)', app(RateEngine::class)->line('gold_24k')['updated_by']);
    }

    public function test_manual_holds_the_rates_when_the_market_moves_and_shows_outdated_when_old(): void
    {
        RateInput::query()->update(['updated_at' => now()->subDays(5)]);
        RateEngine::forget();

        $this->assertEqualsWithDelta(399000, app(RateEngine::class)->line('gold_24k')['raw'], 0.01);
        $this->market(3900.0, 45.0);
        $this->assertEqualsWithDelta(399000, app(RateEngine::class)->line('gold_24k')['raw'], 0.01);   // still what was typed
        $this->assertTrue($this->getJson('/api/v1/rates')->json('stale'));
    }

    public function test_switching_back_to_manual_freezes_todays_rates(): void
    {
        CentralRates::switchSource('auto', 2.0, 2.0, $this->admin->id);
        $auto = app(RateEngine::class)->line('gold_24k')['raw'];
        CentralRates::switchSource('manual', null, null, $this->admin->id);

        $this->market(4200.0, 60.0);
        $this->assertEqualsWithDelta($auto, app(RateEngine::class)->line('gold_24k')['raw'], 0.01);
        $this->assertEqualsWithDelta($auto, (float) RateInput::where('key', 'gold_24k')->value('raw_per_tola'), 0.01);
        $this->assertFalse(RateEngine::sourceAuto());
    }

    public function test_auto_cannot_be_switched_on_without_a_market_price(): void
    {
        \App\Models\SpotRate::query()->delete();
        Setting::set('spot_mode', 'manual');
        SpotRates::forget();
        RateEngine::forget();

        $this->expectException(\RuntimeException::class);
        CentralRates::switchSource('auto', null, null, $this->admin->id);
    }

    public function test_the_row_premium_and_the_margin_still_apply_in_auto(): void
    {
        CentralRates::switchSource('auto', null, null, $this->admin->id);
        RateInput::where('key', 'gold_22k')->update(['premium_percent' => 2]);
        RateEngine::forget();

        $l = app(RateEngine::class)->line('gold_22k', true);
        $this->assertEqualsWithDelta(round($l['raw'] * 1.01 * 1.02, 2), $l['buy_tola'], 0.02);
    }

    public function test_product_prices_follow_the_market_in_auto(): void
    {
        BarPricing::sync();
        $cat = Category::where('slug', '10-grams')->whereHas('parent', fn ($q) => $q->where('slug', 'gold-bars'))->firstOrFail();
        CentralRates::switchSource('auto', null, null, $this->admin->id);
        $bar = Product::create(['category_id' => $cat->id, 'name' => 'Auto Bar', 'slug' => 'auto-bar', 'stock' => 3, 'is_active' => true, 'metal' => 'Gold', 'purity' => '24K', 'weight' => 10, 'weight_unit' => 'gram', 'pricing_method' => 'live', 'price' => 1]);
        $before = (float) $bar->fresh()->price;

        $this->market(3800.0, 42.45);
        app(ProductPricing::class)->repriceAll();

        $this->assertGreaterThan($before, (float) $bar->fresh()->price);
    }

    public function test_only_someone_with_the_margin_permission_can_change_the_source(): void
    {
        $staff = User::create(['name' => 'S', 'email' => 's@test.com', 'password' => 'password', 'role' => 'rates', 'rate_permissions' => ['view', 'rates']]);

        $this->actingAs($staff)->post(route('admin.rate-center.source'), ['source' => 'auto'])->assertForbidden();
        $this->assertFalse(RateEngine::sourceAuto());

        $this->actingAs($this->admin)->post(route('admin.rate-center.source'), ['source' => 'auto'])->assertSessionHasNoErrors();
        $this->assertTrue(RateEngine::sourceAuto());
        $this->assertSame(1, RateAudit::where('scope', 'source')->where('subject', 'rates_source')->count());
    }

    public function test_typed_raw_rates_are_refused_while_the_rates_are_auto_and_the_page_says_so(): void
    {
        CentralRates::switchSource('auto', null, null, $this->admin->id);

        $this->actingAs($this->admin)->post(route('admin.rate-center.rates'), ['raw' => ['gold_24k' => 410000], 'orig' => ['raw' => ['gold_24k' => 399000]]])->assertSessionHasErrors('raw.gold_24k');
        $this->actingAs($this->admin)->get(route('admin.rate-center'))->assertOk()->assertSee('Rates source')->assertSee('Live market now')->assertSee('Auto');
    }

    public function test_the_public_pages_work_in_auto(): void
    {
        CentralRates::switchSource('auto', null, null, $this->admin->id);

        $this->get(route('rates.index'))->assertOk()->assertSee('24K');
        $this->get(route('rate.gold'))->assertOk();
        $this->assertGreaterThan(0, collect($this->getJson('/rates/live')->json('prices'))->firstWhere('key', 'gold_24k:tola')['buy']);
    }
}