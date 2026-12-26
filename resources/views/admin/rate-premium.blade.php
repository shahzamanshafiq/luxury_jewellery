@extends('layouts.admin')

@section('title', 'Rate premium')

@php
    $money = fn ($n) => 'Rs '.number_format($n);
    $rawa = \App\Models\MetalRate::RAWA_KEY;
@endphp

@section('content')
<div class="adm-toolbar">
    <span style="color:var(--moss);font-size:13.5px;line-height:1.6">
        This is the <b>only place premium is added</b>. Each line shows the live rate exactly as the Live Rates board has it. Add a premium to it (a percentage or a fixed amount, plus or minus)
        and the <b>final rate</b> is what the Live Rates page, the gold and silver rate pages and every product use.
    </span>
    <span style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="{{ route('rates.index') }}" target="_blank" class="btn-sm ghost">View rates page &#8599;</a>
        <a href="{{ route('admin.rates.index') }}" class="btn-sm ghost">Live rates board</a>
        <a href="{{ route('admin.quick-rates') }}" class="btn-sm ghost">Phone page</a>
        <a href="{{ route('admin.rate-premium.history') }}" class="btn-sm ghost">Change history</a>
        <a href="{{ route('admin.rate-staff.index') }}" class="btn-sm ghost">Rate staff</a>
    </span>
</div>

@if (! $on)
    <div class="reject-note" style="margin-bottom:16px">Rate premium is not switched on yet. The website still uses the older premiums in Metal pricing. Saving this page switches it on.</div>
@endif

@if ($errors->any())
    <div class="reject-note" style="margin-bottom:16px">@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</div>
@endif

