<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MetalRate;
use App\Models\RatePremiumChange;
use App\Models\Setting;
use App\Models\User;
use App\Services\LiveRates;
use App\Services\ProductPricing;
use App\Services\RatePremium;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin -> Rate premium: the one place premium is added. It lists each size of the Live Rates board with its live rate;
 * beside each you set a premium (a percentage or a fixed amount, plus or minus) and see the rate that goes on the website.
 * Saving changes the Live Rates page and re-prices every live-rate product.
 *
 * The phone page (Quick rates) is the same thing laid out for a small screen, and it is the one rate-updater accounts use.
 * It saves only the lines the person changed, refuses to overwrite a line someone else changed in the meantime, limits how
 * far a rate-updater can move a rate from the live rate, and every change is written to the history (RatePremiumChange).
 */
class RatePremiumController extends Controller
{
    /** The furthest a rate-updater account may move a final rate from the live rate (an owner has no limit). */
    public const STAFF_LIMIT_PERCENT = 10;

    public function index(LiveRates $live): View|RedirectResponse
    {
        if (\App\Services\RateEngine::active()) {
            return redirect()->route('admin.rate-center')->with('success', 'Rates and bar premiums are now set in Live Rates & Bar Pricing.');
        }

        return view('admin.rate-premium', $this->boardData($live));
    }

    /** The phone page: the same premiums as index(), laid out for a small screen with big buttons. */
    public function quick(Request $request, LiveRates $live): View|RedirectResponse
    {
        if (\App\Services\RateEngine::active()) {
            return redirect()->route('admin.rate-center')->with('success', 'Rates and bar premiums are now set in Live Rates & Bar Pricing.');
        }

        return view('admin.quick-rates', $this->boardData($live) + [
            'recent' => RatePremiumChange::with('user')->latest('id')->limit(8)->get(),
            'isStaff' => $request->user()->isRateStaff(),
            'limit' => self::STAFF_LIMIT_PERCENT,
        ]);
    }

    /** Admin only: who changed what, newest first. */
    public function history(): View
    {
        return view('admin.rate-premium-history', [
            'changes' => RatePremiumChange::with('user')->latest('id')->paginate(50),
        ]);
    }

    protected function boardData(LiveRates $live): array
    {
        $board = $live->board();

        return [
            'groups' => ['gold' => 'Gold (24K)', 'silver' => 'Silver'],
            'rows' => $board->groupBy('metal'),
            'stored' => MetalRate::whereIn('key', $board->pluck('key'))->get()->keyBy('key'),
            'on' => RatePremium::active(),
        ];
    }

    protected function rules(): array
    {
        return [
            'premium' => ['array'],
            'premium.*.type' => ['required', Rule::in(array_keys(RatePremium::TYPES))],
            'premium.*.value' => ['required', 'numeric', 'between:-100000000,100000000'],
            // The sell premium is optional per line: a line without one keeps the sell premium it already has.
            'sell_premium' => ['array'],
            'sell_premium.*.type' => ['required', Rule::in(array_keys(RatePremium::TYPES))],
            'sell_premium.*.value' => ['required', 'numeric', 'between:-100000000,100000000'],
            // The phone page also sends what each line looked like when it was opened.
            'orig' => ['array'],
        ];
    }

    protected function messages(): array
    {
        return [
            'premium.*.value.required' => 'Enter a buy premium for every size (0 for none).',
            'premium.*.value.numeric' => 'A premium must be a number.',
            'sell_premium.*.value.required' => 'Enter a sell premium for every size (0 for none).',
            'sell_premium.*.value.numeric' => 'A premium must be a number.',
        ];
    }

    /** The full Rate premium page: every line is saved as sent. */
    public function update(Request $request, LiveRates $live, ProductPricing $pricing): RedirectResponse
    {
        if (\App\Services\RateEngine::active()) {
            return redirect()->route('admin.rate-center')->with('error', 'Premiums are no longer set on this page. Use Live Rates & Bar Pricing: it is the only place rates and bar premiums are changed.');
        }

        $data = $request->validate($this->rules(), $this->messages());

        $plan = $this->plan($data, $live, guardEither: false, cap: false);
        $this->commit($plan, $request->user(), 'admin');
        $changed = $pricing->repriceAll();

        return redirect()->route($request->input('return') === 'quick' ? 'admin.quick-rates' : 'admin.rate-premium.index')
            ->with('success', 'Premiums saved. The Live Rates page and '.($changed ? "$changed ".str('product price')->plural($changed) : 'every product price').' now follow them.');
    }

