<?php

namespace App\Support;

/**
 * The LAX Jewellers Chrome extension promotion on the website: the /chrome-extension page and the footer link and card.
 * Everything here comes from Admin -> Settings -> Chrome extension, with sensible defaults, so nothing needs a code change.
 * The extension itself never reads these settings: its rates come from the website's rates feed (GET /api/v1/rates).
 */
class ChromeExtension
{
    public const DEFAULT_PROMO = 'Live gold and silver rates in your browser. Get the free LAX Jewellers Chrome extension.';

    public const DEFAULT_INTRO = 'The free LAX Jewellers extension puts today\'s gold, silver and diamond rates in Pakistan one click away. Open it from your Chrome toolbar to see 24K, 22K, 21K and 18K gold per gram and per tola, the silver rate, and our diamond price guide, all in PKR and all taken from the same live rates board that runs this website.';

    public const DEFAULT_CTA = 'Install LAX Jewellers Live Rates Extension';

    /** The Chrome Web Store address the admin pasted, or null when none has been set (or it is not a secure web address). */
    public static function storeUrl(): ?string
    {
        $url = trim((string) setting('extension_store_url', ''));

        if ($url === '' || ! preg_match('#^https://[^\s/]+\.[^\s/]+#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return $url;
    }

    /** The small promotion card in the footer. */
    public static function promoEnabled(): bool
    {
        return setting('extension_promo_enabled', '1') === '1';
    }

    /** The "Chrome Extension – Live Rates" link in the footer. */
    public static function footerLinkEnabled(): bool
    {
        return setting('extension_footer_link_enabled', '1') === '1';
    }

    public static function promoText(): string
    {
        return trim((string) setting('extension_promo_text', '')) ?: self::DEFAULT_PROMO;
    }

    public static function intro(): string
    {
        return trim((string) setting('extension_intro', '')) ?: self::DEFAULT_INTRO;
    }

    public static function ctaText(): string
    {
        return trim((string) setting('extension_cta_text', '')) ?: self::DEFAULT_CTA;
    }
}
