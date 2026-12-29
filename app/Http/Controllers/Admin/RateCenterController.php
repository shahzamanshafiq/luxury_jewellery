<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BarPremium;
use App\Models\RateAudit;
use App\Models\RateInput;
use App\Models\Setting;
use App\Models\User;
use App\Services\BarPricing;
use App\Services\CentralRates;
use App\Services\DiamondRates;
use App\Services\ProductPricing;
use App\Services\RateEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin -> Live Rates & Bar Pricing: the one page where rates and bar premiums are set, for the owner and for rate staff.
 * What a person may change is decided on the server from their permissions (User::canRate), never only by what the page shows.
 *
 *   Live rates     raw per-tola rates (24K, 22K, 21K, 18K, silver 999), the global margin, and the stone / diamond rate
 *   Gold bars      one premium per gold bar weight
 *   Silver bars    one premium per silver bar weight
 *   History        who changed what, when, before and after
 *
 * Every save: checks the permission, refuses a line someone else changed since the page was opened, asks for a tick when a
 * change is large, writes the history, and re-prices every live-rate product from the one calculation (RateEngine / BarPricing).
 */
class RateCenterController extends Controller
{
    /** A rate moves more than this (per cent of its current value) and the person must confirm it. */
    public const CONFIRM_RATE_PERCENT = 3.0;

    /** The margin moves more than this many points and the person must confirm it. */
    public const CONFIRM_MARGIN_POINTS = 1.0;

    /** A percentage bar premium moves more than this many points, or a fixed one more than this many rupees: confirm. */
    public const CONFIRM_PREMIUM_POINTS = 3.0;

    public const CONFIRM_PREMIUM_RUPEES = 10000;

    /** The furthest a rate-staff account may move a raw rate (per cent) or the margin (points) in one save. The owner has no limit. */
    public const STAFF_RATE_LIMIT_PERCENT = 10.0;

    public const STAFF_MARGIN_LIMIT_POINTS = 3.0;

    public function index(Request $request, RateEngine $engine): View
    {
        $user = $request->user();
        abort_unless($user->canRate('view'), 403, 'You are not allowed to see the rates.');
        BarPricing::sync();

        $inputs = $engine->inputs();
        $lines = [];
        foreach (RateEngine::GOLD + ['gold_rawa' => ['Rawa', 24], RateEngine::SILVER_KEY => ['Silver 999', 0], 'silver_tezabi' => ['Tezabi', 0]] as $key => [$label, $karat]) {
            $in = $inputs->get($key);
            $lines[$key] = ($in ? $engine->line($key, true) : null) ?? ['key' => $key, 'label' => $label, 'metal' => str_starts_with($key, 'gold') ? 'gold' : 'silver', 'raw' => 0.0, 'buy_tola' => 0.0, 'buy_gram' => 0.0, 'sell_tola' => 0.0, 'sell_gram' => 0.0, 'updated_at' => $in?->updated_at, 'updated_by' => $in?->editor?->name];
            $lines[$key]['raw_now'] = (float) ($in?->raw_per_tola ?? 0);
            $lines[$key]['row_now'] = (float) ($in?->premium_percent ?? 0);
            if (RateEngine::sourceAuto() && $lines[$key]['raw'] > 0) {
                $lines[$key]['raw_now'] = $lines[$key]['raw'];   // what the market gives right now
            }
        }

        $bars = ['gold' => BarPricing::table('gold'), 'silver' => BarPricing::table('silver')];
        $rateRows = ['gold' => BarPricing::rateTable('gold'), 'silver' => BarPricing::rateTable('silver')];

        return view('admin.rate-center', [
            'user' => $user,
            'perm' => array_flip($user->ratePermissions()),
            'lines' => $lines,
            'marginBuy' => RateEngine::marginBuy(),
            'marginSell' => RateEngine::marginSell(),
            'bars' => $bars,
            'rateRows' => $rateRows,
            'stone' => DiamondRates::stored(),
            'stoneUnits' => DiamondRates::UNITS,
            'tolaGrams' => RateEngine::tolaGrams(),
            'auto' => RateEngine::sourceAuto(),
            'adjustGold' => RateEngine::adjust('gold'),
            'adjustSilver' => RateEngine::adjust('silver'),
            'marketGold' => RateEngine::marketTola('gold'),
            'marketSilver' => RateEngine::marketTola('silver'),
            'changes' => $user->canRate('history') ? RateAudit::with('user')->latest('id')->paginate(30)->appends(['tab' => 'history']) : collect(),
            'central' => RateEngine::active(),
            'confirmNeeded' => session('confirm_needed'),
            'tab' => in_array($request->query('tab'), ['rates', 'gold', 'silver', 'history'], true) ? $request->query('tab') : 'rates',
            'limits' => ['rate' => self::STAFF_RATE_LIMIT_PERCENT, 'margin' => self::STAFF_MARGIN_LIMIT_POINTS],
        ]);
    }

