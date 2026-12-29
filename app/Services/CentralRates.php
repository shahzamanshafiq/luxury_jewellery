<?php

namespace App\Services;

use App\Models\BarPremium;
use App\Models\MetalRate;
use App\Models\Product;
use App\Models\RateInput;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Switches the site from the older price board to the central calculation (RateEngine + BarPricing) without moving a price:
 * the new raw rates, margin and bar premiums are worked out from what the board shows today, so every rate and product price
 * starts exactly where it is now. After that the staff change them in Admin -> Live Rates & Bar Pricing.
 *
 *   raw rate     the board's live rate before any premium (24K from the 1 tola gold row; 22K/21K/18K are its 22/24, 21/24, 18/24;
 *                999 silver from the largest silver row, the 1 KG bar)
 *   buy margin   0 (the board's own margins are already inside the raw rate); sell margin keeps today's sell / buy ratio
 *   bar premium  for each bar weight: the premium that weight is paying today (the row it is priced from, premium included)
 *
 * Nothing is deleted. release() puts the older system back in charge; the new tables keep their data.
 */
class CentralRates
{
    /** @return array{before: int, changed: int, inputs: array, premiums: int, staff: int} */
    public static function adopt(bool $force = false, bool $dryRun = false): array
    {
        if (RateEngine::active() && ! $force) {
            throw new RuntimeException('The central rates are already on. Use --force to read them again from the older board.');
        }
        if ($dryRun) {
            DB::beginTransaction();   // everything below is rolled back at the end: nothing is kept
        }
        Setting::set(RateEngine::SETTING, 'legacy');   // read the older board, not the new one
        RateEngine::forget();

        $live = app(LiveRates::class);
        $board = $live->board();
        $gold = $board->where('metal', 'gold')->where('raw', false)->values();
        $silver = $board->where('metal', 'silver')->where('raw', false)->values();
        $goldTola = $gold->first(fn ($r) => $r['unit'] === 'tola' && (float) $r['quantity'] === 1.0) ?? $gold->first();
        if (! $goldTola || (float) $goldTola['_live_buy'] <= 0) {
            throw new RuntimeException('The older rates board has no gold rate to start from. Enter the rates in Admin -> Live Rates & Bar Pricing, then switch on.');
        }

        $tola = RateEngine::tolaGrams();
        $goldGram = (float) $goldTola['_live_buy'] / ProductPricing::weightInGrams((float) $goldTola['quantity'], $goldTola['unit']);
        $ratio = (float) $goldTola['_live_buy'] > 0 ? (float) $goldTola['_live_sell'] / (float) $goldTola['_live_buy'] : 1.0;
        $silverBase = $silver->sortByDesc(fn ($r) => ProductPricing::weightInGrams((float) $r['quantity'], $r['unit']))->first();
        $silverGram = $silverBase ? (float) $silverBase['_live_buy'] / ProductPricing::weightInGrams((float) $silverBase['quantity'], $silverBase['unit']) : 0.0;

        $before = Product::where('pricing_method', 'live')->pluck('price', 'id')->map(fn ($p) => (float) $p)->all();
        $inputs = [];

        DB::transaction(function () use ($gold, $silver, $goldGram, $silverGram, $tola, $ratio, &$inputs) {
            foreach (RateEngine::GOLD as $key => [$label, $karat]) {
                $inputs[$key] = round($goldGram * $tola * $karat / 24, 2);
                RateInput::updateOrCreate(['key' => $key], ['metal' => 'gold', 'label' => $label, 'raw_per_tola' => $inputs[$key]]);
            }
            $inputs[RateEngine::SILVER_KEY] = round($silverGram * $tola, 2);
            RateInput::updateOrCreate(['key' => RateEngine::SILVER_KEY], ['metal' => 'silver', 'label' => 'Silver 999', 'raw_per_tola' => $inputs[RateEngine::SILVER_KEY]]);

            Setting::set(RateEngine::MARGIN_BUY, '0');
            Setting::set(RateEngine::MARGIN_SELL, (string) round(($ratio - 1) * 100, 4));

            BarPricing::sync();
            foreach (['gold' => [$gold, $goldGram], 'silver' => [$silver, $silverGram]] as $metal => [$rows, $baseGram]) {
                $rates = [];
                foreach ($rows as $r) {
                    $g = ProductPricing::weightInGrams((float) $r['quantity'], $r['unit']);
                    if ((float) $r['buy'] > 0 && $g > 0) {
                        $rates[] = ['per_gram' => (float) $r['buy'] / $g, 'grams' => $g, 'note' => (string) ($r['note'] ?? ''), 'label' => $r['size'], 'price' => (float) $r['buy'], 'key' => $r['key']];
                    }
                }
                foreach (BarPremium::where('metal', $metal)->where('weight_key', 'not like', 'rate:%')->get() as $premium) {
                    $picked = $baseGram > 0 ? ProductPricing::pickRate($rates, (float) $premium->grams) : null;
                    $pct = $picked ? round(($picked['per_gram'] / $baseGram - 1) * 100, 4) : 0.0;
                    // Where that is just the row's own percentage premium (the whole-rupee rounding of its rate makes it 3.0001), keep the clean figure.
                    $own = $picked ? MetalRate::where('key', $picked['key'])->first() : null;
                    if ($own && $own->premium_type === 'percent' && abs($pct - (float) $own->premium_value) < 0.01) {
                        $pct = (float) $own->premium_value;
                    }
                    $premium->forceFill(['type' => abs($pct) < 1e-9 ? 'none' : 'percent', 'value' => abs($pct) < 1e-9 ? 0 : $pct])->save();
                }
            }

            // Existing rate staff keep what they could do before (see and update the daily rates); the owner grants more.
            User::where('role', 'rates')->whereNull('rate_permissions')->get()->each(
                fn (User $u) => $u->forceFill(['rate_permissions' => ['view', 'rates', 'history']])->save()
            );

            Setting::set(RateEngine::SETTING, 'central');
        });

        BarPricing::forget();
        RateEngine::forget();

        // Jewellery used to take the premium that was baked into the rate for its size. It now has its own (Admin -> Metal pricing ->
        // Gold / Silver jewellery), started at the typical figure that keeps today's jewellery prices where they are.
        $jewellery = [];
        foreach (['gold_jewellery', 'silver_jewellery'] as $section) {
            $config = MetalPricing::get($section);
            $config['default'] = MetalPricing::zero();
            MetalPricing::save($section, $config);
            $ratios = [];
            foreach (Product::where('pricing_method', 'live')->with('category.parent')->get() as $p) {
                if ($p->pricingGroup() !== $section || ($p->premium_mode ?: 'global') !== 'global' || ($before[$p->id] ?? 0) <= 0) {
                    continue;
                }
                $b = app(ProductPricing::class)->breakdown($p);
                if ($b && $b['base'] > 0 && ($section === 'silver_jewellery' || $b['rule_24k'])) {
                    $ratios[] = ($before[$p->id] / ($b['base'] + $b['making'] + $b['wastage']) - 1) * 100;
                }
            }
            if ($ratios) {
                sort($ratios);
                $pct = max(0.0, round($ratios[intdiv(count($ratios), 2)], 2));
                $config['default'] = ['type' => 'percent', 'value' => $pct, 'unit' => 'piece'];
                MetalPricing::save($section, $config);
                $jewellery[$section] = $pct;
            }
        }
        $changed = app(ProductPricing::class)->repriceAll();
        $after = Product::where('pricing_method', 'live')->with('category.parent')->get();
        $moved = $after->filter(fn ($p) => abs((float) $p->price - ($before[$p->id] ?? (float) $p->price)) >= 1)->count();
        // Bars first: they are the ones that must not move. Then the biggest movers among the rest.
        $samples = $after->filter(fn ($p) => abs((float) $p->price - ($before[$p->id] ?? (float) $p->price)) >= 1)->sortByDesc(fn ($p) => ($p->barMetal() ? 1000 : 0) + abs((float) $p->price - $before[$p->id]) / max(1.0, $before[$p->id]))->take(12)
            ->map(fn ($p) => ['name' => $p->name, 'group' => $p->pricingGroup(), 'before' => $before[$p->id], 'after' => (float) $p->price])->values()->all();
        $groups = [];
        foreach ($after as $p) {
            $was = $before[$p->id] ?? (float) $p->price;
            $g = $groups[$p->pricingGroup()] ?? ['products' => 0, 'moved' => 0, 'max_pct' => 0.0, 'avg_pct' => 0.0];
            $pct = $was > 0 ? ((float) $p->price - $was) / $was * 100 : 0.0;
            $g['products']++;
            $g['moved'] += abs((float) $p->price - $was) >= 1 ? 1 : 0;
            $g['avg_pct'] += $pct;
            $g['max_pct'] = abs($pct) > abs($g['max_pct']) ? $pct : $g['max_pct'];
            $groups[$p->pricingGroup()] = $g;
        }
        foreach ($groups as &$g) {
            $g['avg_pct'] = $g['products'] ? $g['avg_pct'] / $g['products'] : 0.0;
        }
        unset($g);
        $barMoved = $after->filter(fn ($p) => $p->barMetal() && abs((float) $p->price - ($before[$p->id] ?? (float) $p->price)) >= 1)->count();

        // The board's own rows (Rawa, Tezabi, the size premiums of the gold rows, the silver packing row).
        $board = self::upgradeBoard();
        $premiumCount = BarPremium::count();

        if ($dryRun) {
            DB::rollBack();
            Setting::flushCache();
            RateEngine::forget();
            BarPricing::forget();
        }

        return ['before' => count($before), 'changed' => $changed, 'moved' => $moved, 'bars_moved' => $barMoved, 'samples' => $samples, 'dry_run' => $dryRun, 'board' => $board, 'groups' => $groups, 'jewellery' => $jewellery, 'inputs' => $inputs, 'premiums' => $premiumCount, 'staff' => User::where('role', 'rates')->count()];
    }

    /**
     * Fills in what the Live Rates board needs beyond the bar premiums, from the older board's figures, and only where nothing is set yet:
     *   Rawa and Tezabi raw rates, the premium of each gold size tab (the "difference" between tola and gram rates the board always had),
     *   and the premium of the silver 10 tola packing row. Safe to run again: it never overwrites a value someone has entered.
     *
     * @return array<string, mixed>
     */
    public static function upgradeBoard(): array
    {
        $was = Setting::get(RateEngine::SETTING, 'legacy');
        Setting::set(RateEngine::SETTING, 'legacy');   // read the older board for a moment, then put things back
        RateEngine::forget();
        try {
            $board = app(LiveRates::class)->board();
        } finally {
            Setting::set(RateEngine::SETTING, $was);
            RateEngine::forget();
        }
        $tola = RateEngine::tolaGrams();
        $report = ['rawa' => null, 'tezabi' => null, 'gold_sizes' => 0, 'silver_pack' => null];

        $perTola = fn (?array $row) => $row && (float) $row['_live_buy'] > 0
            ? round((float) $row['_live_buy'] / ProductPricing::weightInGrams((float) $row['quantity'], $row['unit']) * $tola, 2) : null;
        foreach ([RateEngine::EXTRA['gold_rawa'] + [2 => 'gold_rawa', 3 => MetalRate::RAWA_KEY, 4 => 'rawa'], RateEngine::EXTRA['silver_tezabi'] + [2 => 'silver_tezabi', 3 => MetalRate::SILVER_PRICE_KEY, 4 => 'tezabi']] as [$metal, $label, $key, $legacyKey, $name]) {
            if ((float) (RateInput::where('key', $key)->value('raw_per_tola') ?? 0) > 0) {
                continue;
            }
            $raw = $perTola($board->firstWhere('key', $legacyKey));
            if ($raw) {
                RateInput::updateOrCreate(['key' => $key], ['metal' => $metal, 'label' => $label, 'raw_per_tola' => $raw]);
                $report[$name] = $raw;
            }
        }

        BarPricing::sync();

        $pack = $board->firstWhere('key', 'silver_10_tola_qr');
        $kg = $board->where('metal', 'silver')->where('raw', false)->sortByDesc(fn ($r) => ProductPricing::weightInGrams((float) $r['quantity'], $r['unit']))->first();
        $row = BarPremium::where('metal', 'silver')->where('weight_key', 'rate:pack10t')->first();
        if ($pack && $kg && $row && $row->type === 'none' && (float) $row->value === 0.0) {
            $baseGram = (float) $kg['_live_buy'] / ProductPricing::weightInGrams((float) $kg['quantity'], $kg['unit']);
            $g = ProductPricing::weightInGrams((float) $pack['quantity'], $pack['unit']);
            $pct = $baseGram > 0 ? round(((float) $pack['buy'] / $g / $baseGram - 1) * 100, 4) : 0.0;
            if (abs($pct) > 1e-9) {
                $row->forceFill(['type' => 'percent', 'value' => $pct])->save();
                $report['silver_pack'] = $pct;
            }
        }
        BarPricing::forget();
        RateEngine::forget();

        return $report;
    }
    /**
     * Switches where the raw rates come from, without moving a price:
     *   to auto    the rates follow the live market (spot x dollar rate) plus a % adjustment per metal. The adjustment starts at
     *              the level that gives today's typed rates, and each row keeps its ratio to its base (22K to 24K, Rawa to 24K, Tezabi to silver).
     *   to manual  today's auto rates are written into the typed rates, so they stay exactly where they are until someone changes them.
     *
     * @return array{from: string, to: string, adjust_gold: float, adjust_silver: float}
     */
    public static function switchSource(string $to, ?float $adjustGold = null, ?float $adjustSilver = null, ?int $userId = null): array
    {
        $from = RateEngine::sourceAuto() ? 'auto' : 'manual';
        $engine = app(RateEngine::class);
        $inputs = RateInput::all()->keyBy('key');
        $raw = fn (string $k) => (float) ($inputs->get($k)?->raw_per_tola ?? 0);

        DB::transaction(function () use ($to, $from, $adjustGold, $adjustSilver, $userId, $engine, $inputs, $raw) {
            if ($to === 'auto') {
                $gold = RateEngine::marketTola('gold');
                $silver = RateEngine::marketTola('silver');
                if ($gold === null || $silver === null) {
                    throw new RuntimeException('The live market price is not available right now, so Auto cannot be switched on. Try again in a minute.');
                }
                if ($from === 'manual') {
                    $ratios = [];
                    foreach (['gold_22k', 'gold_21k', 'gold_18k', 'gold_rawa'] as $k) {
                        $ratios[$k] = $raw('gold_24k') > 0 && $raw($k) > 0 ? round($raw($k) / $raw('gold_24k'), 10) : (RateEngine::GOLD[$k][1] ?? 24) / 24;
                    }
                    $ratios['silver_tezabi'] = $raw('silver_999') > 0 && $raw('silver_tezabi') > 0 ? round($raw('silver_tezabi') / $raw('silver_999'), 10) : 1.0;
                    Setting::set(RateEngine::RATIOS, json_encode($ratios));
                }
                $g = $adjustGold ?? ($from === 'manual' ? ($raw('gold_24k') > 0 ? round(($raw('gold_24k') / $gold - 1) * 100, 6) : 0.0) : RateEngine::adjust('gold'));
                $s = $adjustSilver ?? ($from === 'manual' ? ($raw('silver_999') > 0 ? round(($raw('silver_999') / $silver - 1) * 100, 6) : 0.0) : RateEngine::adjust('silver'));
                foreach ([[RateEngine::ADJUST_GOLD, 'gold', $g, 'Gold market adjustment %'], [RateEngine::ADJUST_SILVER, 'silver', $s, 'Silver market adjustment %']] as [$setting, $metal, $new, $label]) {
                    $old = RateEngine::adjust($metal);
                    Setting::set($setting, (string) $new);
                    if (abs($old - $new) > 1e-9) {
                        RateEngine::audit($userId, 'source', $setting, $label, $old, $new);
                    }
                }
                Setting::set(RateEngine::SOURCE, 'auto');
            } else {
                if ($from === 'auto') {
                    foreach ($inputs as $key => $in) {
                        $value = $engine->autoRaw($key);
                        if ($value !== null && $value > 0) {
                            $in->forceFill(['raw_per_tola' => $value, 'updated_by' => $userId])->save();
                        }
                    }
                }
                Setting::set(RateEngine::SOURCE, 'manual');
            }
            if ($from !== $to) {
                RateEngine::audit($userId, 'source', 'rates_source', 'Rates source', $from, $to);
            }
        });
        RateEngine::forget();

        return ['from' => $from, 'to' => $to, 'adjust_gold' => RateEngine::adjust('gold'), 'adjust_silver' => RateEngine::adjust('silver')];
    }
    /** Puts the older board and premiums back in charge (the central tables keep their data). */
    public static function release(): int
    {
        Setting::set(RateEngine::SETTING, 'legacy');
        RateEngine::forget();

        return app(ProductPricing::class)->repriceAll();
    }
}