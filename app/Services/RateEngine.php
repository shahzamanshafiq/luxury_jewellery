<?php

namespace App\Services;

use App\Models\RateAudit;
use App\Models\RateInput;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * The one live-rate calculation (Admin -> Live Rates & Bar Pricing).
 *
 * Staff type the RAW market rate per tola for each category (24K, 22K, 21K, 18K gold; 999 silver). One global margin is
 * applied to it ONCE, to the per-tola rate, and the per-gram rate is worked out from that final per-tola rate:
 *
 *     final per tola = raw per tola x (1 + margin / 100)
 *     final per gram = final per tola / grams in a tola (11.664)
 *
 * There is a margin for the rate the customer pays (buy) and one for the rate the shop pays (sell). Nothing else ever adds
 * a margin to a gram or a tola rate. Bar premiums are NOT part of these rates: they live in BarPricing and are added only
 * to bar prices. Everything on the site (the Live Rates page, the gold and silver pages, products, the cart, the extension
 * feed) reads its numbers from here, so there is one calculation and nothing to keep in step.
 *
 * Rounding: the final per-tola rate is rounded to 2 decimals, the per-gram rate is shown to 2 decimals, and a product's
 * price is worked out from the unrounded per-gram rate and rounded to the whole rupee once, at the very end.
 *
 * It is switched on by Setting "rates_engine" = "central" (php artisan rates:adopt-central). Until then the older price
 * board and premiums are used exactly as before.
 */
class RateEngine
{
    public const SETTING = 'rates_engine';

    public const MARGIN_BUY = 'rates_margin_buy';

    public const MARGIN_SELL = 'rates_margin_sell';

    public const SILVER_KEY = 'silver_999';

    /** Where the raw rates come from: "manual" (typed in by staff) or "auto" (the live market, with a % adjustment). */
    public const SOURCE = 'rates_source';

    public const ADJUST_GOLD = 'rates_adjust_gold';

    public const ADJUST_SILVER = 'rates_adjust_silver';

    /** JSON: each non-base row's ratio to its base (22K to 24K, Rawa to 24K, Tezabi to silver 999), kept from the last manual rates. */
    public const RATIOS = 'rates_auto_ratios';

    /** key => [label, karat] for gold, in the order they are shown. */
    public const GOLD = [
        'gold_24k' => ['24K', 24],
        'gold_22k' => ['22K', 22],
        'gold_21k' => ['21K', 21],
        'gold_18k' => ['18K', 18],
    ];

    /** Raw rates that are quotes of their own: Rawa (raw gold) and Tezabi silver. key => [metal, label]. */
    public const EXTRA = [
        'gold_rawa' => ['gold', 'Rawa'],
        'silver_tezabi' => ['silver', 'Tezabi'],
    ];

    /** The size tabs of the gold board: key => [label, grams (null = one tola)]. */
    public const SIZES = ['tola' => ['1 Tola', null], '1' => ['1 Gram', 1.0], '2.5' => ['2.5 Gram', 2.5], '5' => ['5 Gram', 5.0], '10' => ['10 Gram', 10.0], '1000' => ['1 KG', 1000.0]];

    protected static ?Collection $inputs = null;

    public static function active(): bool
    {
        return Setting::get(self::SETTING, 'legacy') === 'central';
    }

    public static function forget(): void
    {
        self::$inputs = null;
        Setting::flushCache();
        LiveRates::forget();
    }

    public static function sourceAuto(): bool
    {
        return Setting::get(self::SOURCE, 'manual') === 'auto';
    }

    public static function adjust(string $metal): float
    {
        return (float) Setting::get($metal === 'gold' ? self::ADJUST_GOLD : self::ADJUST_SILVER, 0);
    }

    /** @return array<string, float> */
    public static function ratios(): array
    {
        $r = json_decode((string) Setting::get(self::RATIOS, ''), true);

        return is_array($r) ? array_map('floatval', $r) : [];
    }

    protected static function defaultRatio(string $key): float
    {
        return isset(self::GOLD[$key]) ? self::GOLD[$key][1] / 24 : 1.0;
    }

    protected static function metalOf(string $key): string
    {
        return str_starts_with($key, 'gold') ? 'gold' : 'silver';
    }

    /** The live market price of one tola of pure gold or silver in rupees (spot x dollar rate), before any adjustment; null when there is no reading. */
    public static function marketTola(string $metal): ?float
    {
        $spot = app(SpotRates::class)->current();
        $s = $spot[$metal === 'gold' ? 'XAU' : 'XAG'] ?? null;
        $fx = $spot['USDPKR'] ?? null;
        if (! $s || ! $fx) {
            return null;
        }

        return (float) $s['bid'] / (float) config('rates.grams_per_troy_ounce') * self::tolaGrams() * (float) $fx['mid'];
    }

