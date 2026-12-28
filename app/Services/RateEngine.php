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

    /** key => [label, karat] for gold, in the order they are shown. */
    public const GOLD = [
        'gold_24k' => ['24K', 24],
        'gold_22k' => ['22K', 22],
        'gold_21k' => ['21K', 21],
        'gold_18k' => ['18K', 18],
    ];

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
    public function line(string $key): ?array
    {
        $in = $this->inputs()->get($key);
        if (! $in || (float) $in->raw_per_tola <= 0) {
            return null;
        }
        return self::compute($key, $in->label, $in->metal, (float) $in->raw_per_tola, self::marginBuy(), self::marginSell()) + [
            'updated_at' => $in->updated_at,
            'updated_by' => $in->editor?->name,
        ];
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
    public function goldLines(): array
    {
        $out = [];
        foreach (array_keys(self::GOLD) as $key) {
            if ($line = $this->line($key)) {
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

    /**
     * The price board in the shape LiveRates::board() serves, built from the one calculation: the same 24K (gold) or 999
     * (silver) per-gram rate at every size, with no premium in it (bar premiums are added to bars, never to the rate).
     *
     * @return array<int, array<string, mixed>>
     */
    public function boardRows(): array
    {
        $sizes = [
            'gold' => [['1 Tola', 'tola', 1.0], ['10 Gram', 'gram', 10.0], ['5 Gram', 'gram', 5.0], ['1 Gram', 'gram', 1.0]],
            'silver' => [['1 Tola', 'tola', 1.0], ['5 Tola', 'tola', 5.0], ['10 Tola', 'tola', 10.0], ['1 KG', 'kg', 1.0]],
        ];
        $rows = [];
        foreach (['gold', 'silver'] as $metal) {
            $line = $this->base($metal);
            if (! $line) {
                continue;
            }
            $change = $this->lastChange($line['key']) * (1 + self::marginBuy() / 100);
            foreach ($sizes[$metal] as [$label, $unit, $qty]) {
                $grams = ProductPricing::weightInGrams($qty, $unit);
                $buy = round($line['buy_gram_exact'] * $grams);
                $sell = round($line['sell_gram_exact'] * $grams);
                $rows[] = [
                    'key' => $metal.'_'.str_replace('.', '_', (string) $qty).'_'.$unit,
                    'label' => ucfirst($metal).' — '.$label,
                    'size' => $label,
                    'raw' => false,
                    'note' => null,
                    'metal' => $metal,
                    'unit' => $unit,
                    'quantity' => $qty,
                    'buy' => $buy,
                    'sell' => $sell,
                    'currency' => 'PKR',
                    'change' => round($change * $grams / self::tolaGrams()),
                    'updated_at' => $line['updated_at']?->toIso8601String(),
                    'auto' => false,
                    '_live_buy' => $buy,
                    '_premium' => 0.0,
                    '_live_sell' => $sell,
                    '_premium_sell' => 0.0,
                ];
            }
        }

        return $rows;
    }

    /**
     * What the public Live Rates tables show (and the page's live refresh reads): the final per-tola and per-gram rate of every
     * category, and the bar premium table for the bars that are on sale. Straight from this class and BarPricing, nothing re-worked.
     *
     * @return array{gold: array, silver: ?array, bars: array{gold: array, silver: array}, tola_grams: float}
     */
    public function publicSnapshot(): array
    {
        $row = fn (array $l) => ['key' => $l['key'], 'label' => $l['label'], 'tola' => $l['buy_tola'], 'gram' => $l['buy_gram']];
        $pack = fn ($min, $max) => $max === null ? null : ($min == $max ? (float) $max : [(float) $min, (float) $max]);
        $bars = [];
        foreach (['gold', 'silver'] as $metal) {
            $bars[$metal] = array_map(fn ($r) => [
                'key' => $r['key'], 'label' => $r['label'], 'base' => $r['base'], 'premium_text' => $r['premium_text'],
                'premium' => $r['premium'], 'final' => $r['final'], 'packaging' => $pack($r['packaging_min'], $r['packaging_max']),
            ], BarPricing::table($metal, true));
        }

        return [
            'gold' => array_values(array_map($row, $this->goldLines())),
            'silver' => ($s = $this->silverLine()) ? $row($s) : null,
            'bars' => $bars,
            'tola_grams' => self::tolaGrams(),
        ];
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