    /**
     * The phone page save. Only the lines this phone changed are saved; a line that someone else changed since this page was
     * opened is refused (with who and when) so two phones can never overwrite each other.
     */
    public function quickUpdate(Request $request, LiveRates $live, ProductPricing $pricing): RedirectResponse
    {
        if (\App\Services\RateEngine::active()) {
            return redirect()->route('admin.rate-center')->with('error', 'Premiums are no longer set on this page. Use Live Rates & Bar Pricing: it is the only place rates and bar premiums are changed.');
        }

        $data = $request->validate($this->rules(), $this->messages());
        $user = $request->user();
        $orig = $data['orig'] ?? [];
        $rates = MetalRate::whereIn('id', array_unique(array_merge(array_keys($data['premium'] ?? []), array_keys($data['sell_premium'] ?? []))))->get()->keyBy('id');

        $same = fn ($t1, $v1, $t2, $v2) => (string) $t1 === (string) $t2 && abs((float) $v1 - (float) $v2) < 1e-9;
        $send = ['premium' => [], 'sell_premium' => []];
        $conflicts = [];

        foreach (['premium' => ['b', 'premium_type', 'premium_value'], 'sell_premium' => ['s', 'sell_premium_type', 'sell_premium_value']] as $field => [$p, $typeCol, $valueCol]) {
            foreach ($data[$field] ?? [] as $id => $now) {
                $rate = $rates->get($id);
                $was = $orig[$id] ?? null;
                if (! $rate || ! is_array($was)) {
                    continue;
                }
                if ($same($now['type'], $now['value'], $was[$p.'t'] ?? null, $was[$p.'v'] ?? null)) {
                    continue;   // this phone did not touch it
                }
                if (! $same($rate->{$typeCol} ?: 'percent', $rate->{$valueCol}, $was[$p.'t'] ?? null, $was[$p.'v'] ?? null)) {
                    $last = RatePremiumChange::with('user')->where('metal_rate_id', $rate->id)->latest('id')->first();
                    $who = $last ? ($last->user?->name ?? 'Someone').' at '.$last->created_at->timezone('Asia/Karachi')->format('g:i A') : 'Someone else';
                    $conflicts["$field.$id.value"] = ucfirst($rate->metal).' '.$rate->label.($field === 'premium' ? ' buy' : ' sell').' was already changed by '.$who.'. Nothing was saved. Reload the page to see the new rates, then make your change again.';
                    continue;
                }
                $send[$field][$id] = $now;
            }
        }
        if ($conflicts) {
            throw ValidationException::withMessages($conflicts);
        }
        if (! $send['premium'] && ! $send['sell_premium']) {
            return redirect()->route('admin.quick-rates')->with('success', 'You did not change anything, so nothing was saved.');
        }

        $plan = $this->plan($send, $live, guardEither: true, cap: $user->isRateStaff());
        $lines = $this->commit($plan, $user, 'phone');
        $changed = $pricing->repriceAll();

        return redirect()->route('admin.quick-rates')
            ->with('success', "Saved $lines ".str('line')->plural($lines).'. The Live Rates page and '.($changed ? "$changed ".str('product price')->plural($changed) : 'every product price').' now follow them.');
    }