    public static function marketUpdatedAt(string $metal): ?\Illuminate\Support\Carbon
    {
        $s = app(SpotRates::class)->current()[$metal === 'gold' ? 'XAU' : 'XAG'] ?? null;

        return $s && ! empty($s['updated_at']) ? \Illuminate\Support\Carbon::parse($s['updated_at']) : null;
    }

    /** The raw per-tola rate an input has in auto mode: the market price + the metal's % adjustment, times the row's ratio to its base. */
    public function autoRaw(string $key, ?float $adjustGold = null, ?float $adjustSilver = null): ?float
    {
        $metal = self::metalOf($key);
        $market = self::marketTola($metal);
        if ($market === null) {
            return null;
        }
        $adj = $metal === 'gold' ? ($adjustGold ?? self::adjust('gold')) : ($adjustSilver ?? self::adjust('silver'));

        return round($market * (1 + $adj / 100) * (self::ratios()[$key] ?? self::defaultRatio($key)), 2);
    }
    /** Grams in one tola: the single constant every conversion uses (config rates.grams_per_tola). */
    public static function tolaGrams(): float
    {
        return (float) config('rates.grams_per_tola');
    }

    public static function marginBuy(): float
    {
        return (float) Setting::get(self::MARGIN_BUY, 0);
    }

    public static function marginSell(): float
    {
        return (float) Setting::get(self::MARGIN_SELL, 0);
    }

    /** The raw per-tola rate with the margin added once. */
    public static function finalTola(float $raw, float $margin): float
    {
        return round($raw * (1 + $margin / 100), 2);
    }

    /** The per-gram rate to show, worked out from the final per-tola rate. */
    public static function gramOf(float $finalTola): float
    {
        return round($finalTola / self::tolaGrams(), 2);
    }

    /** @return Collection<string, RateInput> */
    public function inputs(): Collection
    {
        return self::$inputs ??= RateInput::with('editor')->get()->keyBy('key');
    }

    /**
     * One category's rates, or null when no raw rate has been entered for it.
     *
     * @return array{key: string, label: string, metal: string, raw: float, buy_tola: float, buy_gram: float, sell_tola: float, sell_gram: float, buy_gram_exact: float, sell_gram_exact: float, updated_at: ?\Illuminate\Support\Carbon, updated_by: ?string}|null
     */
    public function line(string $key, bool $shown = false): ?array
    {
        $in = $this->inputs()->get($key);
        if (! $in) {
            return null;
        }
        $raw = (float) $in->raw_per_tola;
        $updatedAt = $in->updated_at;
        $updatedBy = $in->editor?->name;
        // Auto: the rate follows the live market (plus the owner's % adjustment), so it is always as fresh as the market reading.
        if (self::sourceAuto() && ($auto = $this->autoRaw($key)) !== null) {
            $raw = $auto;
            $updatedAt = self::marketUpdatedAt(self::metalOf($key)) ?? $updatedAt;
            $updatedBy = 'Live market (auto)';
        }
        if ($raw <= 0) {
            return null;
        }
        $line = self::compute($key, $in->label, $in->metal, $raw, self::marginBuy(), self::marginSell()) + [
            'updated_at' => $updatedAt,
            'updated_by' => $updatedBy,
            'row_premium' => (float) $in->premium_percent,
        ];

        // $shown: the rate as the board shows it, with the row's own hidden premium (per cent) added once to the tola rate.
        return $shown ? self::withRowPremium($line) : $line;
    }

    /** The line with its row premium added to the tola rate (and so to every size divided from it). */
    public static function withRowPremium(array $line): array
    {
        $p = (float) ($line['row_premium'] ?? 0);
        if (abs($p) < 1e-9) {
            return $line;
        }
        $f = 1 + $p / 100;
        $line['buy_tola'] = round($line['buy_tola'] * $f, 2);
        $line['sell_tola'] = min($line['buy_tola'], round($line['sell_tola'] * $f, 2));
        $line['buy_gram'] = self::gramOf($line['buy_tola']);
        $line['sell_gram'] = self::gramOf($line['sell_tola']);
        $line['buy_gram_exact'] = $line['buy_tola'] / self::tolaGrams();
        $line['sell_gram_exact'] = $line['sell_tola'] / self::tolaGrams();

        return $line;
    }

