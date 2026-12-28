<?php

namespace App\Services;

use App\Models\BarPremium;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Bar pricing: the one place a bar premium lives (Admin -> Live Rates & Bar Pricing -> Gold / Silver bar premiums).
 *
 *     bar price = base metal value + premium           (the packaging charge is separate: it is added in the cart)
 *     base metal value = final 24K (gold) or 999 (silver) per-gram rate x the bar's weight in grams
 *     premium = none, a percentage of the base metal value, or a fixed amount per bar, set for that weight
 *
 * There is exactly one BarPremium row per metal and weight. The bar premium table on the website, every bar product's price,
 * the cart and checkout all read that row, so changing it changes all of them. The main Live Rates table never includes it.
 */
class BarPricing
{
    /** @var array<string, BarPremium>|null */
    protected static ?array $rows = null;

    public static function forget(): void
    {
        self::$rows = null;
    }

    public static function key(float $grams): string
    {
        return MetalPricing::weightKey($grams);
    }

    /** @return array<string, BarPremium> keyed "metal:weight_key" */
    protected static function rows(): array
    {
        if (self::$rows === null) {
            self::$rows = [];
            foreach (BarPremium::all() as $row) {
                self::$rows[$row->metal.':'.$row->weight_key] = $row;
            }
        }

        return self::$rows;
    }

    public static function premiumFor(string $metal, float $grams): ?BarPremium
    {
        return self::rows()[strtolower($metal).':'.self::key($grams)] ?? null;
    }

    public static function premiumByKey(string $metal, string $key): ?BarPremium
    {
        return self::rows()[strtolower($metal).':'.$key] ?? null;
    }

    /** What the premium of this weight adds to a base metal value (0 when no premium is set). */
    public static function amountFor(string $metal, float $grams, float $base): float
    {
        return ($row = self::premiumFor($metal, $grams)) ? $row->amount($base) : 0.0;
    }

    /** A weight's name: "2.5 Grams", "1 Tola", "10 Tola", "1 KG", "1 Ounce". */
    public static function label(float $weight, string $unit): string
    {
        $qty = rtrim(rtrim(number_format($weight, 4, '.', ''), '0'), '.');
        $name = match (strtolower($unit)) {
            'tola' => 'Tola',
            'kg' => 'KG',
            'oz' => 'Ounce',
            default => $weight == 1.0 ? 'Gram' : 'Grams',
        };

        return $qty.' '.$name;
    }

    /**
     * Every bar weight that exists among the store's products, per metal: [weight_key => [label, grams, products, active]].
     * Placeholder "Sample" listings are ignored, like everywhere else on the rate pages.
     *
     * @return array<string, array<string, array{label: string, grams: float, products: Collection, active: int}>>
     */
    public static function weights(): array
    {
        $out = ['gold' => [], 'silver' => []];
        $products = Product::with('category.parent')->whereNotNull('weight')->where('weight', '>', 0)
            ->where(fn ($q) => $q->whereNull('tag')->orWhere('tag', '!=', 'Sample'))->get();

        foreach ($products as $product) {
            $metal = $product->barMetal();
            if (! $metal) {
                continue;
            }
            $grams = (float) $product->weight_grams;
            $key = self::key($grams);
            $out[$metal][$key] ??= ['label' => self::label((float) $product->weight, $product->weight_unit ?: 'gram'), 'grams' => $grams, 'products' => collect(), 'active' => 0];
            $out[$metal][$key]['products']->push($product);
            $out[$metal][$key]['active'] += $product->is_active ? 1 : 0;
        }
        foreach ($out as $metal => $weights) {
            uasort($weights, fn ($a, $b) => $a['grams'] <=> $b['grams']);
            $out[$metal] = $weights;
        }

        return $out;
    }

