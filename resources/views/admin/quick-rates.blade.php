<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Quick rates · {{ setting('store_name', 'Lax Jewellers') }}</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#1E2921">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Quick rates">
    <link rel="manifest" href="{{ asset('quick-rates.webmanifest') }}">
    <link rel="icon" href="{{ asset('favicon.png') }}" type="image/png">
    <link rel="apple-touch-icon" href="{{ asset('media/quick-rates/icon-192.png') }}">
    <link href="https://fonts.googleapis.com/css2?family=Marcellus&family=Jost:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root{--forest:#1E2921;--cream:#F3EFE7;--card:#FBF8F1;--gold:#C3A572;--gold-d:#9A7A3E;--ink:#1d2a22;--muted:#6b7a70;--line:#e4dccb;--bad:#a33;--ok:#2e7d4f}
        *{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
        html,body{margin:0;background:var(--cream);color:var(--ink);font-family:'Jost',system-ui,sans-serif;font-size:16px}
        body{padding-bottom:calc(92px + env(safe-area-inset-bottom))}
        header{background:var(--forest);color:var(--cream);padding:calc(14px + env(safe-area-inset-top)) 16px 12px;position:sticky;top:0;z-index:5}
        header .row{display:flex;justify-content:space-between;align-items:center;gap:10px}
        header h1{font-family:'Marcellus',serif;font-weight:400;font-size:22px;margin:0;letter-spacing:.04em}
        header small{color:var(--gold);letter-spacing:.16em;text-transform:uppercase;font-size:11px}
        header a{color:var(--gold);font-size:13px;text-decoration:none;border:1px solid rgba(195,165,114,.6);border-radius:99px;padding:7px 12px;white-space:nowrap}
        .chips{display:flex;gap:8px;margin-top:10px}
        .chips a{flex:1;text-align:center;border:1px solid rgba(195,165,114,.5);border-radius:99px;padding:8px 0;color:var(--cream);font-size:14px}
        main{padding:14px 12px;max-width:640px;margin:0 auto}
        .note{background:#fff7e6;border:1px solid #ecd9a8;border-radius:12px;padding:11px 13px;font-size:13.5px;line-height:1.55;margin-bottom:12px}
        .ok{background:#e9f5ec;border-color:#b9dcc4;color:#1f5a38}
        .err{background:#fdeaea;border-color:#e6b4b4;color:#7a2020}
        section{margin-bottom:22px}
        h2{font-family:'Marcellus',serif;font-weight:400;font-size:24px;margin:6px 4px 10px}
        .bulk{background:var(--card);border:1px dashed var(--gold);border-radius:14px;padding:12px;margin-bottom:12px}
        .bulk b{font-weight:500;font-size:14px}
        .bulk .g{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:8px}
        .bulk label{font-size:12px;color:var(--muted);display:block;margin-bottom:4px;letter-spacing:.06em;text-transform:uppercase}
        .bulk .f{display:flex;gap:6px}
        .bulk input{width:100%;min-width:0}
        .card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:12px 12px 14px;margin-bottom:12px}
        .card.changed{border-color:var(--gold-d);box-shadow:0 0 0 2px rgba(195,165,114,.35)}
        .card h3{margin:0 0 2px;font-family:'Marcellus',serif;font-weight:400;font-size:20px}
        .card h3 small{display:block;font-family:'Jost',sans-serif;font-size:12px;color:var(--muted);letter-spacing:.04em;margin-top:2px}
        .sides{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px}
        .side{background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px}
        .side .t{font-size:11px;letter-spacing:.14em;text-transform:uppercase;color:var(--gold-d)}
        .side .live{font-size:12.5px;color:var(--muted);margin-top:3px}
        .side .fin{font-family:'Marcellus',serif;font-size:21px;margin:2px 0 8px}
        .side .fin.bad{color:var(--bad)}
        .ctl{display:grid;grid-template-columns:44px 1fr 44px;gap:6px;margin-top:6px}
        select,input[type=number]{font:inherit;font-size:16px;border:1px solid #cdbf9f;border-radius:10px;background:#fff;color:var(--ink);padding:9px 8px;width:100%}
        input[type=number]{text-align:center}
        select{margin-top:2px}
        .btn{font:inherit;border:1px solid #cdbf9f;background:#fff;border-radius:10px;font-size:22px;line-height:1;color:var(--forest);cursor:pointer;padding:0}
        .btn:active{background:var(--cream)}
        .apply{background:var(--forest);color:var(--cream);border:0;border-radius:10px;padding:0 12px;font:inherit;font-size:13px;white-space:nowrap}
        .bar{position:fixed;left:0;right:0;bottom:0;background:var(--forest);padding:12px 14px calc(12px + env(safe-area-inset-bottom));display:flex;align-items:center;gap:12px;z-index:6}
        .bar .st{color:var(--cream);font-size:13px;flex:1;line-height:1.35}
        .bar button{font:inherit;font-weight:500;background:var(--gold);color:#241a0a;border:0;border-radius:12px;padding:13px 22px;font-size:16px;letter-spacing:.04em}
        .bar button:disabled{opacity:.6}
        .fe{color:var(--bad);font-size:13px;margin-top:6px;display:block;line-height:1.4}
    </style>
</head>
<body>
@php
    $money = fn ($n) => 'Rs '.number_format($n);
    $trim = fn ($v) => rtrim(rtrim(number_format((float) $v, 6, '.', ''), '0'), '.') ?: '0';
@endphp
<header>
    <div class="row">
        <div><small>{{ auth()->user()->name }}</small><h1>Quick rates</h1></div>
        <div style="display:flex;gap:8px;align-items:center">
            @unless ($isStaff)<a href="{{ route('admin.rate-premium.index') }}">Full page</a>@endunless
            <form method="POST" action="{{ route('logout') }}" style="margin:0">@csrf<a href="#" onclick="this.closest('form').submit();return false" title="Signed in as {{ auth()->user()->name }}">Sign out</a></form>
        </div>
    </div>
    <div class="chips">
        @foreach ($groups as $metal => $title)
            @continue(! isset($rows[$metal]) || $rows[$metal]->isEmpty())
            <a href="#{{ $metal }}">{{ $title }}</a>
        @endforeach
    </div>
</header>

<main>
    @if (session('success'))<div class="note ok">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="note err">@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</div>@endif
    @if ($isStaff)<div class="note">You can move a rate up to {{ $limit }}% away from the live rate. Everything you change is recorded under your name.</div>@endif
    @if (! $on)<div class="note">Rate premium is not switched on yet. Saving here switches it on.</div>@endif

    <form method="POST" action="{{ route('admin.quick-rates.update') }}" id="qf">
        @csrf

        @foreach ($groups as $metal => $title)
            @continue(! isset($rows[$metal]) || $rows[$metal]->isEmpty())
            <section id="{{ $metal }}" data-metal="{{ $metal }}">
                <h2>{{ $title }}</h2>
                <div class="bulk">
                    <b>Set the same % on every {{ $metal }} line</b>
                    <div class="g">
                        <div><label>Buy %</label><div class="f"><input type="number" step="any" inputmode="decimal" placeholder="e.g. 0.5" data-bulk="buy"><button class="apply" type="button" data-apply="buy">Set</button></div></div>
                        <div><label>Sell %</label><div class="f"><input type="number" step="any" inputmode="decimal" placeholder="e.g. -1" data-bulk="sell"><button class="apply" type="button" data-apply="sell">Set</button></div></div>
                    </div>
                    <div style="font-size:12px;color:var(--muted);margin-top:8px">Skips the Rawa and Silver price lines. Nothing is saved until you press Save.</div>
                </div>

                @foreach ($rows[$metal] as $r)
                    @php $m = $stored[$r['key']] ?? null; @endphp
                    @continue(! $m)
                    @php
                        $type = old("premium.{$m->id}.type", $m->premium_type ?: 'percent');
                        $value = old("premium.{$m->id}.value", $trim($m->premium_value));
                        $stype = old("sell_premium.{$m->id}.type", $m->sell_premium_type ?: 'percent');
                        $svalue = old("sell_premium.{$m->id}.value", $trim($m->sell_premium_value));
                    @endphp
                    <div class="card" data-row data-raw="{{ $r['raw'] ? 1 : 0 }}" data-live-buy="{{ $r['_live_buy'] }}" data-live-sell="{{ $r['_live_sell'] }}">
                        {{-- What this line looked like when the page was opened: the server only saves lines that differ from it, and refuses a line someone else changed since. --}}
                        <input type="hidden" name="orig[{{ $m->id }}][bt]" value="{{ old("orig.{$m->id}.bt", $m->premium_type ?: 'percent') }}">
                        <input type="hidden" name="orig[{{ $m->id }}][bv]" value="{{ old("orig.{$m->id}.bv", $trim($m->premium_value)) }}">
                        <input type="hidden" name="orig[{{ $m->id }}][st]" value="{{ old("orig.{$m->id}.st", $m->sell_premium_type ?: 'percent') }}">
                        <input type="hidden" name="orig[{{ $m->id }}][sv]" value="{{ old("orig.{$m->id}.sv", $trim($m->sell_premium_value)) }}">
                        <h3>{{ $r['size'] }}@if ($r['note'])<small>{{ $r['note'] }}</small>@endif</h3>
                        <div class="sides">
                            @foreach ([['buy', 'Buy', 'premium', $type, $value, $r['_live_buy'], $r['buy']], ['sell', 'Sell', 'sell_premium', $stype, $svalue, $r['_live_sell'], $r['sell']]] as [$side, $name, $field, $t, $v, $live, $final])
                                <div class="side" data-side="{{ $side }}">
                                    <div class="t">{{ $name }}</div>
                                    <div class="live">Live {{ $money($live) }}</div>
                                    <div class="fin" data-final>{{ $money($on ? $final : $live) }}</div>
                                    <select name="{{ $field }}[{{ $m->id }}][type]" data-type aria-label="{{ $name }} premium type for {{ $r['size'] }}">
                                        @foreach (\App\Services\RatePremium::TYPES as $k => $label)
                                            <option value="{{ $k }}" @selected($t === $k)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <div class="ctl">
                                        <button class="btn" type="button" data-step="-1" aria-label="Lower">&minus;</button>
                                        <input type="number" step="any" inputmode="decimal" name="{{ $field }}[{{ $m->id }}][value]" value="{{ $v }}" data-value data-orig="{{ $v }}" data-orig-type="{{ $t }}" aria-label="{{ $name }} premium for {{ $r['size'] }}" required>
                                        <button class="btn" type="button" data-step="1" aria-label="Raise">+</button>
                                    </div>
                                    @error("{$field}.{$m->id}.value")<span class="fe">{{ $message }}</span>@enderror
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </section>
        @endforeach

        <section>
            <h2>Recent changes</h2>
            @forelse ($recent as $c)
                <div class="card" style="padding:10px 12px;font-size:14px;line-height:1.5">
                    <b style="font-weight:500">{{ $c->lineName() }}</b>
                    <div style="color:var(--muted);font-size:12.5px">{{ $c->created_at->timezone('Asia/Karachi')->format('j M, g:i A') }} · {{ $c->user?->name ?? 'Removed account' }}</div>
                    @if ($c->buyChanged())<div>Buy {{ $c->describe('buy', true) }} &rarr; <b style="font-weight:500">{{ $c->describe('buy') }}</b> <span style="color:var(--muted)">(Rs {{ number_format($c->final_buy) }})</span></div>@endif
                    @if ($c->sellChanged())<div>Sell {{ $c->describe('sell', true) }} &rarr; <b style="font-weight:500">{{ $c->describe('sell') }}</b> <span style="color:var(--muted)">(Rs {{ number_format($c->final_sell) }})</span></div>@endif
                </div>
            @empty
                <div class="note">No changes recorded yet.</div>
            @endforelse
        </section>

        <div class="bar">
            <div class="st" id="st">No changes yet</div>
            <button type="submit" id="save">Save</button>
        </div>
    </form>
</main>

<script>
(function () {
    var fmt = function (n) { return 'Rs ' + Math.round(n).toLocaleString('en-US'); };
    var num = function (el) { var v = parseFloat(el.value); return isNaN(v) ? 0 : v; };
    var clean = function (n) { return String(parseFloat(n.toFixed(6))); };
    function finalRate(live, type, val) {
        var v = num(val);
        return Math.max(0, Math.round(live + (type.value === 'fixed' ? v : live * v / 100)));
    }
    var cards = document.querySelectorAll('[data-row]');
    function refresh() {
        var changed = 0;
        cards.forEach(function (card) {
            var sides = {}, dirty = false;
            card.querySelectorAll('[data-side]').forEach(function (s) {
                var live = parseFloat(card.dataset[s.dataset.side === 'buy' ? 'liveBuy' : 'liveSell']);
                var type = s.querySelector('[data-type]'), val = s.querySelector('[data-value]');
                var f = finalRate(live, type, val);
                s.querySelector('[data-final]').textContent = fmt(f);
                sides[s.dataset.side] = f;
                if (type.value !== val.dataset.origType || Math.abs(num(val) - parseFloat(val.dataset.orig)) > 1e-9) { dirty = true; }
            });
            card.querySelector('[data-side=sell] [data-final]').classList.toggle('bad', sides.sell > sides.buy);
            card.classList.toggle('changed', dirty);
            if (dirty) { changed++; }
        });
        document.getElementById('st').textContent = changed ? changed + (changed === 1 ? ' line changed' : ' lines changed') + ' · not saved yet' : 'No changes yet';
    }
    document.addEventListener('input', refresh);
    document.addEventListener('change', refresh);
    document.addEventListener('click', function (e) {
        var step = e.target.closest('[data-step]');
        if (step) {
            var side = step.closest('[data-side]'), val = side.querySelector('[data-value]'), type = side.querySelector('[data-type]');
            var inc = type.value === 'fixed' ? 100 : 0.1;
            val.value = clean(num(val) + parseInt(step.dataset.step, 10) * inc);
            refresh();
            return;
        }
        var ap = e.target.closest('[data-apply]');
        if (ap) {
            var box = ap.closest('[data-metal]'), which = ap.dataset.apply, src = box.querySelector('[data-bulk=' + which + ']');
            if (src.value === '' || isNaN(parseFloat(src.value))) { src.focus(); return; }
            box.querySelectorAll('[data-row]').forEach(function (card) {
                if (card.dataset.raw === '1') { return; }
                var s = card.querySelector('[data-side=' + which + ']');
                s.querySelector('[data-type]').value = 'percent';
                s.querySelector('[data-value]').value = clean(parseFloat(src.value));
            });
            refresh();
        }
    });
    document.getElementById('qf').addEventListener('submit', function (e) {
        // A big move is usually a typo (50 instead of 0.5): ask before saving anything more than 3% away from the live rate.
        var big = [];
        cards.forEach(function (card) {
            if (!card.classList.contains('changed')) { return; }
            card.querySelectorAll('[data-side]').forEach(function (s) {
                var live = parseFloat(card.dataset[s.dataset.side === 'buy' ? 'liveBuy' : 'liveSell']);
                var f = finalRate(live, s.querySelector('[data-type]'), s.querySelector('[data-value]'));
                if (live > 0 && Math.abs(f - live) / live > 0.03) { big.push(card.querySelector('h3').firstChild.textContent.trim() + ' ' + s.dataset.side + ': ' + fmt(f) + ' (live ' + fmt(live) + ')'); }
            });
        });
        if (big.length && !window.confirm('These are more than 3% away from the live rate:\n\n' + big.join('\n') + '\n\nSave anyway?')) { e.preventDefault(); return; }
        var b = document.getElementById('save'); b.disabled = true; b.textContent = 'Saving…';
    });
    refresh();
})();
</script>
</body>
</html>