    /**
     * The one formula, on plain numbers (also used to preview a change before it is saved).
     *
     * @return array{key: string, label: string, metal: string, raw: float, buy_tola: float, buy_gram: float, sell_tola: float, sell_gram: float, buy_gram_exact: float, sell_gram_exact: float}
     */
    public static function compute(string $key, string $label, string $metal, float $raw, float $marginBuy, float $marginSell): array
    {
        $buy = self::finalTola($raw, $marginBuy);
        $sell = min($buy, self::finalTola($raw, $marginSell));   // never pay more than we charge
        $grams = self::tolaGrams();

        return [
            'key' => $key, 'label' => $label, 'metal' => $metal, 'raw' => $raw,
            'buy_tola' => $buy, 'buy_gram' => self::gramOf($buy), 'sell_tola' => $sell, 'sell_gram' => self::gramOf($sell),
            'buy_gram_exact' => $buy / $grams, 'sell_gram_exact' => $sell / $grams,
        ];
    }
    /** @return array<string, array> the gold categories that have a rate, keyed by input key */
    public function goldLines(bool $shown = false): array
    {
        $out = [];
        foreach (array_keys(self::GOLD) as $key) {
            if ($line = $this->line($key, $shown)) {
                $out[$key] = $line;
            }
        }

        return $out;
    }

    public function silverLine(): ?array
    {
        return $this->line(self::SILVER_KEY);
    }

    /** The 24K (gold) or 999 (silver) line that bars and the board are priced from. */
    public function base(string $metal): ?array
    {
        return strtolower($metal) === 'gold' ? $this->line('gold_24k') : $this->silverLine();
    }

    /** The latest raw-rate change for an input, for the rise/fall arrow on the Live Rates page. */
    public function lastChange(string $key): float
    {
        $a = RateAudit::where('scope', 'raw_rate')->where('subject', $key)->latest('id')->first();

        return $a && $a->before_value !== null ? (float) $a->after_value - (float) $a->before_value : 0.0;
    }

    public static function sizeGrams(string $size): float
    {
        return self::SIZES[$size][1] ?? self::tolaGrams();
    }

    /** The size (tab) whose premium prices a piece of this weight: the largest size not heavier than it, else the smallest. */
    public static function sizeFor(float $grams): string
    {
        $best = null;
        foreach (array_keys(self::SIZES) as $size) {
            if (self::sizeGrams($size) <= $grams + 1e-6 && ($best === null || self::sizeGrams($size) > self::sizeGrams($best))) {
                $best = $size;
            }
        }

        return $best ?? '1';
    }

    /**
     * Price of $grams of a rate line on one side, with the premium of its row added (never shown to customers):
     * $premium is the BarPremium for that row and size, or null for none. A percentage is taken on the metal value; a fixed
     * amount is for the whole size, so it is spread over its grams.
     */
    public static function priced(array $line, float $grams, string $side, ?\App\Models\BarPremium $premium, ?float $premiumGrams = null): float
    {
        $perGram = $line[$side.'_gram_exact'];
        $size = $premiumGrams ?? $grams;
        $base = $perGram * $size;
        $amount = $premium ? $premium->amount($base) : 0.0;

        return max(0.0, ($base + $amount) / $size * $grams);
    }

    /** The rate-size premium (gold karat rows, silver packing) for a size, or null. */
    public static function ratePremium(string $metal, string $size): ?\App\Models\BarPremium
    {
        return BarPricing::premiumByKey($metal, 'rate:'.$size);
    }

    /** Per-gram rate of a gold karat line (or silver 999) for a piece of this weight: the rate of its size, premium included. */
    public function perGramAt(array $line, float $grams, string $side = 'buy'): float
    {
        if ($line['metal'] === 'silver') {
            $best = null;
            foreach ([self::tolaGrams(), 5 * self::tolaGrams(), 10 * self::tolaGrams(), 1000.0] as $w) {
                if ($w <= $grams + 1e-6 && ($best === null || $w > $best)) {
                    $best = $w;
                }
            }
            $best ??= self::tolaGrams();

            return self::priced($line, $best, $side, BarPricing::premiumFor('silver', $best)) / $best;
        }
        // Gold: the tola rate (with the row's premium) divided: every size is the same per-gram rate.
        return $line[$side.'_gram_exact'];
    }