    /**
     * Checks every submitted premium and works out the rates it gives. Throws a ValidationException when anything is refused,
     * so nothing is saved unless every line is fine.
     *
     * @param  array  $data  ['premium' => [id => [type, value]], 'sell_premium' => [id => [type, value]]]
     * @return array<int, array{rate: MetalRate, fill: array, buy: float, sell: float}>
     */
    protected function plan(array $data, LiveRates $live, bool $guardEither, bool $cap): array
    {
        $ids = array_unique(array_merge(array_keys($data['premium'] ?? []), array_keys($data['sell_premium'] ?? [])));
        $rates = MetalRate::whereIn('id', $ids)->get()->keyBy('id');
        $board = $live->board()->keyBy('key');
        $errors = [];
        $plan = [];

        foreach ($ids as $id) {
            $rate = $rates->get($id);
            if (! $rate) {
                continue;
            }
            $baseBuy = (float) ($board[$rate->key]['_live_buy'] ?? $rate->buy);
            $baseSell = (float) ($board[$rate->key]['_live_sell'] ?? $rate->sell);

            $b = $data['premium'][$id] ?? ['type' => $rate->premium_type ?: 'percent', 'value' => $rate->premium_value];
            $s = $data['sell_premium'][$id] ?? ['type' => $rate->sell_premium_type ?: 'percent', 'value' => $rate->sell_premium_value];

            foreach (['premium' => [$b, $baseBuy, 'buy'], 'sell_premium' => [$s, $baseSell, 'sell']] as $field => [$p, $base, $side]) {
                if (! isset($data[$field][$id])) {
                    continue;
                }
                $value = (float) $p['value'];
                if ($p['type'] === 'percent' && ($value <= -100 || $value > 1000)) {
                    $errors["$field.$id.value"] = 'A percentage must be more than -100% and no more than 1000%.';
                } elseif ($p['type'] === 'fixed' && $base + $value <= 0) {
                    $errors["$field.$id.value"] = 'That would make the '.$side.' rate zero or less. Today the live '.$side.' rate for '.$rate->label.' is Rs. '.number_format($base).'.';
                } elseif ($cap && $base > 0 && abs(RatePremium::amount($p['type'], $value, $base)) / $base * 100 > self::STAFF_LIMIT_PERCENT) {
                    $errors["$field.$id.value"] = 'That moves the '.$side.' rate of '.$rate->label.' by more than '.self::STAFF_LIMIT_PERCENT.'% from the live rate. Check the number, or ask the owner to make a bigger change.';
                }
            }

            $finalBuy = RatePremium::apply($baseBuy, $b['type'], (float) $b['value']);
            $finalSell = RatePremium::apply($baseSell, $s['type'], (float) $s['value']);

            // The shop must never pay more than it charges. Checked when the line's sell premium is being changed (or, on the phone
            // page, either premium), so a line already saved with a larger minus on the buy side never stops an unrelated save.
            $sellChanged = isset($data['sell_premium'][$id])
                && ($s['type'] !== ($rate->sell_premium_type ?: 'percent') || abs((float) $s['value'] - (float) $rate->sell_premium_value) > 1e-9);
            if (($guardEither || $sellChanged) && ! isset($errors["premium.$id.value"]) && ! isset($errors["sell_premium.$id.value"]) && $finalSell > $finalBuy) {
                $errors['sell_premium.'.$id.'.value'] = 'The sell rate would be Rs. '.number_format($finalSell).' for '.$rate->label.', above the buy rate of Rs. '.number_format($finalBuy).'. You would pay more than you charge.';
            }

            $fill = [];
            if (isset($data['premium'][$id])) {
                $fill += ['premium_type' => $b['type'], 'premium_value' => (float) $b['value']];
            }
            if (isset($data['sell_premium'][$id])) {
                $fill += ['sell_premium_type' => $s['type'], 'sell_premium_value' => (float) $s['value']];
            }
            $plan[] = ['rate' => $rate, 'fill' => $fill, 'buy' => $finalBuy, 'sell' => $finalSell];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $plan;
    }

    /** Saves a plan and writes the history (only for lines whose premium really changed). Returns how many lines changed. */
    protected function commit(array $plan, User $user, string $via): int
    {
        $lines = 0;
        DB::transaction(function () use ($plan, $user, $via, &$lines) {
            foreach ($plan as ['rate' => $rate, 'fill' => $fill, 'buy' => $buy, 'sell' => $sell]) {
                $before = [
                    'bt' => $rate->premium_type ?: 'percent', 'bv' => (float) $rate->premium_value,
                    'st' => $rate->sell_premium_type ?: 'percent', 'sv' => (float) $rate->sell_premium_value,
                ];
                $rate->forceFill($fill)->save();
                $rate->refresh();

                $after = ['bt' => $rate->premium_type ?: 'percent', 'bv' => (float) $rate->premium_value, 'st' => $rate->sell_premium_type ?: 'percent', 'sv' => (float) $rate->sell_premium_value];
                if ($after === $before || (abs($after['bv'] - $before['bv']) < 1e-9 && abs($after['sv'] - $before['sv']) < 1e-9 && $after['bt'] === $before['bt'] && $after['st'] === $before['st'])) {
                    continue;
                }
                $lines++;
                RatePremiumChange::create([
                    'user_id' => $user->id, 'metal_rate_id' => $rate->id, 'key' => $rate->key, 'metal' => $rate->metal,
                    'label' => $rate->label.($rate->note ? " ({$rate->note})" : ''),
                    'buy_type_before' => $before['bt'], 'buy_value_before' => $before['bv'], 'buy_type' => $after['bt'], 'buy_value' => $after['bv'],
                    'sell_type_before' => $before['st'], 'sell_value_before' => $before['sv'], 'sell_type' => $after['st'], 'sell_value' => $after['sv'],
                    'final_buy' => $buy, 'final_sell' => $sell, 'via' => $via,
                ]);
            }

            // Saving here is what makes it the one place premium is added.
            Setting::set(RatePremium::SETTING, 'rates');
        });
        LiveRates::forget();

        return $lines;
    }
}
