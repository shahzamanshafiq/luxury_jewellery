<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * The read-only public rates feed used by the LAX Jewellers Chrome extension (GET /api/v1/rates).
 *
 * It adds no rates and no formulas of its own. Gold and silver come from RateTables, the same class that builds the
 * /gold-rate and /silver-rate pages (the store's price board, Admin -> Live rates, with the rate premium applied), and the
 * diamond part is whatever the website shows on /diamond-rate: the rates typed in Admin -> Diamond rates, or else the
 * converted price guide. Only public rate figures are returned: no products, orders, customers or settings.
 */
class ExtensionRates
{
    public function __construct(protected RateTables $tables, protected DiamondPkr $diamondGuide, protected LiveRates $live)
    {
    }

    /** @return array<string, mixed>|null  null when the price board has neither a gold nor a silver price */
    public function payload(): ?array
    {
        $gold = $this->tables->gold();
        $silver = $this->tables->silver();
        if (! $gold && ! $silver) {
            return null;
        }

        $times = array_filter([$gold['updated_at'] ?? null, $silver['updated_at'] ?? null]);
        // The overall time is the older of the two, so it never overstates how fresh the rates are.
        $updated = $times ? collect($times)->min() : null;
        $stale = ($gold['stale'] ?? false) || ($silver['stale'] ?? false) || $updated === null;

        return [
            'ok' => true,
            'currency' => 'PKR',
            'tola_grams' => (float) config('rates.grams_per_tola'),
            'generated_at' => now()->timezone('Asia/Karachi')->toIso8601String(),
            'updated_at' => $this->iso($updated),
            'stale' => $stale,
            'stale_after_hours' => (int) config('rates.stale_after_hours', 24),
            'gold' => $gold ? [
                'updated_at' => $this->iso($gold['updated_at']),
                'stale' => (bool) $gold['stale'],
                'rows' => array_map(fn ($r) => [
                    'karat' => $r['key'],
                    'per_gram' => (int) $r['gram'],
                    'per_10_gram' => (int) $r['ten_gram'],
                    'per_tola' => (int) $r['tola'],
                ], $gold['rows']),
            ] : null,
            'silver' => $silver && $silver['rows'] ? [
                'updated_at' => $this->iso($silver['updated_at']),
                'stale' => (bool) $silver['stale'],
                'purity' => 'Pure silver (999)',
                'per_gram' => (int) $silver['rows'][0]['gram'],
                'per_10_gram' => (int) $silver['rows'][0]['ten_gram'],
                'per_tola' => (int) $silver['rows'][0]['tola'],
            ] : null,
            'market' => $this->market(),
            'diamond' => $this->diamond(),
            'links' => [
                'site' => url('/'),
                'live_rates' => route('rates.index'),
                'gold_rate' => route('rate.gold'),
                'silver_rate' => route('rate.silver'),
                'diamond_rate' => route('rate.diamond'),
                'contact' => route('page.contact'),
            ],
        ];
    }

    /**
     * The live international market, as the Live Rates page shows it: spot gold and silver in US dollars per troy ounce
     * with the 24 hour change, bid and ask and a short price history, plus the dollar to rupee rate. These are market
     * prices only (no shop margin or premium). Null when no spot price has been recorded yet.
     *
     * @return array<string, mixed>|null
     */
    protected function market(): ?array
    {
        try {
            $spot = $this->live->snapshot()['spot'] ?? null;
        } catch (\Throwable) {
            return null;
        }
        if (! $spot || (empty($spot['gold']) && empty($spot['silver']))) {
            return null;
        }

        $tola = (float) config('rates.grams_per_tola');
        $metal = fn (?array $s) => $s ? [
            'price' => (float) $s['price'],
            'bid' => (float) $s['bid_usd_oz'],
            'ask' => (float) $s['ask_usd_oz'],
            'change' => (float) $s['change'],
            'change_pct' => (float) $s['change_pct'],
            'per_gram' => round((float) $s['usd_per_gram'], 4),
            'per_tola' => round((float) $s['usd_per_gram'] * $tola, 2),
            'history' => array_values(array_map('floatval', $s['history'] ?? [])),
        ] : null;

        return [
            'currency' => 'USD',
            'unit' => 'troy ounce',
            'updated_at' => $this->iso($spot['updated_at'] ? Carbon::parse($spot['updated_at']) : null),
            'usd_pkr' => $spot['usd_pkr']['buy'] ?? null,
            'gold' => $metal($spot['gold'] ?? null),
            'silver' => $metal($spot['silver'] ?? null),
        ];
    }

    /**
     * Diamond information exactly as the website shows it. There is no live diamond market rate, so this is never
     * marked live: it is either the store's own indicative rates or the converted published price guide.
     *
     * @return array<string, mixed>|null
     */
    protected function diamond(): ?array
    {
        if ($manual = DiamondRates::manual()) {
            return [
                'type' => 'store_rates',
                'live' => false,
                'title' => 'Diamond rates set by LAX Jewellers',
                'updated_on' => $manual['updated']?->toDateString(),
                'note' => $manual['note'] ?: 'Indicative rates, not a live market price. The final price depends on the stone and its grading report.',
                'rows' => array_map(fn ($r) => [
                    'label' => $r['label'],
                    'low' => (int) $r['low'],
                    'high' => (int) $r['high'],
                    'unit' => DiamondRates::UNITS[$r['unit'] ?? ''] ?? '',
                ], $manual['rows']),
            ];
        }

        if ($guide = $this->diamondGuide->table()) {
            return [
                'type' => 'price_guide',
                'live' => false,
                'title' => 'Indicative diamond price guide',
                'updated_on' => $guide['researched_on'],
                'note' => 'An indicative range worked out from a published USD price guide at the current USD/PKR rate. Not a live price and not a LAX Jewellers price.',
                'rows' => array_map(fn ($r) => [
                    'label' => $r['carat'].' ct',
                    'per_carat_low' => (int) $r['per_ct'][0],
                    'per_carat_high' => (int) $r['per_ct'][1],
                    'stone_low' => (int) $r['total'][0],
                    'stone_high' => (int) $r['total'][1],
                ], $guide['rows']),
            ];
        }

        return null;
    }

    protected function iso(?Carbon $time): ?string
    {
        return $time?->copy()->timezone('Asia/Karachi')->toIso8601String();
    }
}
