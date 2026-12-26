<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MetalRate;
use App\Models\Setting;
use App\Services\LiveRates;
use App\Services\ProductPricing;
use App\Services\RatePremium;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin -> Rate premium: the one place premium is added. It lists each size of the Live Rates board with its live rate;
 * beside each you set a premium (a percentage or a fixed amount, plus or minus) and see the rate that goes on the website.
 * Saving changes the Live Rates page and re-prices every live-rate product.
 */
class RatePremiumController extends Controller
{
    public function index(LiveRates $live): View
    {
        $rows = $live->board()->groupBy('metal');
        $stored = MetalRate::whereIn('key', $live->board()->pluck('key'))->get()->keyBy('key');

        return view('admin.rate-premium', [
            'groups' => ['gold' => 'Gold (24K)', 'silver' => 'Silver'],
            'rows' => $rows,
            'stored' => $stored,
            'on' => RatePremium::active(),
        ]);
    }

    /** The phone page: the same premiums as index(), laid out for a small screen with big buttons (Admin -> Quick rates). */
    public function quick(LiveRates $live): View
    {
        $rows = $live->board()->groupBy('metal');
        $stored = MetalRate::whereIn('key', $live->board()->pluck('key'))->get()->keyBy('key');

        return view('admin.quick-rates', [
            'groups' => ['gold' => 'Gold (24K)', 'silver' => 'Silver'],
            'rows' => $rows,
            'stored' => $stored,
            'on' => RatePremium::active(),
        ]);
    }

    public function update(Request $request, LiveRates $live, ProductPricing $pricing): RedirectResponse
    {
        $data = $request->validate([
            'premium' => ['array'],
            'premium.*.type' => ['required', Rule::in(array_keys(RatePremium::TYPES))],
            'premium.*.value' => ['required', 'numeric', 'between:-100000000,100000000'],
            // The sell premium is optional per line: a line without one keeps the sell premium it already has.
            'sell_premium' => ['array'],
            'sell_premium.*.type' => ['required', Rule::in(array_keys(RatePremium::TYPES))],
            'sell_premium.*.value' => ['required', 'numeric', 'between:-100000000,100000000'],
        ], [
            'premium.*.value.required' => 'Enter a buy premium for every size (0 for none).',
            'premium.*.value.numeric' => 'A premium must be a number.',
            'sell_premium.*.value.required' => 'Enter a sell premium for every size (0 for none).',
            'sell_premium.*.value.numeric' => 'A premium must be a number.',
        ]);

        $ids = array_unique(array_merge(array_keys($data['premium'] ?? []), array_keys($data['sell_premium'] ?? [])));
        $rates = MetalRate::whereIn('id', $ids)->get()->keyBy('id');
        $board = $live->board()->keyBy('key');
        $errors = [];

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
                }
            }

            // The shop must never pay more than it charges. Checked when the sell premium of a line is being changed, so a line
            // already saved (for example with a larger minus on the buy side) never stops an unrelated save.
            $sellChanged = isset($data['sell_premium'][$id])
                && ($s['type'] !== ($rate->sell_premium_type ?: 'percent') || abs((float) $s['value'] - (float) $rate->sell_premium_value) > 1e-9);
            if ($sellChanged && ! isset($errors["premium.$id.value"]) && ! isset($errors["sell_premium.$id.value"])) {
                $finalBuy = RatePremium::apply($baseBuy, $b['type'], (float) $b['value']);
                $finalSell = RatePremium::apply($baseSell, $s['type'], (float) $s['value']);
                if ($finalSell > $finalBuy) {
                    $errors['sell_premium.'.$id.'.value'] = 'The sell rate would be Rs. '.number_format($finalSell).' for '.$rate->label.', above the buy rate of Rs. '.number_format($finalBuy).'. You would pay more than you charge.';
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        foreach ($ids as $id) {
            $rate = $rates->get($id);
            if (! $rate) {
                continue;
            }
            $fill = [];
            if (isset($data['premium'][$id])) {
                $fill += ['premium_type' => $data['premium'][$id]['type'], 'premium_value' => (float) $data['premium'][$id]['value']];
            }
            if (isset($data['sell_premium'][$id])) {
                $fill += ['sell_premium_type' => $data['sell_premium'][$id]['type'], 'sell_premium_value' => (float) $data['sell_premium'][$id]['value']];
            }
            $rate->forceFill($fill)->save();
        }

        // Saving this page is what makes it the one place premium is added.
        Setting::set(RatePremium::SETTING, 'rates');
        LiveRates::forget();
        $changed = $pricing->repriceAll();

        // The phone page sends return=quick and comes back to itself. (A refused premium returns to the page it was sent from, with the message.)
        return redirect()->route($request->input('return') === 'quick' ? 'admin.quick-rates' : 'admin.rate-premium.index')
            ->with('success', 'Premiums saved. The Live Rates page and '.($changed ? "$changed ".str('product price')->plural($changed) : 'every product price').' now follow them.');
    }
}