<?php

namespace App\Services;

use App\Models\MetalRate;
use Illuminate\Support\Carbon;

/**
 * The numbers on the /gold-rate and /silver-rate pages.
 *
 * They are worked out exactly like product prices are (see ProductPricing): the store's price board
 * (Admin → Live rates, "buy" column) gives a per-gram rate for the 24K / pure metal, and a lower
 * purity is that rate times its purity factor (22K = 22/24, 21K = 21/24, 18K = 18/24). Silver is shown as pure silver (999) by size.
 * Nothing is typed in: change the board and these pages, the product pages and the cart all follow.
 */
class RateTables
{
    /** Gold purities shown, in order. */
    public const KARATS = ['24K', '22K', '21K', '18K'];

    /** The silver rate is shown for pure silver (999) only: [label, purity text understood by ProductPricing::purityFactor]. */
    public const SILVER = [['Pure silver (999)', '999']];

    /** Weights the Gold Rate Calculator prices: [label, grams]. Grams of a tola come from config('rates.grams_per_tola'). */
    public static function weights(): array
    {
        $tola = ProductPricing::gramsPerUnit('tola');

        return [['10 Tola', 10 * $tola], ['1 Tola', $tola], ['10 Grams', 10.0], ['7.5 Grams', 7.5], ['5 Grams', 5.0], ['2.5 Grams', 2.5], ['1 Gram', 1.0]];
    }

    /** Sizes the silver rate page lists: [label, grams]. */
    public static function silverSizes(): array
    {
        $tola = ProductPricing::gramsPerUnit('tola');

        return [['1 Gram', 1.0], ['5 Grams', 5.0], ['10 Grams', 10.0], ['1 Tola', $tola], ['10 Tola', 10 * $tola], ['1 KG', 1000.0]];
    }

    public function __construct(protected ProductPricing $pricing, protected LiveRates $rates)
    {
    }

    /**
     * The Rawa (raw 24K) gold rate from its own row on the price board (Admin -> Live rates), or null when
     * that row is switched off or has no price. It is a quote of its own: it never prices products.
     *
     * @return array{tola: float, ten_gram: float, gram: float, updated_at: ?Carbon}|null
     */
    public function rawa(): ?array
    {
        $raw = $this->rawPerGram(MetalRate::RAWA_KEY);
        if (! $raw) {
            return null;
        }

        return [
            'tola' => round($raw['per_gram'] * ProductPricing::gramsPerUnit('tola')),
            'ten_gram' => round($raw['per_gram'] * 10),
            'gram' => round($raw['per_gram']),
            'updated_at' => $raw['updated_at'],
        ];
    }

    /** What a board row's premium does to its live rate: final buy / live buy (1.0 = none), or null when the row is off or has no price. */
    protected function premiumRatio(string $key): ?float
    {
        $row = $this->rates->board()->firstWhere('key', $key);
        $live = (float) ($row['_live_buy'] ?? 0);
        $final = (float) ($row[ProductPricing::RATE_COLUMN] ?? 0);

        return $live > 0 && $final > 0 ? $final / $live : null;
    }

    /** Board rows of a metal at their LIVE rate (premium not added), in the shape ProductPricing::pickRate() reads. */
    protected function liveRows(string $metal): array
    {
        $out = [];
        foreach ($this->rates->board()->where('metal', strtolower($metal))->where('raw', false) as $row) {
            $price = (float) $row['_live_buy'];
            $grams = ProductPricing::weightInGrams((float) $row['quantity'], $row['unit']);
            if ($price <= 0 || $grams <= 0) {
                continue;
            }
            $out[] = ['per_gram' => $price / $grams, 'label' => $row['size'], 'price' => $price, 'updated_at' => $row['updated_at'] ?? null,
                'grams' => $grams, 'key' => $row['key'], 'note' => (string) ($row['note'] ?? '')];
        }

        return $out;
    }