<form class="adm-form" method="POST" action="{{ route('admin.rate-premium.update') }}" id="premiumForm" style="max-width:none">
    @csrf

    @foreach ($groups as $metal => $title)
        @continue(! isset($rows[$metal]) || $rows[$metal]->isEmpty())
        <div class="adm-panel" style="max-width:none">
            <h2>{{ $title }}</h2>
            <div class="adm-table-wrap" style="border:none;overflow-x:auto">
                <table class="adm-table" style="min-width:1020px;white-space:nowrap">
                    <thead>
                        <tr>
                            <th rowspan="2">Size</th>
                            <th colspan="3" style="text-align:center;border-bottom:1px solid var(--line,#e5d9c2)">BUY (the price customers pay)</th>
                            <th colspan="3" style="text-align:center;border-bottom:1px solid var(--line,#e5d9c2)">SELL (the price we pay)</th>
                        </tr>
                        <tr><th class="num">Live rate</th><th>Premium</th><th class="num">Final rate</th><th class="num">Live rate</th><th>Premium</th><th class="num">Final rate</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($rows[$metal] as $r)
                            @php $m = $stored[$r['key']] ?? null; @endphp
                            @continue(! $m)
                            @php
                                $trim = fn ($v) => rtrim(rtrim(number_format((float) $v, 6, '.', ''), '0'), '.') ?: '0';
                                $type = old("premium.{$m->id}.type", $m->premium_type ?: 'percent');
                                $value = old("premium.{$m->id}.value", $trim($m->premium_value));
                                $stype = old("sell_premium.{$m->id}.type", $m->sell_premium_type ?: 'percent');
                                $svalue = old("sell_premium.{$m->id}.value", $trim($m->sell_premium_value));
                            @endphp
                            <tr data-row data-live="{{ $r['_live_buy'] }}" data-live-sell="{{ $r['_live_sell'] }}">
                                <th scope="row" style="font-weight:500">{{ $r['size'] }}@if ($r['note'])<div class="muted" style="font-size:12px;font-weight:400">{{ $r['note'] }}</div>@endif</th>
                                <td class="num">{{ $money($r['_live_buy']) }}</td>
                                <td>
                                    <span style="display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap">
                                        <select name="premium[{{ $m->id }}][type]" aria-label="Buy premium type for {{ $r['size'] }}" data-type style="width:auto">
                                            @foreach (\App\Services\RatePremium::TYPES as $k => $label)
                                                <option value="{{ $k }}" @selected($type === $k)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <input type="number" step="any" name="premium[{{ $m->id }}][value]" value="{{ $value }}" aria-label="Buy premium for {{ $r['size'] }}" data-value style="width:96px" required>
                                    </span>
                                    @error("premium.{$m->id}.value")<span class="field-error">{{ $message }}</span>@enderror
                                </td>
                                <td class="num" data-final><b style="font-weight:500">{{ $on ? $money($r['buy']) : $money($r['_live_buy']) }}</b></td>
                                <td class="num">{{ $money($r['_live_sell']) }}</td>
                                <td>
                                    <span style="display:inline-flex;gap:8px;align-items:center;flex-wrap:wrap">
                                        <select name="sell_premium[{{ $m->id }}][type]" aria-label="Sell premium type for {{ $r['size'] }}" data-stype style="width:auto">
                                            @foreach (\App\Services\RatePremium::TYPES as $k => $label)
                                                <option value="{{ $k }}" @selected($stype === $k)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <input type="number" step="any" name="sell_premium[{{ $m->id }}][value]" value="{{ $svalue }}" aria-label="Sell premium for {{ $r['size'] }}" data-svalue style="width:96px" required>
                                    </span>
                                    @error("sell_premium.{$m->id}.value")<span class="field-error">{{ $message }}</span>@enderror
                                </td>
                                <td class="num" data-sfinal><b style="font-weight:500">{{ $on ? $money($r['sell']) : $money($r['_live_sell']) }}</b></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach

    <p class="muted" style="font-size:12.5px;line-height:1.7;margin:4px 0 16px">
        A percentage is added to that size's live rate. A fixed amount is added to the rate of that size (Rs 500 on the 1 tola line makes 1 tola Rs 500 dearer). Use a minus sign to lower a rate.
        Each line has two premiums. The <b>buy premium</b> changes the price customers pay and prices the products. The <b>sell premium</b> changes the price we pay, and a minus sign lowers it. The sell rate can never be higher than the buy rate.
        The preview updates as you type and nothing changes on the website until you save.
        A product takes its price from the line that matches its size (a 1 tola bar from the 1 tola line, a 10 gram bar from the 10 gram line, jewellery by the nearest smaller line).
        The Raw gold (Rawa) line and the Silver price (not bar) line follow their live rate and get their premiums here like the others; they never price products.
    </p>

    <button class="btn-sm" type="submit">Save premiums</button>
</form>

<script>
(function () {
    var fmt = function (n) { return 'Rs ' + Math.round(n).toLocaleString('en-US'); };
    function calcFinal(live, type, val) {
        var v = parseFloat(val.value);
        if (isNaN(v)) { v = 0; }
        return Math.max(0, Math.round(live + (type.value === 'fixed' ? v : live * v / 100)));
    }
    document.querySelectorAll('[data-row]').forEach(function (tr) {
        var liveBuy = parseFloat(tr.dataset.live), liveSell = parseFloat(tr.dataset.liveSell);
        var bt = tr.querySelector('[data-type]'), bv = tr.querySelector('[data-value]'), bf = tr.querySelector('[data-final] b');
        var st = tr.querySelector('[data-stype]'), sv = tr.querySelector('[data-svalue]'), sf = tr.querySelector('[data-sfinal] b');
        function update() {
            var b = calcFinal(liveBuy, bt, bv), s = calcFinal(liveSell, st, sv);
            bf.textContent = fmt(b);
            sf.textContent = fmt(s);
            sf.style.color = s > b ? '#a33' : '';   // the sell rate must not be above the buy rate
        }
        [bt, st].forEach(function (el) { el.addEventListener('change', update); });
        [bv, sv].forEach(function (el) { el.addEventListener('input', update); });
        update();
    });
})();
</script>
@endsection