    public function history(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canRate('history'), 403, 'You are not allowed to see the history.');

        return redirect()->route('admin.rate-center', ['tab' => 'history']);
    }

    /** What the rates and bar prices would be with the typed values, through the same calculation, without saving. */
    public function preview(Request $request): JsonResponse
    {
        abort_unless($request->user()->canRate('view'), 403);
        $engine = app(RateEngine::class);

        $buyM = is_numeric($request->input('margin_buy')) ? (float) $request->input('margin_buy') : RateEngine::marginBuy();
        $sellM = is_numeric($request->input('margin_sell')) ? (float) $request->input('margin_sell') : RateEngine::marginSell();
        $lines = [];
        $plain = [];   // without the row premium: what bars and jewellery are priced from
        foreach ($engine->inputs() as $key => $in) {
            $stored = (float) $in->raw_per_tola;
            if (RateEngine::sourceAuto()) {
                $ag = is_numeric($request->input('adjust_gold')) ? (float) $request->input('adjust_gold') : null;
                $as = is_numeric($request->input('adjust_silver')) ? (float) $request->input('adjust_silver') : null;
                $raw = $engine->autoRaw($key, $ag, $as) ?? $stored;
            } else {
                $raw = is_numeric($request->input("raw.$key")) ? (float) $request->input("raw.$key") : $stored;
            }
            $prem = is_numeric($request->input("row_premium.$key")) ? (float) $request->input("row_premium.$key") : (float) $in->premium_percent;
            $plain[$key] = $raw > 0 ? RateEngine::compute($key, $in->label, $in->metal, $raw, $buyM, $sellM) : null;
            $lines[$key] = $plain[$key] ? RateEngine::withRowPremium($plain[$key] + ['row_premium' => $prem]) : null;
        }

        $bars = [];
        foreach (['gold' => 'gold_24k', 'silver' => RateEngine::SILVER_KEY] as $metal => $baseKey) {
            $overrides = [];
            foreach ((array) $request->input("premium.$metal", []) as $key => $p) {
                if (in_array($p['type'] ?? null, array_keys(BarPremium::TYPES), true) && is_numeric($p['value'] ?? null)) {
                    $overrides[(string) $key] = ['type' => $p['type'], 'value' => (float) $p['value']];
                }
            }
            $bars[$metal] = $plain[$baseKey] ? array_merge(BarPricing::table($metal, false, $plain[$baseKey]['buy_gram_exact'], $overrides), BarPricing::rateTable($metal, $plain[$baseKey]['buy_gram_exact'], $overrides)) : [];
        }

        return response()->json(['lines' => $lines, 'bars' => $bars]);
    }

    // ------------------------------------------------------------------ saving the live rates

    public function saveRates(Request $request): RedirectResponse
    {
        $user = $request->user();
        $keys = array_keys(RateEngine::GOLD + RateEngine::EXTRA + [RateEngine::SILVER_KEY => 1]);
        $data = $request->validate([
            'raw' => ['array'],
            'raw.*' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'margin_buy' => ['nullable', 'numeric', 'between:-50,100'],
            'margin_sell' => ['nullable', 'numeric', 'between:-50,100'],
            'row_premium' => ['array'],
            'row_premium.*' => ['nullable', 'numeric', 'between:-50,100'],
            'orig' => ['array'],
            'stone' => ['nullable', 'array', 'max:30'],
            'stone.*.label' => ['nullable', 'string', 'max:120'],
            'stone.*.low' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'stone.*.high' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
            'stone.*.unit' => ['nullable', 'in:'.implode(',', array_keys(DiamondRates::UNITS))],
            'confirm' => ['nullable', 'boolean'],
        ]);
        $orig = $data['orig'] ?? [];
        $inputs = app(RateEngine::class)->inputs();

        $changes = [];   // [scope, subject, label, before, after, kind(rate|margin), percentMove]
        $conflicts = [];
        $errors = [];
        $big = [];

        foreach ($keys as $key) {
            if (! array_key_exists($key, $data['raw'] ?? []) || ($data['raw'][$key] ?? '') === null || $data['raw'][$key] === '') {
                continue;
            }
            $new = round((float) $data['raw'][$key], 2);
            $now = (float) ($inputs->get($key)?->raw_per_tola ?? 0);
            $was = isset($orig['raw'][$key]) ? round((float) $orig['raw'][$key], 2) : $now;
            if (abs($new - $was) < 0.005) {
                continue;   // this person did not touch it
            }
            if (abs($new - $now) < 0.005) {
                continue;   // someone already saved exactly this
            }
            $label = ($inputs->get($key)?->label ?? RateEngine::GOLD[$key][0] ?? RateEngine::EXTRA[$key][1] ?? 'Silver 999').' raw rate';
            if (RateEngine::sourceAuto()) {
                $errors["raw.$key"] = 'The rates follow the live market right now. Switch the rates source to Manual to type your own rates.';
                continue;
            }
            if (abs($now - $was) >= 0.005) {
                $conflicts["raw.$key"] = $this->conflictMessage('raw_rate', $key, $label);
                continue;
            }
            if ($new <= 0) {
                $errors["raw.$key"] = 'The '.$label.' must be more than zero.';
                continue;
            }
            $move = $now > 0 ? abs($new - $now) / $now * 100 : 0.0;
            if ($now > 0 && $user->isRateStaff() && $move > self::STAFF_RATE_LIMIT_PERCENT) {
                $errors["raw.$key"] = 'That moves the '.$label.' by '.round($move, 1).'%, more than the '.self::STAFF_RATE_LIMIT_PERCENT.'% a staff account may change at once. Check the number, or ask the owner.';
                continue;
            }
            if ($now > 0 && $move > self::CONFIRM_RATE_PERCENT) {
                $big[] = $label.' moves '.round($move, 1).'% (Rs. '.number_format($now).' to Rs. '.number_format($new).')';
            }
            $changes[] = ['raw_rate', $key, $label, $now ?: null, $new];
        }

        foreach (['margin_buy' => ['Buy margin', RateEngine::MARGIN_BUY, RateEngine::marginBuy()], 'margin_sell' => ['Sell margin', RateEngine::MARGIN_SELL, RateEngine::marginSell()]] as $field => [$label, $setting, $now]) {
            if (($data[$field] ?? null) === null || $data[$field] === '') {
                continue;
            }
            $new = round((float) $data[$field], 4);
            $was = isset($orig[$field]) ? round((float) $orig[$field], 4) : $now;
            if (abs($new - $was) < 1e-6 || abs($new - $now) < 1e-6) {
                continue;
            }
            if (abs($now - $was) >= 1e-6) {
                $conflicts[$field] = $this->conflictMessage('margin', $field, $label);
                continue;
            }
            if ($user->isRateStaff() && abs($new - $now) > self::STAFF_MARGIN_LIMIT_POINTS) {
                $errors[$field] = 'That moves the '.strtolower($label).' by more than '.self::STAFF_MARGIN_LIMIT_POINTS.' points, which a staff account may not do at once. Ask the owner.';
                continue;
            }
            if (abs($new - $now) > self::CONFIRM_MARGIN_POINTS) {
                $big[] = $label.' moves from '.$now.'% to '.$new.'%';
            }
            $changes[] = ['margin', $field, $label, $now, $new];
        }

        // The hidden premium (per cent) of each row: 24K, 22K, 21K, 18K, Rawa (gold) and Tezabi (silver).
        foreach (array_keys(RateEngine::GOLD + RateEngine::EXTRA) as $key) {
            $field = $data['row_premium'][$key] ?? null;
            if ($field === null || $field === '' || $key === RateEngine::SILVER_KEY) {
                continue;
            }
            $in = $inputs->get($key);
            if (! $in) {
                continue;
            }
            $new = round((float) $field, 4);
            $now = (float) $in->premium_percent;
            $was = isset($orig['row_premium'][$key]) ? round((float) $orig['row_premium'][$key], 4) : $now;
            if (abs($new - $was) < 1e-6 || abs($new - $now) < 1e-6) {
                continue;
            }
            $label = $in->label.' premium';
            if (abs($now - $was) >= 1e-6) {
                $conflicts["row_premium.$key"] = $this->conflictMessage('row_premium', $key, $label);
                continue;
            }
            if (abs($new - $now) > self::CONFIRM_PREMIUM_POINTS) {
                $big[] = $label.' moves from '.$now.'% to '.$new.'%';
            }
            $changes[] = ['row_premium', $key, $label, $now, $new];
        }
        // Stone / diamond rate rows (only when the person may change rates and actually changed something).
        $stoneRows = $this->stoneRows($data['stone'] ?? null, $errors);
        $norm = fn (array $rows) => array_map(fn ($r) => ['label' => (string) $r['label'], 'low' => (int) $r['low'], 'high' => (int) $r['high'], 'unit' => (string) ($r['unit'] ?? 'carat')], array_values($rows));
        $stoneChanged = $stoneRows !== null && $norm($stoneRows) !== $norm(DiamondRates::stored()['rows']);

        foreach ($changes as [$scope, $subject]) {
            // permissions are checked on the server, whatever the page showed
            $need = match ($scope) {
                'raw_rate' => 'rates',
                'row_premium' => str_starts_with($subject, 'gold') ? 'gold_premiums' : 'silver_premiums',
                default => 'margin',
            };
            abort_unless($user->canRate($need), 403, 'You are not allowed to change this.');
        }
        if ($stoneChanged) {
            abort_unless($user->canRate('rates'), 403, 'You are not allowed to change this.');
        }

        if ($conflicts || $errors) {
            throw ValidationException::withMessages($conflicts + $errors);
        }
        if (! $changes && ! $stoneChanged) {
            return $this->back('rates')->with('success', 'You did not change anything, so nothing was saved.');
        }
        if ($big && ! $request->boolean('confirm')) {
            return $this->back('rates')->withInput()->with('confirm_needed', $big);
        }

        DB::transaction(function () use ($changes, $user, $stoneChanged, $stoneRows, $data) {
            $via = $user->isRateStaff() ? 'staff' : 'admin';
            foreach ($changes as [$scope, $subject, $label, $before, $after]) {
                if ($scope === 'row_premium') {
                    RateInput::where('key', $subject)->update(['premium_percent' => $after, 'updated_by' => $user->id]);
                } elseif ($scope === 'raw_rate') {
                    $meta = RateEngine::GOLD[$subject] ?? [RateEngine::EXTRA[$subject][1] ?? 'Silver 999'];
                    RateInput::updateOrCreate(['key' => $subject], ['metal' => str_starts_with($subject, 'gold') ? 'gold' : 'silver', 'label' => $meta[0], 'raw_per_tola' => $after, 'updated_by' => $user->id]);
                } else {
                    Setting::set($subject === 'margin_buy' ? RateEngine::MARGIN_BUY : RateEngine::MARGIN_SELL, (string) $after);
                }
                RateEngine::audit($user->id, $scope, $subject, $label, $before, $after, $via);
            }
            if ($stoneChanged) {
                DiamondRates::save($stoneRows, $data['stone_note'] ?? DiamondRates::stored()['note'], DiamondRates::stored()['source'], now()->toDateString());
                RateEngine::audit($user->id, 'stone_rate', 'stone', 'Stone / diamond rate', count(DiamondRates::stored()['rows']).' lines', count($stoneRows).' lines', $via);
            }
        });

        return $this->finish('rates', $changes ? count($changes).' '.str('change')->plural(count($changes)).' saved' : 'Stone rate saved');
    }

    /** @return array<int, array{label: string, low: int, high: int, unit: string}>|null  null when the form carries no stone rows */
    protected function stoneRows(?array $rows, array &$errors): ?array
    {
        if ($rows === null) {
            return null;
        }
        $out = [];
        foreach ($rows as $i => $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '' && ($row['low'] ?? '') === '' && ($row['high'] ?? '') === '') {
                continue;
            }
            if ($label === '' || ($row['low'] ?? '') === '' || ($row['high'] ?? '') === '') {
                $errors["stone.$i"] = 'Stone line '.($i + 1).': give the stone, the lowest price and the highest price (or clear the whole line).';

                continue;
            }
            if ((float) $row['high'] < (float) $row['low']) {
                $errors["stone.$i"] = 'Stone line '.($i + 1).': the highest price cannot be lower than the lowest price.';

                continue;
            }
            $out[] = ['label' => $label, 'low' => (int) round((float) $row['low']), 'high' => (int) round((float) $row['high']), 'unit' => $row['unit'] ?? 'carat'];
        }

        return $out;
    }

    // ------------------------------------------------------------------ the rates source (auto / manual)

    public function source(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canRate('margin'), 403, 'You are not allowed to change the rates source.');
        $data = $request->validate([
            'source' => ['required', 'in:auto,manual'],
            'adjust_gold' => ['nullable', 'numeric', 'between:-50,100'],
            'adjust_silver' => ['nullable', 'numeric', 'between:-50,100'],
        ]);
        try {
            $r = CentralRates::switchSource($data['source'], isset($data['adjust_gold']) ? (float) $data['adjust_gold'] : null, isset($data['adjust_silver']) ? (float) $data['adjust_silver'] : null, $request->user()->id);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['source' => $e->getMessage()]);
        }
        $what = $r['to'] === 'auto' ? 'Rates now follow the live market' : 'Rates are now manual and stay as typed';

        return $this->finish('rates', $what);
    }
    // ------------------------------------------------------------------ saving bar premiums

    public function savePremiums(Request $request, string $metal): RedirectResponse
    {
        abort_unless(in_array($metal, ['gold', 'silver'], true), 404);
        $user = $request->user();
        abort_unless($user->canRate($metal.'_premiums'), 403, 'You are not allowed to change '.$metal.' bar premiums.');

        $data = $request->validate([
            'premium' => ['array'],
            'premium.*.type' => ['required', 'in:'.implode(',', array_keys(BarPremium::TYPES))],
            'premium.*.value' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'orig' => ['array'],
            'confirm' => ['nullable', 'boolean'],
        ]);
        BarPricing::sync();
        $rows = BarPremium::where('metal', $metal)->get()->keyBy('weight_key');
        $orig = $data['orig']['premium'] ?? [];
        $baseGram = app(RateEngine::class)->base($metal)['buy_gram_exact'] ?? null;

        $same = fn ($t1, $v1, $t2, $v2) => (string) $t1 === (string) $t2 && abs((float) $v1 - (float) $v2) < 1e-9;
        $changes = [];
        $conflicts = [];
        $errors = [];
        $big = [];

        foreach ($data['premium'] ?? [] as $key => $p) {
            $row = $rows->get((string) $key);
            if (! $row) {
                continue;
            }
            $type = $p['type'];
            $value = $type === 'none' ? 0.0 : (float) ($p['value'] ?? 0);
            $was = $orig[$key] ?? ['type' => $row->type, 'value' => $row->value];
            if ($same($type, $value, $was['type'] ?? null, $was['value'] ?? 0) || $same($type, $value, $row->type, $row->value)) {
                continue;
            }
            $label = str_starts_with((string) $key, 'rate:') ? ucfirst($metal).' board '.$row->label.' premium' : ucfirst($metal).' bar '.$row->label.' premium';
            if (! $same($row->type, $row->value, $was['type'] ?? null, $was['value'] ?? 0)) {
                $conflicts["premium.$key.value"] = $this->conflictMessage('bar_premium', $metal.':'.$key, $label);
                continue;
            }
            if ($type === 'percent' && $value > 100) {
                $errors["premium.$key.value"] = 'A percentage premium cannot be more than 100%.';
                continue;
            }
            $jump = $type === $row->type
                ? abs($value - $row->value)
                : ($type === 'percent' ? $value : ($baseGram ? $value / max(1.0, $baseGram * (float) $row->grams) * 100 : 0));
            if (($type === 'percent' && $jump > self::CONFIRM_PREMIUM_POINTS) || ($type === 'fixed' && ($row->type === 'fixed' ? abs($value - $row->value) : $value) > self::CONFIRM_PREMIUM_RUPEES)) {
                $big[] = $label.' changes from '.$row->describe().' to '.(new BarPremium(['type' => $type, 'value' => $value]))->describe();
            }
            $changes[] = [$row, $type, $value, $label];
        }

        if ($conflicts || $errors) {
            throw ValidationException::withMessages($conflicts + $errors);
        }
        if (! $changes) {
            return $this->back($metal)->with('success', 'You did not change anything, so nothing was saved.');
        }
        if ($big && ! $request->boolean('confirm')) {
            return $this->back($metal)->withInput()->with('confirm_needed', $big);
        }

        DB::transaction(function () use ($changes, $user) {
            foreach ($changes as [$row, $type, $value, $label]) {
                $before = $row->describe();
                $row->forceFill(['type' => $type, 'value' => $value, 'updated_by' => $user->id])->save();
                RateEngine::audit($user->id, 'bar_premium', $row->metal.':'.$row->weight_key, $label, $before, $row->describe(), $user->isRateStaff() ? 'staff' : 'admin');
            }
        });

        return $this->finish($metal, count($changes).' '.str('premium')->plural(count($changes)).' saved');
    }

    // ------------------------------------------------------------------ helpers

    protected function conflictMessage(string $scope, string $subject, string $label): string
    {
        $last = RateAudit::with('user')->where('scope', $scope)->where('subject', $subject)->latest('id')->first();
        $who = $last ? ($last->user?->name ?? 'Someone').' at '.$last->created_at->timezone('Asia/Karachi')->format('g:i A') : 'Someone else';

        return $label.' was already changed by '.$who.'. Nothing was saved. Reload the page to see the new rates, then make your change again.';
    }

    protected function back(string $tab): RedirectResponse
    {
        return redirect()->route('admin.rate-center', ['tab' => $tab]);
    }

    /** Clears the caches, re-prices every live-rate product from the one calculation, and says what happened. */
    protected function finish(string $tab, string $what): RedirectResponse
    {
        RateEngine::forget();
        BarPricing::forget();
        $products = app(ProductPricing::class)->repriceAll();

        return $this->back($tab)->with('success', $what.'. The Live Rates page and '.($products ? $products.' '.str('product price')->plural($products) : 'every product price').' now follow it.');
    }
}