    /**
     * The price board in the shape LiveRates::board() serves, built from the one calculation. Gold: every row at every size tab
     * (24K and the quotes of their own: ARY Millat bar, Rawa, 22K, 21K, 18K). Silver: the six size rows. Each price already
     * carries its row's own premium, which is set in the dashboard and never shown or sent to customers on its own.
     * Only the 24K rows (and the silver bar sizes) are marked as the rates that price products and feed the ticker.
     *
     * @return array<int, array<string, mixed>>
     */
    public function boardRows(): array
    {
        $rows = [];
        $make = function (string $metal, string $rowKey, string $label, ?string $note, string $sizeLabel, string $unit, float $qty, array $line, ?\App\Models\BarPremium $premium, bool $raw, ?string $tab = null) use (&$rows) {
            $grams = ProductPricing::weightInGrams($qty, $unit);
            $liveBuy = round($line['buy_gram_exact'] * $grams);
            $buy = round(self::priced($line, $grams, 'buy', $premium));
            $sell = min($buy, round(self::priced($line, $grams, 'sell', $premium)));
            $change = $this->lastChange($line['key']) * (1 + self::marginBuy() / 100) * $grams / self::tolaGrams();
            $rows[] = [
                'key' => $rowKey.($tab !== null ? ':'.$tab : ''), 'row' => $rowKey, 'tab' => $tab,
                'label' => $label, 'size' => $sizeLabel, 'raw' => $raw, 'note' => $note, 'metal' => $metal, 'unit' => $unit, 'quantity' => $qty,
                'buy' => $buy, 'sell' => $sell, 'currency' => 'PKR', 'change' => round($change), 'updated_at' => $line['updated_at']?->toIso8601String(),
                'auto' => false, '_live_buy' => $liveBuy, '_premium' => $buy - $liveBuy, '_live_sell' => round($line['sell_gram_exact'] * $grams), '_premium_sell' => 0.0,
            ];
        };

        // Gold: 24K first (it is the rate products and the ticker use), then the rest as the board shows them.
        $goldRows = [
            ['gold_24k', '24K', null, 'gold_24k', 'size', false],
            ['gold_millat', '24K ARY Millat', null, 'gold_24k', 'bar', true],
            ['gold_rawa', 'Rawa', 'Raw gold', 'gold_rawa', 'size', true],
            ['gold_22k', '22K', null, 'gold_22k', 'size', true],
            ['gold_21k', '21K', null, 'gold_21k', 'size', true],
            ['gold_18k', '18K', null, 'gold_18k', 'size', true],
        ];
        foreach ($goldRows as [$rowKey, $label, $note, $input, $kind, $raw]) {
            $line = $this->line($input, $kind !== 'bar');   // the Millat bar takes the 24K rate without the row premium and adds its own bar premium
            if (! $line) {
                continue;
            }
            foreach (self::SIZES as $size => [$sizeLabel, $g]) {
                [$unit, $qty] = $size === 'tola' ? ['tola', 1.0] : ($size === '1000' ? ['kg', 1.0] : ['gram', (float) $g]);
                $premium = $kind === 'bar' ? BarPricing::premiumFor('gold', self::sizeGrams($size)) : null;
                $make('gold', $rowKey, $label, $note, $sizeLabel, $unit, $qty, $line, $premium, $raw, $size);
            }
        }

        // Silver: one row per size, no tabs.
        $silver = $this->silverLine();
        $tola = self::tolaGrams();
        $silverRows = [
            ['silver_10t_pack', '10 Tola', 'QR Packaging', 10.0, 'rate:pack10t', true],
            ['silver_10t_999', '10 Tola', '999', 10.0, null, false],
            ['silver_5t', '5 Tola', 'Bar', 5.0, null, false],
            ['silver_1t', '1 Tola', 'Bar', 1.0, null, false],
        ];
        if ($silver) {
            foreach ($silverRows as [$rowKey, $sizeLabel, $note, $tolas, $rateKey, $raw]) {
                $premium = $rateKey ? BarPricing::premiumByKey('silver', $rateKey) : BarPricing::premiumFor('silver', $tolas * $tola);
                $make('silver', $rowKey, $sizeLabel, $note, $sizeLabel, 'tola', $tolas, $silver, $premium, $raw);
            }
            $make('silver', 'silver_1kg', '1 KG', null, '1 KG', 'kg', 1.0, $silver, BarPricing::premiumFor('silver', 1000.0), false);
        }
        if ($tezabi = $this->line('silver_tezabi', true)) {
            $make('silver', 'silver_tezabi', 'Tezabi', 'Tezabi', '1 Tola', 'tola', 1.0, $tezabi, null, true);
        }

        return $rows;
    }
    /** Writes one line of the history. */
    public static function audit(?int $userId, string $scope, string $subject, string $label, $before, $after, string $via = 'admin'): void
    {
        RateAudit::create([
            'user_id' => $userId, 'scope' => $scope, 'subject' => $subject, 'label' => $label,
            'before_value' => $before === null ? null : (string) $before, 'after_value' => (string) $after, 'via' => $via,
        ]);
    }
}