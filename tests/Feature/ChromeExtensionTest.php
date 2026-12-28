<?php

namespace Tests\Feature;

use App\Models\MetalRate;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\DiamondRates;
use App\Services\LiveRates;
use App\Services\RateTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Chrome extension's rates feed (GET /api/v1/rates), its landing page, the footer link and the admin settings. */
class ChromeExtensionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::flushCache();
        LiveRates::forget();
    }

    protected function board(?\DateTimeInterface $at = null): void
    {
        foreach ([['gold', '1 Tola', 'tola', 1, 438993], ['silver', '1 Tola', 'tola', 1, 7996]] as [$metal, $label, $unit, $qty, $buy]) {
            $rate = MetalRate::create([
                'key' => "{$metal}_1_tola", 'metal' => $metal, 'label' => $label, 'unit' => $unit,
                'quantity' => $qty, 'buy' => $buy, 'sell' => $buy - 4000, 'is_active' => true,
            ]);
            $rate->forceFill(['updated_at' => $at ?? now()])->saveQuietly();
        }
        LiveRates::forget();
    }

    protected function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@t.test', 'password' => 'password', 'role' => 'admin']);
    }

    // ------------------------------------------------------------------
    // The rates feed
    // ------------------------------------------------------------------

    public function test_feed_returns_gold_silver_and_metadata_in_pkr(): void
    {
        $this->board();
        $json = $this->getJson('/api/v1/rates')->assertOk()->json();

        $this->assertTrue($json['ok']);
        $this->assertSame('PKR', $json['currency']);
        $this->assertSame(['24K', '22K', '21K', '18K'], array_column($json['gold']['rows'], 'karat'));
        $this->assertSame('Pure silver (999)', $json['silver']['purity']);
        $this->assertFalse($json['stale']);
        $this->assertNotNull($json['updated_at']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+05:00$/', $json['updated_at']);
        foreach ($json['gold']['rows'] as $row) {
            foreach (['per_gram', 'per_10_gram', 'per_tola'] as $field) {
                $this->assertIsInt($row[$field]);
                $this->assertGreaterThan(0, $row[$field]);
            }
        }
    }

    public function test_feed_figures_are_exactly_what_the_website_pages_show(): void
    {
        $this->board();
        $json = $this->getJson('/api/v1/rates')->assertOk()->json();
        $gold = $this->get('/gold-rate')->assertOk()->getContent();
        $silver = $this->get('/silver-rate')->assertOk()->getContent();
        $live = $this->get('/rates')->assertOk()->getContent();

        // every figure the extension shows is on the website page, formatted the way the page prints it
        foreach ($json['gold']['rows'] as $row) {
            foreach (['per_gram', 'per_10_gram', 'per_tola'] as $field) {
                $this->assertStringContainsString('Rs '.number_format($row[$field]), $gold, $row['karat'].' '.$field);
            }
        }
        $this->assertStringContainsString('Rs '.number_format($json['silver']['per_gram']), $silver);
        $this->assertStringContainsString('Rs '.number_format($json['silver']['per_tola']), $silver);

        // and they are the very numbers RateTables (which builds those pages) computes
        $tables = app(RateTables::class);
        foreach ($tables->gold()['rows'] as $i => $row) {
            $this->assertSame((int) $row['tola'], $json['gold']['rows'][$i]['per_tola']);
            $this->assertSame((int) $row['gram'], $json['gold']['rows'][$i]['per_gram']);
        }
        $this->assertSame((int) $tables->silver()['rows'][0]['tola'], $json['silver']['per_tola']);
        $this->assertNotEmpty($live);
    }

    public function test_feed_follows_the_price_board_nothing_is_hardcoded(): void
    {
        $this->board();
        $before = $this->getJson('/api/v1/rates')->json();

        MetalRate::where('key', 'gold_1_tola')->update(['buy' => 500000]);
        LiveRates::forget();
        $after = $this->getJson('/api/v1/rates')->json();

        $this->assertNotSame($before['gold']['rows'][0]['per_tola'], $after['gold']['rows'][0]['per_tola']);
        $this->assertSame(500000, $after['gold']['rows'][0]['per_tola']);
        $this->assertSame((int) round(500000 * 22 / 24), $after['gold']['rows'][1]['per_tola']);
    }

    public function test_old_rates_are_flagged_stale_so_the_extension_never_calls_them_live(): void
    {
        $this->board(now()->subHours(30));
        $json = $this->getJson('/api/v1/rates')->assertOk()->json();

        $this->assertTrue($json['stale']);
        $this->assertTrue($json['gold']['stale']);
        $this->assertSame(24, $json['stale_after_hours']);
    }

    public function test_feed_reports_unavailable_when_the_board_has_no_prices(): void
    {
        $this->getJson('/api/v1/rates')->assertStatus(503)->assertJson(['ok' => false])->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_diamond_section_is_the_stores_own_rates_or_the_guide_and_is_never_marked_live(): void
    {
        $this->board();
        // with no store rates saved and no USD/PKR rate, there is simply no diamond section (never an invented one)
        $this->assertNull($this->getJson('/api/v1/rates')->json('diamond'));

        DiamondRates::save([
            ['label' => '1 carat, VS1', 'low' => 900000, 'high' => 1200000, 'unit' => 'carat'],
        ], 'Indicative only.', 'LAX Jewellers', '2026-12-20');
        Setting::flushCache();
        $diamond = $this->getJson('/api/v1/rates')->json('diamond');

        $this->assertSame('store_rates', $diamond['type']);
        $this->assertFalse($diamond['live']);
        $this->assertSame('1 carat, VS1', $diamond['rows'][0]['label']);
        $this->assertSame(900000, $diamond['rows'][0]['low']);
        $this->assertSame('per carat', $diamond['rows'][0]['unit']);
        $this->assertSame('2026-12-20', $diamond['updated_on']);
    }

    public function test_feed_only_exposes_public_rate_information(): void
    {
        $this->board();
        Product::create(['category_id' => \App\Models\Category::first()->id, 'name' => 'Secret Ring', 'slug' => 'secret-ring', 'price' => 123456, 'stock' => 1, 'is_active' => true]);
        $res = $this->getJson('/api/v1/rates')->assertOk();
        $body = $res->getContent();

        $this->assertEqualsCanonicalizing(['ok', 'currency', 'tola_grams', 'generated_at', 'updated_at', 'stale', 'stale_after_hours', 'gold', 'silver', 'market', 'diamond', 'links'], array_keys($res->json()));
        foreach (['Secret Ring', 'email', 'password', 'order', 'customer', 'token'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $body);
        }
        // no session or cookie is created for a feed request
        $this->assertEmpty($res->headers->getCookies());
        $res->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('max-age=30', (string) $res->headers->get('Cache-Control'));
    }

    public function test_feed_is_read_only(): void
    {
        $this->board();
        foreach (['post', 'put', 'patch', 'delete'] as $verb) {
            $this->json(strtoupper($verb), '/api/v1/rates', ['gold' => 1])->assertStatus(405);
        }
        $this->assertSame(438993.0, (float) MetalRate::where('key', 'gold_1_tola')->value('buy'));
    }

    public function test_feed_is_rate_limited(): void
    {
        $this->board();
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/rates')->assertOk();
        }
        $this->getJson('/api/v1/rates')->assertStatus(429);
    }

    public function test_existing_live_rates_json_is_unchanged(): void
    {
        $this->board();
        $this->getJson('/rates/live')->assertOk()->assertJsonStructure(['spot', 'prices', 'poll_seconds', 'display']);
    }

    // ------------------------------------------------------------------
    // The landing page
    // ------------------------------------------------------------------

    public function test_landing_page_has_the_required_content_and_seo(): void
    {
        Setting::set('hide_from_search', '0'); // the store is hidden from search engines until launch; this checks the live-site tags
        Setting::flushCache();
        $this->board();
        $html = $this->get('/chrome-extension')->assertOk()->getContent();

        $this->assertStringContainsString('<title>LAX Jewellers Chrome Extension – Live Gold &amp; Silver Rates</title>', $html);
        $this->assertStringContainsString('Get live gold, silver and diamond rates in Pakistan directly from your Chrome browser. Install the free LAX Jewellers Chrome Extension.', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.url('/chrome-extension').'">', $html);
        $this->assertStringContainsString('property="og:title"', $html);
        $this->assertStringContainsString('property="og:image" content="'.asset('media/extension/lax-extension-og.jpg').'"', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('Live Gold &amp; Silver Rates – Right in Your Chrome Browser', $html);
        foreach (['See it in action', 'Everything you need to check the rate', 'How to install', 'Frequently asked questions', 'Privacy information for the extension'] as $heading) {
            $this->assertStringContainsString($heading, $html);
        }
        foreach (['Is the LAX Jewellers Chrome extension free?', 'How frequently do the rates update?', 'Does the extension work on Google Chrome?', 'Where do the rates come from?', 'Does the extension collect personal information?'] as $q) {
            $this->assertStringContainsString($q, $html);
        }
        // internal links to the existing rate pages
        foreach (['/gold-rate', '/silver-rate', '/diamond-rate', '/rates'] as $path) {
            $this->assertStringContainsString('href="'.url($path).'"', $html);
        }
        // structured data: only breadcrumbs, the page and the visible FAQs
        $this->assertStringContainsString('"@type":"FAQPage"', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
        $this->assertStringNotContainsString('SoftwareApplication', $html);
        $this->assertStringContainsString('index, follow', $html);
        // the real screenshots are referenced and exist
        foreach (['popup-gold.png', 'popup-silver-diamond.png', 'popup-offline.png', 'lax-extension-icon.png', 'lax-extension-og.jpg'] as $file) {
            $this->assertFileExists(public_path('media/extension/'.$file));
            $this->assertStringContainsString('media/extension/'.$file, $html);
        }
        $this->assertGreaterThan(0, strlen($html));
    }

    public function test_install_button_is_a_placeholder_until_a_store_link_is_set_and_never_fake(): void
    {
        $html = $this->get('/chrome-extension')->assertOk()->getContent();
        $this->assertStringContainsString('Coming soon to the Chrome Web Store', $html);
        $this->assertStringNotContainsString('chromewebstore', $html);
        $this->assertStringNotContainsString('chrome.google.com/webstore', $html);
        $this->assertStringNotContainsString('>Install Extension<', $html);

        $store = 'https://chromewebstore.google.com/detail/lax-jewellers-live-gold-silver-rates/abcdefghijklmnopabcdefghijklmnop';
        Setting::set('extension_store_url', $store);
        Setting::flushCache();
        $html = $this->get('/chrome-extension')->assertOk()->getContent();
        $this->assertStringContainsString('href="'.$store.'"', $html);
        $this->assertStringContainsString('>Install Extension<', $html);
        $this->assertStringNotContainsString('Coming soon to the Chrome Web Store', $html);
    }

    public function test_unsafe_store_links_are_ignored(): void
    {
        foreach (['javascript:alert(1)', 'http://example.com/ext', 'not a url', 'https://'] as $bad) {
            Setting::set('extension_store_url', $bad);
            Setting::flushCache();
            $html = $this->get('/chrome-extension')->assertOk()->getContent();
            $this->assertStringContainsString('Coming soon to the Chrome Web Store', $html, $bad);
            $this->assertStringNotContainsString('javascript:alert', $html);
        }
    }

    public function test_page_text_is_editable_from_settings(): void
    {
        Setting::set('extension_intro', 'Custom introduction for the extension page.');
        Setting::set('extension_cta_text', 'Get the extension today');
        Setting::flushCache();
        $html = $this->get('/chrome-extension')->assertOk()->getContent();
        $this->assertStringContainsString('Custom introduction for the extension page.', $html);
        $this->assertStringContainsString('Get the extension today', $html);
    }

    public function test_page_is_in_the_sitemap(): void
    {
        $this->get('/sitemap.xml')->assertOk()->assertSee(url('/chrome-extension'), false);
    }

    // ------------------------------------------------------------------
    // Footer
    // ------------------------------------------------------------------

    public function test_footer_has_the_extension_link_once_and_keeps_the_social_links(): void
    {
        Setting::set('instagram_url', 'https://instagram.com/laxjeweller');
        Setting::flushCache();
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'Chrome Extension – Live Rates'));
        $this->assertStringContainsString('href="'.route('extension.index').'">Chrome Extension – Live Rates</a>', $html);
        $this->assertStringContainsString('class="footer-ext"', $html);
        $this->assertStringContainsString('aria-label="Instagram"', $html);
        $this->assertSame(1, substr_count($html, 'class="footer-social"'));
    }

    public function test_footer_link_and_promotion_can_be_switched_off(): void
    {
        Setting::set('extension_footer_link_enabled', '0');
        Setting::flushCache();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('Chrome Extension – Live Rates', $html);
        $this->assertStringContainsString('class="footer-ext"', $html);

        Setting::set('extension_promo_enabled', '0');
        Setting::flushCache();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('class="footer-ext"', $html);
    }

    public function test_footer_promotion_text_is_editable(): void
    {
        Setting::set('extension_promo_text', 'Rates in your toolbar.');
        Setting::flushCache();
        $this->get('/')->assertOk()->assertSee('Rates in your toolbar.');
    }

    // ------------------------------------------------------------------
    // Admin settings
    // ------------------------------------------------------------------

    public function test_admin_can_manage_the_extension_settings_and_guests_cannot(): void
    {
        $this->get('/admin/settings')->assertRedirect();
        $this->post('/admin/settings', ['extension_store_url' => 'https://chromewebstore.google.com/detail/x/y'])->assertRedirect();
        $this->assertNull(Setting::get('extension_store_url'));

        $this->actingAs($this->admin());
        $this->get('/admin/settings')->assertOk()->assertSee('Chrome extension')->assertSee('Chrome Web Store link');

        $store = 'https://chromewebstore.google.com/detail/lax-jewellers-live-gold-silver-rates/abcdefghijklmnopabcdefghijklmnop';
        $this->post('/admin/settings', [
            'extension_store_url' => $store,
            'extension_promo_enabled' => '0',
            'extension_footer_link_enabled' => '1',
            'extension_promo_text' => 'New promo text',
        ])->assertSessionHasNoErrors();
        Setting::flushCache();

        $this->assertSame($store, Setting::get('extension_store_url'));
        $this->assertSame('0', Setting::get('extension_promo_enabled'));
        $this->get('/chrome-extension')->assertSee('href="'.$store.'"', false);
    }

    public function test_admin_cannot_save_an_insecure_store_link(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/settings', ['extension_store_url' => 'http://example.com/extension'])->assertSessionHasErrors('extension_store_url');
        $this->post('/admin/settings', ['extension_store_url' => 'javascript:alert(1)'])->assertSessionHasErrors('extension_store_url');
        $this->assertNull(Setting::get('extension_store_url'));
    }
}
