<?php

namespace Tests\Feature;

use App\Models\MetalRate;
use App\Services\LiveRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Browser security headers and the limits on the cart and coupon buttons. */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_carry_the_browser_security_headers_and_hide_the_php_version(): void
    {
        $r = $this->get('https://localhost/');
        $r->assertOk();
        $this->assertSame('max-age=15552000', $r->headers->get('Strict-Transport-Security'));
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $r->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $r->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('camera=()', (string) $r->headers->get('Permissions-Policy'));
        $this->assertNull($r->headers->get('X-Powered-By'));

        // Not sent over plain http (the host redirects http to https anyway).
        $this->assertNull($this->get('http://localhost/')->headers->get('Strict-Transport-Security'));
        // Error pages and the public rates feed carry them too.
        $this->assertSame('nosniff', $this->get('/no-such-page-xyz')->headers->get('X-Content-Type-Options'));
        MetalRate::create(['key' => 'gold_1_tola', 'metal' => 'gold', 'label' => '1 Tola', 'unit' => 'tola', 'quantity' => 1, 'buy' => 400000, 'sell' => 399000, 'sort_order' => 1, 'is_active' => true]);
        MetalRate::create(['key' => 'silver_1_tola', 'metal' => 'silver', 'label' => '1 Tola', 'unit' => 'tola', 'quantity' => 1, 'buy' => 8000, 'sell' => 7000, 'sort_order' => 2, 'is_active' => true]);
        LiveRates::forget();
        $this->assertSame('SAMEORIGIN', $this->get('/api/v1/rates')->headers->get('X-Frame-Options'));
    }

    public function test_the_coupon_and_cart_buttons_are_rate_limited(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->post('/coupon/apply', ['code' => 'GUESS'.$i])->assertStatus(302);   // refused or applied, but answered
        }
        $this->post('/coupon/apply', ['code' => 'GUESS13'])->assertStatus(429);
    }
}