    /**
     * Per-gram rate and time of a "quote of its own" board row (Rawa gold, Silver price), or null when that row is
     * switched off, missing or has no price.
     *
     * @return array{per_gram: float, updated_at: ?Carbon}|null
     */
    protected function rawPerGram(string $key): ?array
    {
        $row = $this->rates->prices()->firstWhere('key', $key);
        $price = (float) ($row[ProductPricing::RATE_COLUMN] ?? 0);
        $grams = $row ? ProductPricing::weightInGrams((float) $row['quantity'], $row['unit']) : 0;
        if ($price <= 0 || $grams <= 0) {
            return null;
        }
        $updated = $row['updated_at'] ?? null;

        return ['per_gram' => $price / $grams, 'updated_at' => $updated ? Carbon::parse($updated)->timezone('Asia/Karachi') : null];
    }

    /** @return array{updated_at: ?Carbon, stale: bool, source: string, rows: array<int, array>}|null  null when the board has no gold price */
    public function gold(): ?array
    {
        if (RateEngine::active()) {
            return $this->centralGold();
        }

        $rows = array_map(fn ($k) => [$k, $k.' gold', $k], self::KARATS);

        $table = $this->build('Gold', $rows, fn ($label, $purity) => ProductPricing::purityFactor('gold', $purity));
        if ($table) {
            $table['rawa'] = $this->rawa();
        }

        return $table;
    }

    /** @return array{updated_at: ?Carbon, stale: bool, source: string, rows: array<int, array>}|null */
    public function silver(): ?array
    {
        if (RateEngine::active()) {
            return $this->centralSilver();
        }

        $rows = array_map(fn ($s) => [$s[1], $s[0], $s[1]], self::SILVER);

        $table = $this->build('Silver', $rows, fn ($label, $purity) => ProductPricing::purityFactor('silver', $purity));
        if ($table && $table['rows']) {
            // One price per size, from the board row of that size (the same rates products and the cart use).
            $board = $this->pricing->rateRows('Silver');
            $f = $table['rows'][0]['factor'];
            // "Silver price (not bar)": the live rate of each size WITHOUT the bar premium, with the premium set on the Silver price
            // row instead (none to begin with), so it is lower than the bar rate at every size and keeps the bulk sizes' own rates.
            $ratio = $this->premiumRatio(MetalRate::SILVER_PRICE_KEY);
            $live = $ratio ? $this->liveRows('Silver') : [];
            $table['sizes'] = array_map(fn ($s) => [
                'label' => $s[0], 'grams' => $s[1],
                'price' => round((ProductPricing::pickRate($board, $s[1])['per_gram'] ?? 0) * $f * $s[1]),
                'price_alt' => $ratio ? round((ProductPricing::pickRate($live, $s[1])['per_gram'] ?? 0) * $ratio * $f * $s[1]) : null,
            ], self::silverSizes());
            $table['has_alt'] = $ratio && collect($table['sizes'])->every(fn ($s) => ($s['price_alt'] ?? 0) > 0);
        }

        return $table;
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string}>  $purities  [key, label, purity text]
     */
    protected function build(string $metal, array $purities, callable $factor): ?array
    {
        $display = $this->pricing->displayRate($metal);
        $rate = $this->pricing->rateFor($metal);
        if (! $display || ! $rate) {
            return null;
        }

        $tola = ProductPricing::gramsPerUnit('tola');
        // Each size is priced from the board row of that size (1 tola from the 1 tola row, 10 grams from the 10 gram row ...),
        // so these pages show exactly the rates on the Live Rates page and on products.
        $board = $this->pricing->rateRows($metal);
        $perGramFor = fn (float $grams, float $f) => (ProductPricing::pickRate($board, $grams) ?? $rate)['per_gram'] * $f;
        $rows = [];
        foreach ($purities as [$key, $label, $purity]) {
            $f = $factor($label, $purity);
            if ($f === null) {
                continue;
            }
            $rows[] = [
                'key' => $key,
                'label' => $label,
                'factor' => $f,
                'tola' => round($perGramFor($tola, $f) * $tola),
                'ten_gram' => round($perGramFor(10.0, $f) * 10),
                'gram' => round($perGramFor(1.0, $f)),
                'weights' => array_map(fn ($w) => ['label' => $w[0], 'grams' => $w[1], 'price' => round($perGramFor($w[1], $f) * $w[1])], self::weights()),
            ];
        }

        return [
            'metal' => $metal,
            'updated_at' => $display['updated_at']?->copy()->timezone('Asia/Karachi'),
            'stale' => $display['stale'],
            'base_label' => $rate['label'],
            'base_price' => $rate['price'],
            'tola_grams' => $tola,
            'rows' => $rows,
        ];
    }

