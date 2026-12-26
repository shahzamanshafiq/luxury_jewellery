<?php

namespace Tests\Feature;

use App\Models\MetalRate;
use App\Models\RatePremiumChange;
use App\Models\Setting;
use App\Models\User;
use App\Services\LiveRates;
use App\Services\MetalPricing;
use App\Services\RatePremium;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Several phones updating the rates: rate-updater accounts, the phone page save, conflicts, limits and the history. */
class RateStaffTest extends TestCase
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
        foreach ([['gold', '1 Gram', 'gram', 1, 35000], ['gold', '1 Tola', 'tola', 1, 400000], ['silver', '1 Tola', 'tola', 1, 8000]] as $i => [$metal, $label, $unit, $qty, $buy]) {
            MetalRate::create(['key' => "{$metal}_{$qty}_{$unit}", 'metal' => $metal, 'label' => $label, 'unit' => $unit, 'quantity' => $qty, 'buy' => $buy, 'sell' => $buy - 1000, 'sort_order' => $i, 'is_active' => true]);
        }
        LiveRates::forget();
    }

    protected function admin(): User
    {
        return User::firstOrCreate(['email' => 'admin@test.com'], ['name' => 'Owner', 'password' => 'password', 'role' => 'admin']);
    }

    protected function staff(string $name = 'Ali'): User
    {
        return User::firstOrCreate(['email' => strtolower($name).'@staff.test'], ['name' => $name, 'password' => 'password', 'role' => 'rates']);
    }

    /** What the phone page posts: the lines as they stand (orig) and the new values, with $changes applied: ['gold_1_tola' => ['buy' => ['percent', 1], 'sell' => ['percent', -1]]]. */
    protected function phone(array $changes, ?array $orig = null): array
    {
        $post = ['premium' => [], 'sell_premium' => [], 'orig' => []];
        foreach (MetalRate::all() as $r) {
            $o = $orig[$r->id] ?? ['bt' => $r->premium_type ?: 'percent', 'bv' => (string) $r->premium_value, 'st' => $r->sell_premium_type ?: 'percent', 'sv' => (string) $r->sell_premium_value];
            $post['orig'][$r->id] = $o;
            $c = $changes[$r->key] ?? [];
            $post['premium'][$r->id] = ['type' => $c['buy'][0] ?? $o['bt'], 'value' => (string) ($c['buy'][1] ?? $o['bv'])];
            $post['sell_premium'][$r->id] = ['type' => $c['sell'][0] ?? $o['st'], 'value' => (string) ($c['sell'][1] ?? $o['sv'])];
        }

        return $post;
    }

    /** The orig values the page showed when it was opened (so a second phone can be simulated). */
    protected function snapshot(): array
    {
        return $this->phone([])['orig'];
    }

    protected function rateId(string $key): int
    {
        return MetalRate::where('key', $key)->value('id');
    }

    protected function buy(string $key): float
    {
        LiveRates::forget();

        return (float) app(LiveRates::class)->prices()->firstWhere('key', $key)['buy'];
    }

    // ---------------------------------------------------------------------

    public function test_a_rate_updater_reaches_the_phone_page_and_nothing_else_in_the_admin(): void
    {
        $staff = $this->staff();
        $this->assertTrue($staff->canUpdateRates());
        $this->assertFalse($staff->isAdmin());

        $this->actingAs($staff)->get('/admin/quick-rates')->assertOk()->assertSee('Ali', false)->assertDontSee('Full page', false);
        foreach (['/admin', '/admin/rate-premium', '/admin/rate-premium/history', '/admin/rate-staff', '/admin/products', '/admin/orders', '/admin/rates'] as $url) {
            $this->actingAs($staff)->get($url)->assertForbidden();
        }
        $this->actingAs($staff)->post('/admin/rate-premium', ['premium' => []])->assertForbidden();   // the full page save stays admin only
        $this->actingAs($this->admin())->get('/admin/quick-rates')->assertOk()->assertSee('Full page', false);
    }

    public function test_signing_in_as_a_rate_updater_lands_on_the_phone_page_and_a_paused_one_cannot_sign_in(): void
    {
        $staff = $this->staff();
        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])->assertRedirect(route('admin.quick-rates'));
        auth()->logout();

        $staff->update(['is_blocked' => true]);
        $this->post('/login', ['email' => $staff->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_phone_save_only_saves_the_lines_that_were_changed_and_writes_the_history(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff)->post('/admin/quick-rates', $this->phone(['gold_1_tola' => ['buy' => ['percent', 2], 'sell' => ['percent', -1]]]))
            ->assertRedirect('/admin/quick-rates')->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertTrue(RatePremium::active());
        $this->assertEquals(408000.0, $this->buy('gold_1_tola'));
        $this->assertEquals(0.0, (float) MetalRate::where('key', 'gold_1_gram')->value('premium_value'));   // untouched lines stay as they were

        $log = RatePremiumChange::with('user')->get();
        $this->assertCount(1, $log);                                    // one line changed, one history row
        $this->assertSame('Ali', $log[0]->user->name);
        $this->assertSame('phone', $log[0]->via);
        $this->assertSame('gold_1_tola', $log[0]->key);
        $this->assertEquals(2.0, $log[0]->buy_value);
        $this->assertEquals(-1.0, $log[0]->sell_value);
        $this->assertEquals(408000.0, $log[0]->final_buy);
        $this->assertEquals(395010.0, $log[0]->final_sell);

        // Pressing Save with nothing changed saves and logs nothing.
        $this->actingAs($staff)->post('/admin/quick-rates', $this->phone([], $this->snapshot()))->assertRedirect('/admin/quick-rates')->assertSessionHas('success', 'You did not change anything, so nothing was saved.');
        $this->assertCount(1, RatePremiumChange::all());
    }

    public function test_two_phones_never_overwrite_each_other(): void
    {
        $first = $this->staff('Ali');
        $second = $this->staff('Bilal');
        $opened = $this->snapshot();   // both phones opened the page at the same moment

        // Ali raises gold 1 tola.
        $this->actingAs($first)->post('/admin/quick-rates', $this->phone(['gold_1_tola' => ['buy' => ['percent', 1]]], $opened))->assertSessionHasNoErrors();
        $this->assertEquals(404000.0, $this->buy('gold_1_tola'));

        // Bilal, still on the old page, changes the SAME line: refused, naming Ali, nothing saved.
        $r = $this->actingAs($second)->post('/admin/quick-rates', $this->phone(['gold_1_tola' => ['buy' => ['percent', 3]], 'silver_1_tola' => ['buy' => ['percent', 5]]], $opened));
        $r->assertSessionHasErrors();
        $this->assertStringContainsString('already changed by Ali', collect(session('errors')->all())->implode(' '));
        $this->assertEquals(404000.0, $this->buy('gold_1_tola'));
        $this->assertEquals(8000.0, $this->buy('silver_1_tola'));   // nothing of Bilal's was saved, not even the other line

        // Bilal changes only a different line from the same old page: saved, and Ali's line is NOT put back.
        $this->actingAs($second)->post('/admin/quick-rates', $this->phone(['silver_1_tola' => ['buy' => ['percent', 5]]], $opened))->assertSessionHasNoErrors();
        $this->assertEquals(8400.0, $this->buy('silver_1_tola'));
        $this->assertEquals(404000.0, $this->buy('gold_1_tola'));
        $this->assertSame(['Ali', 'Bilal'], RatePremiumChange::with('user')->orderBy('id')->get()->map(fn ($c) => $c->user->name)->all());
    }

    public function test_a_rate_updater_cannot_move_a_rate_more_than_the_limit_but_the_owner_can(): void
    {
        $limit = \App\Http\Controllers\Admin\RatePremiumController::STAFF_LIMIT_PERCENT;
        $this->actingAs($this->staff())->post('/admin/quick-rates', $this->phone(['gold_1_tola' => ['buy' => ['percent', 50]]]))->assertSessionHasErrors();   // 50 instead of 0.5
        $this->actingAs($this->staff())->post('/admin/quick-rates', $this->phone(['gold_1_tola' => ['buy' => ['fixed', 80000]]]))->assertSessionHasErrors();
        $this->assertEquals(400000.0, $this->buy('gold_1_tola'));
        $this->assertSame(0, RatePremiumChange::count());

        $this->actingAs($this->staff())->post('/admin/quick-rates', $this->phone(['gold_1_tola' => ['buy' => ['percent', $limit]]]))->assertSessionHasNoErrors();
        $this->assertEquals(440000.0, $this->buy('gold_1_tola'));

        $this->actingAs($this->admin())->post('/admin/quick-rates', $this->phone(['gold_1_tola' => ['buy' => ['percent', 25]]], $this->snapshotAfter()))->assertSessionHasNoErrors();
        $this->assertEquals(500000.0, $this->buy('gold_1_tola'));
    }

    /** The page as it would be opened now. */
    protected function snapshotAfter(): array
    {
        return $this->snapshot();
    }

    public function test_the_phone_page_never_lets_the_sell_rate_go_above_the_buy_rate(): void
    {
        // Lowering the buy rate below the sell rate (399,000) would mean paying more than we charge.
        $this->actingAs($this->staff())->post('/admin/quick-rates', $this->phone(['gold_1_tola' => ['buy' => ['percent', -5]]]))->assertSessionHasErrors();
        $this->assertEquals(400000.0, $this->buy('gold_1_tola'));
        $this->actingAs($this->staff())->post('/admin/quick-rates', $this->phone(['gold_1_tola' => ['buy' => ['percent', -5], 'sell' => ['percent', -8]]]))->assertSessionHasNoErrors();
        $this->assertEquals(380000.0, $this->buy('gold_1_tola'));
    }

    public function test_only_the_owner_manages_the_rate_staff(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/rate-staff', ['name' => 'Sana', 'email' => 'sana@staff.test', 'password' => 'short'])->assertSessionHasErrors('password');
        $this->actingAs($admin)->post('/admin/rate-staff', ['name' => 'Sana', 'email' => 'sana@staff.test', 'password' => 'longenough1', 'phone' => '0300'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $sana = User::where('email', 'sana@staff.test')->firstOrFail();
        $this->assertSame('rates', $sana->role);
        $this->assertTrue(password_verify('longenough1', $sana->password));

        $this->actingAs($admin)->get('/admin/rate-staff')->assertOk()->assertSee('Sana', false)->assertSee('sana@staff.test', false);

        $this->actingAs($admin)->post("/admin/rate-staff/{$sana->id}/toggle")->assertSessionHas('success');
        $this->assertTrue($sana->fresh()->is_blocked);
        $this->actingAs($admin)->post("/admin/rate-staff/{$sana->id}/password", ['password' => 'anotherpass9'])->assertSessionHasNoErrors();
        $this->assertTrue(password_verify('anotherpass9', $sana->fresh()->password));

        // A paused person is signed out on their next request; once allowed again, staff still cannot manage staff.
        $this->actingAs($sana->fresh())->get('/admin/quick-rates')->assertRedirect(route('login'));
        User::whereKey($sana->id)->update(['is_blocked' => false]);
        $this->actingAs($sana->fresh())->post('/admin/rate-staff', ['name' => 'X', 'email' => 'x@x.test', 'password' => 'longenough1'])->assertForbidden();
        $this->actingAs($admin)->post("/admin/rate-staff/{$admin->id}/toggle")->assertNotFound();

        // Removing a person keeps what they changed in the history.
        User::whereKey($sana->id)->update(['is_blocked' => false]);
        $this->actingAs($sana->fresh())->post('/admin/quick-rates', $this->phone(['gold_1_tola' => ['buy' => ['percent', 1]]]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->delete("/admin/rate-staff/{$sana->id}")->assertSessionHas('success');
        $this->assertNull(User::find($sana->id));
        $this->assertSame(1, RatePremiumChange::count());
        $this->assertNull(RatePremiumChange::first()->user_id);
    }

    public function test_the_history_page_shows_who_changed_what_to_the_owner_only(): void
    {
        $this->actingAs($this->staff('Ali'))->post('/admin/quick-rates', $this->phone(['gold_1_tola' => ['buy' => ['percent', 1], 'sell' => ['percent', -1]]]));

        $html = $this->actingAs($this->admin())->get('/admin/rate-premium/history')->assertOk()->getContent();
        foreach (['Ali', 'Gold 1 Tola', '+1%', '-1%', 'Rs 404,000', 'Phone page'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->actingAs($this->staff('Ali'))->get('/admin/rate-premium/history')->assertForbidden();

        // The phone page lists the recent changes by name for everyone who can update rates.
        $this->actingAs($this->staff('Bilal'))->get('/admin/quick-rates')->assertOk()->assertSee('Gold 1 Tola', false)->assertSee('Ali', false);
    }

    public function test_the_full_admin_page_also_writes_the_history_for_lines_it_really_changed(): void
    {
        $payload = $sell = [];
        foreach (MetalRate::all() as $r) {
            $payload[$r->id] = ['type' => 'percent', 'value' => $r->key === 'gold_1_tola' ? '2' : '0'];
            $sell[$r->id] = ['type' => 'percent', 'value' => '0'];
        }
        $this->actingAs($this->admin())->post('/admin/rate-premium', ['premium' => $payload, 'sell_premium' => $sell])->assertSessionHasNoErrors();
        $this->assertCount(1, RatePremiumChange::all());
        $this->assertSame('admin', RatePremiumChange::first()->via);
        $this->assertSame('Owner', RatePremiumChange::first()->user->name);

        $this->actingAs($this->admin())->post('/admin/rate-premium', ['premium' => $payload, 'sell_premium' => $sell])->assertSessionHasNoErrors();
        $this->assertCount(1, RatePremiumChange::all());   // saving the same numbers again adds nothing
    }
}