    /** Makes sure every bar weight has its premium row (new ones start with no premium). Returns how many were created. */
    public static function sync(): int
    {
        $created = 0;
        foreach (self::weights() as $metal => $weights) {
            foreach ($weights as $key => $w) {
                $row = BarPremium::firstOrCreate(['metal' => $metal, 'weight_key' => $key], ['grams' => $w['grams'], 'label' => $w['label'], 'type' => 'none', 'value' => 0]);
                $created += $row->wasRecentlyCreated ? 1 : 0;
            }
        }
        // The premiums of the rate board itself: one per size tab for gold (24K, 22K, 21K, 18K and Rawa rows) and one for the silver 10 tola packing row.
        $rateRows = [];
        foreach (RateEngine::SIZES as $size => [$label]) {
            $rateRows[] = ['gold', 'rate:'.$size, RateEngine::sizeGrams($size), $label.' rate'];
        }
        $rateRows[] = ['silver', 'rate:pack10t', 10 * RateEngine::tolaGrams(), '10 Tola QR Packaging'];
        foreach ($rateRows as [$metal, $key, $grams, $label]) {
            $row = BarPremium::firstOrCreate(['metal' => $metal, 'weight_key' => $key], ['grams' => $grams, 'label' => $label, 'type' => 'none', 'value' => 0]);
            $created += $row->wasRecentlyCreated ? 1 : 0;
        }
        self::forget();

        return $created;
    }

    /**
     * The rate-board premiums (not bar weights) for the dashboard: what the 24K rate (gold) or 999 rate (silver) is at that size, its premium and the result.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function rateTable(string $metal, ?float $baseGram = null, array $overrides = []): array
    {
        $engine = app(RateEngine::class);
        $base = $baseGram !== null ? ['buy_gram_exact' => $baseGram] : $engine->base($metal);
        $rows = [];
        foreach (BarPremium::where('metal', $metal)->where('weight_key', 'like', 'rate:%')->get()->sortBy('grams') as $p) {
            $prem = isset($overrides[$p->weight_key]) ? new BarPremium(['type' => $overrides[$p->weight_key]['type'], 'value' => (float) $overrides[$p->weight_key]['value']]) : $p;
            $value = $base ? $base['buy_gram_exact'] * (float) $p->grams : null;
            $amount = $value !== null ? $prem->amount($value) : null;
            $rows[] = [
                'key' => $p->weight_key, 'label' => $p->label, 'grams' => (float) $p->grams, 'products' => 0, 'active' => 0,
                'type' => $prem->type, 'value' => (float) $prem->value, 'premium_text' => $prem->describe(),
                'base' => $value !== null ? round($value, 2) : null, 'premium' => $amount !== null ? round($amount, 2) : null,
                'final' => $value !== null ? max(0.0, round($value + $amount)) : null, 'packaging_min' => null, 'packaging_max' => null,
                'updated_at' => isset($overrides[$p->weight_key]) ? null : $p->updated_at, 'updated_by' => isset($overrides[$p->weight_key]) ? null : $p->editor?->name,
            ];
        }

        return $rows;
    }

    /**
     * The table behind the admin page and the website: one entry per bar weight with the working shown.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function table(string $metal, bool $onlyAvailable = false, ?float $baseGram = null, array $overrides = []): array
    {
        $engine = app(RateEngine::class);
        // $baseGram / $overrides let the admin preview a rate or premium before saving it, through this same calculation.
        $base = $baseGram !== null ? ['buy_gram_exact' => $baseGram] : $engine->base($metal);
        $rows = [];
        foreach (self::weights()[$metal] ?? [] as $key => $w) {
            if ($onlyAvailable && $w['active'] < 1) {
                continue;
            }
            $prem = isset($overrides[$key]) ? new BarPremium(['type' => $overrides[$key]['type'], 'value' => (float) $overrides[$key]['value']]) : self::premiumFor($metal, $w['grams']);
            $value = $base ? $base['buy_gram_exact'] * $w['grams'] : null;
            $amount = $value !== null ? ($prem ? $prem->amount($value) : 0.0) : null;
            $fees = $w['products']->where('is_active', true)->map(fn (Product $p) => (float) $p->packagingCharge())->unique()->values();
            $rows[] = [
                'key' => $key, 'label' => $w['label'], 'grams' => $w['grams'],
                'products' => $w['products']->count(), 'active' => $w['active'],
                'type' => $prem?->type ?? 'none', 'value' => (float) ($prem?->value ?? 0), 'premium_text' => $prem?->describe() ?? 'none',
                'base' => $value !== null ? round($value, 2) : null,
                'premium' => $amount !== null ? round($amount, 2) : null,
                'final' => $value !== null ? max(0.0, round($value + $amount)) : null,
                'packaging_min' => $fees->min(), 'packaging_max' => $fees->max(),
                'updated_at' => isset($overrides[$key]) ? null : $prem?->updated_at, 'updated_by' => isset($overrides[$key]) ? null : $prem?->editor?->name,
            ];
        }

        return $rows;
    }
}