    /** The weights the calculator and the size tables list, each priced at the rate of its size (premium included): [label, grams, price]. */
    protected function sizesFor(array $line, array $weights): array
    {
        $engine = app(RateEngine::class);

        return array_map(fn ($w) => ['label' => $w[0], 'grams' => $w[1], 'price' => round($engine->perGramAt($line, $w[1]) * $w[1])], $weights);
    }

    protected function centralMeta(?array $line): array
    {
        $updated = $line['updated_at']?->copy()->timezone('Asia/Karachi');

        return [
            'updated_at' => $updated,
            'stale' => $updated === null || $updated->lt(now()->subHours((int) config('rates.stale_after_hours', 24))),
            'tola_grams' => RateEngine::tolaGrams(),
        ];
    }

    /** Gold by karat, each from its own raw rate: the same figures as the 1 tola, 10 gram and 1 gram tabs of the Live Rates board. */
    protected function centralGold(): ?array
    {
        $engine = app(RateEngine::class);
        $lines = $engine->goldLines(true);
        if (! $lines) {
            return null;
        }
        $tola = RateEngine::tolaGrams();
        $rows = [];
        foreach ($lines as $key => $l) {
            $perTola = $engine->perGramAt($l, $tola) * $tola;
            $perGram = $engine->perGramAt($l, 1.0);
            $rows[] = [
                'key' => $l['label'], 'label' => $l['label'], 'factor' => RateEngine::GOLD[$key][1] / 24, 'raw' => $l['raw'],
                'tola' => round($perTola), 'tola_exact' => round($perTola, 2),
                'ten_gram' => round($engine->perGramAt($l, 10.0) * 10), 'gram' => round($perGram), 'gram_exact' => round($perGram, 2),
                'sell_tola' => round($engine->perGramAt($l, $tola, 'sell') * $tola), 'sell_gram' => round($engine->perGramAt($l, 1.0, 'sell')),
                'weights' => $this->sizesFor($l, self::weights()),
            ];
        }
        $base = $lines['gold_24k'] ?? reset($lines);

        return ['metal' => 'Gold', 'base_label' => $base['label'], 'base_price' => $base['buy_tola'], 'rows' => $rows, 'rawa' => null] + $this->centralMeta($base);
    }

    /** Pure silver (999): every size at the rate of its own size row. */
    protected function centralSilver(): ?array
    {
        $engine = app(RateEngine::class);
        $l = $engine->silverLine();
        if (! $l) {
            return null;
        }
        $tola = RateEngine::tolaGrams();
        $perGram = $engine->perGramAt($l, 1.0);

        return [
            'metal' => 'Silver', 'base_label' => $l['label'], 'base_price' => $l['buy_tola'],
            'rows' => [[
                'key' => 'Pure silver (999)', 'label' => 'Pure silver (999)', 'factor' => 1.0, 'raw' => $l['raw'],
                'tola' => round($engine->perGramAt($l, $tola) * $tola), 'tola_exact' => round($engine->perGramAt($l, $tola) * $tola, 2),
                'ten_gram' => round($engine->perGramAt($l, 10.0) * 10), 'gram' => round($perGram), 'gram_exact' => round($perGram, 2),
                'sell_tola' => round($engine->perGramAt($l, $tola, 'sell') * $tola), 'sell_gram' => round($engine->perGramAt($l, 1.0, 'sell')),
                'weights' => [],
            ]],
            'sizes' => array_map(fn ($s) => $s + ['price_alt' => null], $this->sizesFor($l, self::silverSizes())),
            'has_alt' => false,
        ] + $this->centralMeta($l);
    }
}