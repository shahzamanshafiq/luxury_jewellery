<?php

namespace Tests\Feature;

use App\Models\BarPremium;
use App\Models\Category;
use App\Models\MetalRate;
use App\Models\Product;
use App\Models\RateAudit;
use App\Models\RateInput;
use App\Models\Setting;
use App\Models\User;
use App\Services\BarPricing;
use App\Services\CentralRates;
use App\Services\LiveRates;
use App\Services\ProductPricing;
use App\Services\RateEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin -> Live Rates & Bar Pricing: saving, permissions, conflicts, confirmations, history, and the switch-over. */
class CentralRatesAdminTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create(['name' => 'Owner', 'email' => 'owner@test.com', 'password' => 'password', 'role' => 'admin']);
        foreach (['gold_24k' => ['gold', '24K', 399000], 'gold_22k' => ['gold', '22K', 365750], 'gold_21k' => ['gold', '21K', 349125], 'gold_18k' => ['gold', '18K', 299250], 'silver_999' => ['silver', 'Silver 999', 8000]] as $key => [$metal, $label, $raw]) {
            RateInput::create(['key' => $key, 'metal' => $metal, 'label' => $label, 'raw_per_tola' => $raw]);
        }
        Setting::set(RateEngine::MARGIN_BUY, '1');
        Setting::set(RateEngine::MARGIN_SELL, '0');
        Setting::set(RateEngine::SETTING, 'central');
        RateEngine::forget();
        BarPricing::forget();
    }

    protected function staff(array $permissions, string $email = 's@test.com'): User
    {
        return User::create(['name' => 'Staff '.$email, 'email' => $email, 'password' => 'password', 'role' => 'rates', 'rate_permissions' => $permissions]);
    }

    protected function bar(string $metal, string $size, float $weight, string $unit = 'gram', array $over = []): Product
    {
        static $n = 0;
        $n++;
        $group = $metal.'-bars';
        $cat = Category::where('slug', $size)->whereHas('parent', fn ($q) => $q->where('slug', $group))->firstOrFail();

        return Product::create($over + [
            'category_id' => $cat->id, 'name' => "Admin Bar {$n}", 'slug' => "admin-bar-{$n}", 'stock' => 5, 'is_active' => true,
            'metal' => ucfirst($metal), 'purity' => $metal === 'gold' ? '24K' : '999', 'weight' => $weight, 'weight_unit' => $unit, 'pricing_method' => 'live', 'price' => 1,
        ]);
    }

    /** The form as the page would send it: the typed value, plus what each box showed when the page opened (orig). */
    protected function rates(User $user, array $raw = [], ?float $buy = null, ?float $sell = null, array $extra = [])
    {
        $orig = ['raw' => RateInput::pluck('raw_per_tola', 'key')->map(fn ($v) => (float) $v)->all(), 'margin_buy' => RateEngine::marginBuy(), 'margin_sell' => RateEngine::marginSell()];
        $data = ['raw' => $raw, 'orig' => $orig] + $extra;
        if ($buy !== null) {
            $data['margin_buy'] = $buy;
        }
        if ($sell !== null) {
            $data['margin_sell'] = $sell;
        }

        return $this->actingAs($user)->post(route('admin.rate-center.rates'), $data);
    }

    protected function premiums(User $user, string $metal, array $premium, ?array $orig = null, array $extra = [])
    {
        BarPricing::sync();
        $orig ??= BarPremium::where('metal', $metal)->get()->mapWithKeys(fn ($p) => [$p->weight_key => ['type' => $p->type, 'value' => $p->value]])->all();

        return $this->actingAs($user)->post(route('admin.rate-center.premiums', $metal), ['premium' => $premium, 'orig' => ['premium' => $orig]] + $extra);
    }

    // ------------------------------------------------------------------ the page and saving

    public function test_the_owner_sees_every_category_the_margin_and_every_bar_weight(): void
    {
        $this->bar('gold', '10-grams', 10);
        $this->bar('silver', '10-tola', 10, 'tola');

        $this->actingAs($this->admin)->get(route('admin.rate-center'))->assertOk()
            ->assertSee('Raw market rates')->assertSee('24K gold')->assertSee('18K gold')->assertSee('Silver 999')
            ->assertSee('Global margin')->assertSee('Stone / diamond rate')
            ->assertSee('10 Grams')->assertSee('10 Tola')->assertSee('402,990.00');
    }

    public function test_saving_a_raw_rate_and_the_margin_updates_the_rates_and_every_product_price(): void
    {
        $bar = $this->bar('gold', '10-grams', 10);
        $before = (float) $bar->fresh()->price;

        $this->rates($this->admin, ['gold_24k' => 400000], 2.0)->assertSessionHasNoErrors()->assertRedirect();

        $line = app(RateEngine::class)->line('gold_24k');
        $this->assertSame(408000.0, $line['buy_tola']);                            // 400,000 + 2%
        $this->assertSame(round(408000 / 11.664, 2), $line['buy_gram']);
        $this->assertGreaterThan($before, (float) $bar->fresh()->price);
        $this->assertEquals(round(408000 / 11.664 * 10), (float) $bar->fresh()->price);
    }

    public function test_every_change_is_written_to_the_history_with_who_when_before_and_after(): void
    {
        $this->rates($this->admin, ['gold_24k' => 401000], 1.5);

        $raw = RateAudit::where('scope', 'raw_rate')->firstOrFail();
        $this->assertSame($this->admin->id, $raw->user_id);
        $this->assertEquals(399000, (float) $raw->before_value);
        $this->assertEquals(401000, (float) $raw->after_value);
        $this->assertNotNull($raw->created_at);
        $margin = RateAudit::where('scope', 'margin')->firstOrFail();
        $this->assertEquals(1, (float) $margin->before_value);
        $this->assertEquals(1.5, (float) $margin->after_value);

        $this->actingAs($this->admin)->get(route('admin.rate-center', ['tab' => 'history']))->assertSee('Owner')->assertSee('401000');
    }

    public function test_saving_without_changing_anything_saves_nothing(): void
    {
        $this->rates($this->admin, ['gold_24k' => 399000], 1.0)->assertSessionHas('success');

        $this->assertSame(0, RateAudit::count());
    }

    public function test_the_stone_rate_keeps_its_own_unit_and_is_saved_here(): void
    {
        $this->rates($this->admin, [], null, null, ['stone' => [['label' => '1 carat, VS1', 'low' => 900000, 'high' => 1200000, 'unit' => 'carat']]])->assertSessionHasNoErrors();

        $stone = \App\Services\DiamondRates::stored();
        $this->assertSame('carat', $stone['rows'][0]['unit']);
        $this->assertSame(900000, $stone['rows'][0]['low']);
        $this->assertSame(1, RateAudit::where('scope', 'stone_rate')->count());
    }

    // ------------------------------------------------------------------ permissions

    public function test_a_view_only_staff_account_sees_everything_and_can_change_nothing(): void
    {
        $viewer = $this->staff(['view']);
        $this->bar('gold', '10-grams', 10);

        $this->actingAs($viewer)->get(route('admin.rate-center'))->assertOk()->assertSee('402,990.00')->assertSee('not allowed to change');
        $this->rates($viewer, ['gold_24k' => 400000])->assertForbidden();
        $this->rates($viewer, [], 2.0)->assertForbidden();
        $this->premiums($viewer, 'gold', ['10' => ['type' => 'percent', 'value' => 2]])->assertForbidden();
        $this->assertSame(399000.0, (float) RateInput::where('key', 'gold_24k')->value('raw_per_tola'));
    }

    public function test_staff_with_the_rates_permission_can_change_raw_rates_but_not_the_margin_or_premiums(): void
    {
        $s = $this->staff(['view', 'rates']);
        $this->bar('gold', '10-grams', 10);

        $this->rates($s, ['gold_24k' => 400000])->assertSessionHasNoErrors();
        $this->assertSame(400000.0, (float) RateInput::where('key', 'gold_24k')->value('raw_per_tola'));
        $this->rates($s, [], 2.0)->assertForbidden();
        $this->assertSame(1.0, RateEngine::marginBuy());
        $this->premiums($s, 'gold', ['10' => ['type' => 'percent', 'value' => 2]])->assertForbidden();
    }

    public function test_the_gold_premium_permission_does_not_open_silver_premiums_or_the_rates(): void
    {
        $s = $this->staff(['view', 'gold_premiums']);
        $this->bar('gold', '10-grams', 10);
        $this->bar('silver', '10-grams', 10);

        $this->premiums($s, 'gold', ['10' => ['type' => 'percent', 'value' => 2]])->assertSessionHasNoErrors();
        $this->assertSame(2.0, BarPremium::where('metal', 'gold')->where('weight_key', '10')->value('value'));
        $this->premiums($s, 'silver', ['10' => ['type' => 'percent', 'value' => 2]])->assertForbidden();
        $this->rates($s, ['gold_24k' => 400000])->assertForbidden();
    }

    public function test_a_person_with_no_rate_permissions_cannot_open_the_page(): void
    {
        $customer = User::create(['name' => 'C', 'email' => 'c@test.com', 'password' => 'password']);
        $this->actingAs($customer)->get(route('admin.rate-center'))->assertForbidden();
        $this->actingAs($this->staff([], 'none@test.com'))->get(route('admin.rate-center'))->assertForbidden();
    }

    public function test_history_is_only_for_those_allowed_to_see_it(): void
    {
        $this->actingAs($this->staff(['view']))->get(route('admin.rate-center', ['tab' => 'history']))->assertDontSee('Rate-change history');
        $this->actingAs($this->staff(['view', 'history'], 'h@test.com'))->get(route('admin.rate-center', ['tab' => 'history']))->assertSee('Rate-change history');
    }

    public function test_the_owner_sets_a_new_persons_permissions_and_a_new_person_starts_with_view_only(): void
    {
        $this->actingAs($this->admin)->post(route('admin.rate-staff.store'), ['name' => 'New', 'email' => 'new@test.com', 'password' => 'password1'])->assertSessionHasNoErrors();
        $new = User::where('email', 'new@test.com')->firstOrFail();
        $this->assertSame(['view'], $new->ratePermissions());

        $this->actingAs($this->admin)->post(route('admin.rate-staff.permissions', $new), ['permissions' => ['rates', 'silver_premiums']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['view', 'rates', 'silver_premiums'], $new->fresh()->ratePermissions());
        $this->assertFalse($new->fresh()->canRate('margin'));
        $this->assertTrue($this->admin->canRate('margin'));
    }

    public function test_staff_cannot_reach_the_staff_page_or_change_permissions(): void
    {
        $s = $this->staff(['view', 'rates']);
        $this->actingAs($s)->get(route('admin.rate-staff.index'))->assertForbidden();
        $this->actingAs($s)->post(route('admin.rate-staff.permissions', $s), ['permissions' => ['margin']])->assertForbidden();
        $this->assertFalse($s->fresh()->canRate('margin'));
    }

    // ------------------------------------------------------------------ safety

    public function test_two_people_cannot_overwrite_each_others_change(): void
    {
        $a = $this->staff(['view', 'rates'], 'a@test.com');
        $b = $this->staff(['view', 'rates'], 'b@test.com');
        // both opened the page when 24K was 399,000
        $orig = ['raw' => ['gold_24k' => 399000], 'margin_buy' => 1, 'margin_sell' => 0];

        $this->actingAs($a)->post(route('admin.rate-center.rates'), ['raw' => ['gold_24k' => 400000], 'orig' => $orig])->assertSessionHasNoErrors();
        $this->actingAs($b)->post(route('admin.rate-center.rates'), ['raw' => ['gold_24k' => 395000], 'orig' => $orig])->assertSessionHasErrors('raw.gold_24k');

        $this->assertSame(400000.0, (float) RateInput::where('key', 'gold_24k')->value('raw_per_tola'));
        $this->assertStringContainsString('Staff a@test.com', session('errors')->first('raw.gold_24k'));
    }

    public function test_a_large_change_needs_a_confirmation_tick_and_nothing_is_saved_without_it(): void
    {
        $this->rates($this->admin, ['gold_24k' => 450000])->assertSessionHas('confirm_needed');
        $this->assertSame(399000.0, (float) RateInput::where('key', 'gold_24k')->value('raw_per_tola'));
        $this->assertSame(0, RateAudit::count());

        $this->rates($this->admin, ['gold_24k' => 450000], null, null, ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(450000.0, (float) RateInput::where('key', 'gold_24k')->value('raw_per_tola'));
    }

    public function test_a_staff_account_cannot_move_a_rate_further_than_its_limit_even_with_the_tick(): void
    {
        $s = $this->staff(['view', 'rates']);

        $this->rates($s, ['gold_24k' => 500000], null, null, ['confirm' => 1])->assertSessionHasErrors('raw.gold_24k');
        $this->assertSame(399000.0, (float) RateInput::where('key', 'gold_24k')->value('raw_per_tola'));
    }

    public function test_a_zero_or_negative_rate_is_refused(): void
    {
        $this->rates($this->admin, ['gold_24k' => 0])->assertSessionHasErrors('raw.gold_24k');
        $this->rates($this->admin, ['gold_24k' => -5])->assertSessionHasErrors('raw.gold_24k');
        $this->assertSame(399000.0, (float) RateInput::where('key', 'gold_24k')->value('raw_per_tola'));
    }

    public function test_the_preview_works_the_new_numbers_out_without_saving_anything(): void
    {
        $this->bar('gold', '10-grams', 10);
        BarPricing::sync();

        $res = $this->actingAs($this->admin)->postJson(route('admin.rate-center.preview'), ['raw' => ['gold_24k' => 400000], 'margin_buy' => 2, 'premium' => ['gold' => ['10' => ['type' => 'percent', 'value' => 10]]]])->assertOk();

        $this->assertSame(408000.0, (float) $res->json('lines.gold_24k.buy_tola'));
        $bar = collect($res->json('bars.gold'))->firstWhere('key', '10');
        $this->assertEqualsWithDelta(408000 / 11.664 * 10 * 1.10, $bar['final'], 0.51);
        $this->assertSame(399000.0, (float) RateInput::where('key', 'gold_24k')->value('raw_per_tola'));   // nothing saved
        $this->assertSame(0, RateAudit::count());
    }

    // ------------------------------------------------------------------ one source of truth for premiums

    public function test_a_premium_saved_once_changes_the_product_the_website_table_and_the_cart_price(): void
    {
        $bar = $this->bar('gold', '10-grams', 10);
        $this->premiums($this->admin, 'gold', ['10' => ['type' => 'percent', 'value' => 5]], null, ['confirm' => 1])->assertSessionHasNoErrors();

        $expected = round(402990 / 11.664 * 10 * 1.05);
        $this->assertEquals($expected, (float) $bar->fresh()->price);

        // the board's 24K ARY Millat row is that bar at the same price; the premium itself is not shown anywhere
        $row = collect($this->getJson('/rates/live')->json('prices'))->firstWhere('key', 'gold_millat:10');
        $this->assertEquals($expected, $row['buy']);
        $this->get(route('rates.index'))->assertOk()->assertSee('24K ARY Millat')->assertSee(number_format($expected))->assertDontSee('+5%');
        $this->assertSame(1, BarPremium::where('metal', 'gold')->where('weight_key', '10')->count());
    }

    public function test_the_public_live_rates_page_shows_the_gold_and_silver_cards_without_any_premium_table(): void
    {
        $this->bar('gold', '10-grams', 10);
        $this->premiums($this->admin, 'gold', ['10' => ['type' => 'percent', 'value' => 50]], null, ['confirm' => 1]);

        $this->get(route('rates.index'))->assertOk()
            ->assertSee('24K')->assertSee('22K')->assertSee('21K')->assertSee('18K')->assertSee('Silver')
            ->assertDontSee('bar prices and premiums')->assertDontSee('+50%');
    }
    public function test_a_fixed_premium_is_a_fixed_amount_per_bar_and_none_removes_it(): void
    {
        $bar = $this->bar('silver', '10-tola', 10, 'tola');
        $base = round(8080 * 10);
        $this->premiums($this->admin, 'silver', ['116.64' => ['type' => 'fixed', 'value' => 2500]], null, ['confirm' => 1])->assertSessionHasNoErrors();
        $this->assertEquals($base + 2500, (float) $bar->fresh()->price);

        $this->premiums($this->admin, 'silver', ['116.64' => ['type' => 'none', 'value' => 0]])->assertSessionHasNoErrors();
        $this->assertEquals($base, (float) $bar->fresh()->price);
    }

    public function test_the_older_premium_pages_no_longer_change_anything_once_the_central_system_is_on(): void
    {
        $this->actingAs($this->admin)->get(route('admin.quick-rates'))->assertRedirect(route('admin.rate-center'));
        $this->actingAs($this->admin)->get(route('admin.rate-premium.index'))->assertRedirect(route('admin.rate-center'));
        $before = \App\Services\MetalPricing::get('gold_bars')['default']['value'];
        $this->actingAs($this->admin)->post(route('admin.pricing.update', 'gold-bars'), ['default' => ['type' => 'percent', 'value' => 9]])->assertRedirect(route('admin.rate-center'));
        $this->assertSame($before, \App\Services\MetalPricing::get('gold_bars')['default']['value']);
    }

    // ------------------------------------------------------------------ switching over

    public function test_switching_to_the_central_system_moves_no_price(): void
    {
        Setting::set(RateEngine::SETTING, 'legacy');
        RateInput::query()->delete();
        Setting::set('premium_source', 'rates');
        MetalRate::query()->delete();
        MetalRate::create(['key' => 'gold_1_tola', 'metal' => 'gold', 'label' => '1 Tola', 'unit' => 'tola', 'quantity' => 1, 'buy' => 400000, 'sell' => 396000, 'premium_type' => 'percent', 'premium_value' => 2, 'sort_order' => 0, 'is_active' => true]);
        MetalRate::create(['key' => 'gold_10_gram', 'metal' => 'gold', 'label' => '10 Gram', 'unit' => 'gram', 'quantity' => 10, 'buy' => 342936, 'sell' => 339500, 'premium_type' => 'percent', 'premium_value' => 3, 'sort_order' => 1, 'is_active' => true]);
        MetalRate::create(['key' => 'silver_1_kg', 'metal' => 'silver', 'label' => '1 KG', 'unit' => 'kg', 'quantity' => 1, 'buy' => 680000, 'sell' => 650000, 'premium_type' => 'percent', 'premium_value' => 7, 'sort_order' => 2, 'is_active' => true]);
        MetalRate::create(['key' => 'silver_1_tola', 'metal' => 'silver', 'label' => '1 Tola', 'unit' => 'tola', 'quantity' => 1, 'buy' => 8000, 'sell' => 7500, 'premium_type' => 'percent', 'premium_value' => 9, 'sort_order' => 3, 'is_active' => true]);
        LiveRates::forget();
        RateEngine::forget();

        $tolaBar = $this->bar('gold', '1-tola', 1, 'tola');
        $tenGramBar = $this->bar('gold', '10-grams', 10);
        $silverKg = $this->bar('silver', '1-kg', 1, 'kg');
        $silverTola = $this->bar('silver', '1-tola', 1, 'tola');
        $ring = Product::create(['category_id' => Category::where('slug', 'rings')->whereHas('parent', fn ($q) => $q->where('slug', 'gold-jewellery'))->firstOrFail()->id, 'name' => 'Ring', 'slug' => 'ring-x', 'stock' => 3, 'is_active' => true, 'metal' => 'Gold', 'purity' => '21K', 'weight' => 5, 'weight_unit' => 'gram', 'pricing_method' => 'live', 'price' => 1]);
        $before = Product::where('pricing_method', 'live')->pluck('price', 'id')->map(fn ($p) => (float) $p)->all();
        $this->assertGreaterThan(1, $before[$tolaBar->id]);

        $report = CentralRates::adopt();

        $this->assertTrue(RateEngine::active());
        foreach ([$tolaBar, $tenGramBar, $silverKg, $silverTola] as $p) {
            $this->assertEqualsWithDelta($before[$p->id], (float) $p->fresh()->price, 1.0, $p->name);   // bars start at today's price
        }
        // jewellery keeps today's price too: it used to carry the premium baked into the rate for its size, and now has its own jewellery premium
        $this->assertEqualsWithDelta($before[$ring->id], (float) $ring->fresh()->price, 1.0);
        $this->assertGreaterThan(0, \App\Services\MetalPricing::get('gold_jewellery')['default']['value']);
        $this->assertArrayHasKey('gold_jewellery', $report['jewellery']);
        $this->assertGreaterThan(0, (float) RateInput::where('key', 'gold_24k')->value('raw_per_tola'));
        $this->assertSame(0.0, RateEngine::marginBuy());
        $this->assertSame(2.0, BarPremium::where('metal', 'gold')->where('weight_key', '11.664')->value('value'));
        $this->assertSame(3.0, BarPremium::where('metal', 'gold')->where('weight_key', '10')->value('value'));
    }

    public function test_the_central_system_can_be_released_and_the_older_one_takes_over_again(): void
    {
        $this->assertTrue(RateEngine::active());
        CentralRates::release();

        $this->assertFalse(RateEngine::active());
        $this->assertSame(5, RateInput::count());   // nothing was deleted
    }

    public function test_switching_over_with_no_older_rates_to_start_from_refuses(): void
    {
        Setting::set(RateEngine::SETTING, 'legacy');
        MetalRate::query()->delete();
        LiveRates::forget();

        $this->expectException(\RuntimeException::class);
        CentralRates::adopt();
    }

    public function test_a_dry_run_reports_what_would_happen_and_keeps_nothing(): void
    {
        Setting::set(RateEngine::SETTING, 'legacy');
        RateInput::query()->delete();
        Setting::set('premium_source', 'rates');
        MetalRate::query()->delete();
        MetalRate::create(['key' => 'gold_1_tola', 'metal' => 'gold', 'label' => '1 Tola', 'unit' => 'tola', 'quantity' => 1, 'buy' => 400000, 'sell' => 396000, 'premium_type' => 'percent', 'premium_value' => 2, 'sort_order' => 0, 'is_active' => true]);
        LiveRates::forget();
        RateEngine::forget();
        $bar = $this->bar('gold', '1-tola', 1, 'tola');
        $price = (float) $bar->fresh()->price;

        $report = CentralRates::adopt(false, true);

        $this->assertTrue($report['dry_run']);
        $this->assertGreaterThan(0, $report['before']);
        $this->assertFalse(RateEngine::active());
        $this->assertSame(0, RateInput::count());
        $this->assertSame(0, BarPremium::count());
        $this->assertSame($price, (float) $bar->fresh()->price);
    }

    public function test_the_product_page_the_cart_and_the_extension_feed_all_follow_the_central_rates(): void
    {
        $bar = $this->bar('gold', '10-grams', 10);
        $this->premiums($this->admin, 'gold', ['10' => ['type' => 'percent', 'value' => 2]]);
        $price = (float) $bar->fresh()->price;
        $this->assertEquals(round(402990 / 11.664 * 10 * 1.02), $price);

        $this->get(route('product.show', $bar))->assertOk()->assertSee(number_format($price));
        $this->post(route('cart.add', $bar), ['quantity' => 1])->assertSessionHasNoErrors();
        $this->get(route('cart.index'))->assertOk()->assertSee(number_format($price));

        $feed = $this->getJson('/api/v1/rates')->assertOk();
        $this->assertSame(402990, $feed->json('gold.rows.0.per_tola'));
        $this->assertSame(34550, $feed->json('gold.rows.0.per_gram'));
        $this->assertSame(8080, $feed->json('silver.per_tola'));
    }

    public function test_a_row_premium_is_set_next_to_its_raw_rate_and_moves_that_row_at_every_size(): void
    {
        $this->rates($this->admin, [], null, null, ['row_premium' => ['gold_22k' => 2]])->assertSessionHasNoErrors();

        $this->assertSame(2.0, (float) RateInput::where('key', 'gold_22k')->value('premium_percent'));
        $rows = collect($this->getJson('/rates/live')->json('prices'))->where('row', 'gold_22k')->keyBy('tab');
        $this->assertEquals(round(365750 * 1.01 * 1.02), $rows['tola']['buy']);
        $this->assertEquals(round(365750 * 1.01 * 1.02 / 11.664 * 5), $rows['5']['buy']);
        $this->assertSame(1, RateAudit::where('scope', 'row_premium')->count());
        $this->assertSame(0.0, (float) RateInput::where('key', 'gold_24k')->value('premium_percent'));
    }

    public function test_a_row_premium_needs_the_premium_permission_not_just_the_rates_one(): void
    {
        $ratesOnly = $this->staff(['view', 'rates']);
        $this->rates($ratesOnly, [], null, null, ['row_premium' => ['gold_22k' => 2]])->assertForbidden();
        $this->assertSame(0.0, (float) RateInput::where('key', 'gold_22k')->value('premium_percent'));

        RateInput::create(['key' => 'silver_tezabi', 'metal' => 'silver', 'label' => 'Tezabi', 'raw_per_tola' => 7000]);
        RateEngine::forget();
        $gold = $this->staff(['view', 'gold_premiums'], 'g@test.com');
        $this->rates($gold, [], null, null, ['row_premium' => ['gold_22k' => 2]])->assertSessionHasNoErrors();
        $this->rates($gold, [], null, null, ['row_premium' => ['silver_tezabi' => 2]])->assertForbidden();   // silver rows need the silver permission
    }

    public function test_a_large_row_premium_change_needs_the_tick(): void
    {
        $this->rates($this->admin, [], null, null, ['row_premium' => ['gold_24k' => 9]])->assertSessionHas('confirm_needed');
        $this->assertSame(0.0, (float) RateInput::where('key', 'gold_24k')->value('premium_percent'));
        $this->rates($this->admin, [], null, null, ['row_premium' => ['gold_24k' => 9], 'confirm' => 1])->assertSessionHasNoErrors();
        $this->assertSame(9.0, (float) RateInput::where('key', 'gold_24k')->value('premium_percent'));
    }

    public function test_the_dashboard_has_no_size_premium_table_for_gold_any_more(): void
    {
        $this->actingAs($this->admin)->get(route('admin.rate-center', ['tab' => 'gold']))->assertOk()
            ->assertDontSee('Rate premium by size')->assertSee('ARY Millat bar premium by weight')->assertSee('Premium %');
    }
}
