<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Live Rates &amp; Bar Pricing · {{ setting('store_name', 'Lax Jewellers') }}</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#1E2921">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Rates">
    <link rel="manifest" href="{{ asset('quick-rates.webmanifest') }}">
    <link rel="icon" href="{{ asset('favicon.png') }}" type="image/png">
    <link rel="apple-touch-icon" href="{{ asset('media/quick-rates/icon-192.png') }}">
    <link href="https://fonts.googleapis.com/css2?family=Marcellus&family=Jost:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root{--forest:#1E2921;--cream:#F3EFE7;--card:#FBF8F1;--gold:#C3A572;--gold-d:#9A7A3E;--ink:#1d2a22;--muted:#6b7a70;--line:#e4dccb;--bad:#a33;--ok:#2e7d4f}
        *{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
        html,body{margin:0;background:var(--cream);color:var(--ink);font-family:'Jost',system-ui,sans-serif;font-size:16px}
        body{padding-bottom:calc(40px + env(safe-area-inset-bottom))}
        header{background:var(--forest);color:var(--cream);padding:calc(14px + env(safe-area-inset-top)) 16px 0;position:sticky;top:0;z-index:5}
        header .row{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
        header h1{font-family:'Marcellus',serif;font-weight:400;font-size:22px;margin:0;letter-spacing:.04em}
        header small{color:var(--gold);letter-spacing:.16em;text-transform:uppercase;font-size:11px}
        header .links{display:flex;gap:8px;flex-wrap:wrap}
        header .links a,header .links button{color:var(--gold);font:inherit;font-size:13px;text-decoration:none;border:1px solid rgba(195,165,114,.6);border-radius:99px;padding:7px 12px;white-space:nowrap;background:none;cursor:pointer}
        .tabs{display:flex;gap:6px;margin-top:12px;overflow-x:auto}
        .tabs button{flex:1;min-width:max-content;background:none;border:0;border-bottom:3px solid transparent;color:#cfd6cf;font:inherit;font-size:15px;padding:10px 14px;cursor:pointer}
        .tabs button[aria-selected=true]{color:#fff;border-bottom-color:var(--gold)}
        main{padding:14px 12px;max-width:1040px;margin:0 auto}
        .note{background:#fff7e6;border:1px solid #ecd9a8;border-radius:12px;padding:11px 13px;font-size:14px;line-height:1.55;margin-bottom:12px}
        .ok{background:#e9f5ec;border-color:#b9dcc4;color:#1f5a38}
        .err{background:#fdeaea;border-color:#e6b4b4;color:#7a2020}
        .warn{background:#fff1d6;border-color:#e3b85c}
        section.tab{display:none}section.tab.on{display:block}
        h2{font-family:'Marcellus',serif;font-weight:400;font-size:22px;margin:6px 2px 10px}
        .card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:14px;margin-bottom:14px}
        .scroll{overflow-x:auto}
        table{border-collapse:collapse;width:100%;min-width:560px}table.bars{min-width:760px}
        th,td{padding:9px 8px;text-align:left;border-bottom:1px solid var(--line);font-size:14.5px;vertical-align:middle}
        th{font-weight:500;color:var(--muted);font-size:12px;letter-spacing:.06em;text-transform:uppercase}
        td.n,th.n{text-align:right;font-variant-numeric:tabular-nums}
        input,select{font:inherit;font-size:16px;padding:9px 10px;border:1px solid #cdbf9f;border-radius:10px;background:#fff;color:var(--ink);width:100%;min-width:0}
        input:disabled,select:disabled{background:#efe9db;color:#7d8a80}
        input.num{text-align:right;max-width:170px}
        .g2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
        label.f{display:block;font-size:12px;color:var(--muted);letter-spacing:.06em;text-transform:uppercase}
        label.f input{display:block;margin-top:5px;text-transform:none;letter-spacing:0;color:var(--ink)}
        .btn{display:inline-block;background:var(--forest);color:var(--gold);border:0;border-radius:99px;font:inherit;font-weight:500;padding:13px 26px;cursor:pointer;font-size:16px}
        .btn[disabled]{opacity:.5}
        .muted{color:var(--muted);font-size:13px;line-height:1.55}
        .sum{background:#f3ecd9;border-radius:12px;padding:10px 12px;font-size:14px;margin-bottom:10px;line-height:1.6}
        .tag{display:inline-block;border:1px solid var(--line);border-radius:99px;padding:2px 9px;font-size:12px;color:var(--muted)}
        .confirm{display:flex;gap:10px;align-items:flex-start;margin:10px 0;font-size:14px}.confirm input{width:auto;margin-top:3px}
        .right{display:flex;justify-content:flex-end;margin-top:12px;gap:10px;align-items:center;flex-wrap:wrap}
        @media (max-width:640px){.g2{grid-template-columns:1fr}
            table.stack,table.stack.bars{min-width:0}table.stack thead{display:none}table.stack,table.stack tbody,table.stack tr,table.stack td,table.stack th{display:block;width:100%}
            table.stack tr{border:1px solid var(--line);border-radius:12px;padding:8px 10px;margin-bottom:10px;background:#fff}table.stack th,table.stack td{border:0;padding:5px 0;text-align:left!important}
            table.stack td[data-label]{display:flex;justify-content:space-between;align-items:center;gap:10px}table.stack td[data-label]::before{content:attr(data-label);color:var(--muted);font-size:12px;letter-spacing:.05em;text-transform:uppercase}
            table.stack td input,table.stack td select{max-width:180px}}
    </style>
</head>
<body>
@php
    $tz = 'Asia/Karachi';
    $rs = fn ($n, $d = 0) => 'Rs. '.number_format((float) $n, $d);
    $can = fn ($p) => isset($perm[$p]);
    $when = fn ($t) => $t ? $t->timezone($tz)->format('j M, g:i A') : '—';
    $dot = fn ($n) => rtrim(rtrim(number_format((float) $n, 6, '.', ''), '0'), '.');
@endphp
<header>
    <div class="row">
        <div><small>{{ setting('store_name', 'Lax Jewellers') }}</small><h1>Live Rates &amp; Bar Pricing</h1></div>
        <div class="links">
            @if ($user->isAdmin())<a href="{{ route('admin.dashboard') }}">Admin</a><a href="{{ route('admin.rate-staff.index') }}">Staff &amp; permissions</a>@endif
            <a href="{{ route('rates.index') }}" target="_blank" rel="noopener">View rates page</a>
            <form method="POST" action="{{ route('logout') }}" style="margin:0">@csrf<button type="submit">Sign out</button></form>
        </div>
    </div>
    <nav class="tabs" role="tablist" aria-label="Sections">
        <button type="button" role="tab" data-tab="rates" aria-selected="{{ $tab === 'rates' ? 'true' : 'false' }}">Live rates</button>
        <button type="button" role="tab" data-tab="gold" aria-selected="{{ $tab === 'gold' ? 'true' : 'false' }}">Gold bar premiums</button>
        <button type="button" role="tab" data-tab="silver" aria-selected="{{ $tab === 'silver' ? 'true' : 'false' }}">Silver bar premiums</button>
        @if ($can('history'))<button type="button" role="tab" data-tab="history" aria-selected="{{ $tab === 'history' ? 'true' : 'false' }}">History</button>@endif
    </nav>
</header>

<main>
    @if (! $central)
        <div class="note warn"><b>Not switched on yet.</b> The website is still using the older rates board. Nothing you save here changes a price until the owner switches the new system on (<code>php artisan rates:adopt-central</code>).</div>
    @endif
    @if (session('success'))<div class="note ok" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="note err" role="alert">@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</div>@endif
    @if ($confirmNeeded)
        <div class="note warn" role="alert"><b>Please check these large changes:</b><ul style="margin:6px 0 0 18px;padding:0">@foreach ($confirmNeeded as $c)<li>{{ $c }}</li>@endforeach</ul>
        <div style="margin-top:6px">If they are right, tick <b>"I checked these changes"</b> below and press Save again. Nothing has been saved yet.</div></div>
    @endif

    {{-- ===================== LIVE RATES ===================== --}}
    <section class="tab @if ($tab === 'rates') on @endif" id="tab-rates">
        <form method="POST" action="{{ route('admin.rate-center.rates') }}" data-form="rates" autocomplete="off">
            @csrf
            <h2>Raw market rates</h2>
            <div class="card">
                <p class="muted" style="margin:0 0 10px">Type the <b>raw market rate per tola</b>. The margin is added <b>once</b> to the tola rate, and the gram rate is the final tola rate ÷ {{ rtrim(rtrim(number_format($tolaGrams, 4), '0'), '.') }} g. Nothing else is added.</p>
                <div class="scroll"><table class="stack">
                    <thead><tr><th>Category</th><th class="n">Raw rate / tola</th><th class="n">Final / tola</th><th class="n">Final / gram</th><th>Updated</th></tr></thead>
                    <tbody>
                    @foreach ($lines as $key => $l)
                        <tr>
                            <th scope="row" style="color:var(--ink);font-size:15px;text-transform:none;letter-spacing:0">{{ $key === 'silver_999' ? 'Silver 999' : $l['label'].' gold' }}</th>
                            <td class="n" data-label="Raw rate / tola"><input class="num" type="number" step="any" min="0" inputmode="decimal" name="raw[{{ $key }}]" value="{{ old("raw.$key", $dot($l['raw_now'])) }}" data-raw="{{ $key }}" aria-label="Raw rate per tola, {{ $l['label'] }}" @disabled(! $can('rates'))></td>
                            <td class="n" data-label="Final / tola" data-final-tola="{{ $key }}">{{ $l['buy_tola'] > 0 ? $rs($l['buy_tola'], 2) : '—' }}</td>
                            <td class="n" data-label="Final / gram" data-final-gram="{{ $key }}">{{ $l['buy_gram'] > 0 ? $rs($l['buy_gram'], 2) : '—' }}</td>
                            <td class="muted">{{ $when($l['updated_at']) }}@if ($l['updated_by'])<br>{{ $l['updated_by'] }}@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                @foreach ($lines as $key => $l)<input type="hidden" name="orig[raw][{{ $key }}]" value="{{ $dot($l['raw_now']) }}">@endforeach
            </div>

            <h2>Global margin</h2>
            <div class="card">
                <div class="g2">
                    <label class="f">Buy margin % (what the customer pays)<input class="num" type="number" step="any" inputmode="decimal" name="margin_buy" value="{{ old('margin_buy', $dot($marginBuy)) }}" data-margin="buy" @disabled(! $can('margin'))></label>
                    <label class="f">Sell margin % (what we pay)<input class="num" type="number" step="any" inputmode="decimal" name="margin_sell" value="{{ old('margin_sell', $dot($marginSell)) }}" data-margin="sell" @disabled(! $can('margin'))></label>
                </div>
                <input type="hidden" name="orig[margin_buy]" value="{{ $dot($marginBuy) }}"><input type="hidden" name="orig[margin_sell]" value="{{ $dot($marginSell) }}">
                <p class="muted" style="margin:10px 0 0">One margin for every category. Changing it moves every rate and every price on the site. It never touches a bar premium.@if (! $can('margin')) <b>You are not allowed to change it.</b>@endif</p>
            </div>

            <h2>Stone / diamond rate</h2>
            <div class="card">
                <div class="scroll"><table>
                    <thead><tr><th>Stone</th><th class="n">Lowest (Rs)</th><th class="n">Highest (Rs)</th><th>Unit</th></tr></thead>
                    <tbody>
                    @php $stoneRows = array_pad($stone['rows'], count($stone['rows']) + 1, ['label' => '', 'low' => '', 'high' => '', 'unit' => 'carat']); @endphp
                    @foreach ($stoneRows as $i => $row)
                        <tr>
                            <td><input name="stone[{{ $i }}][label]" value="{{ old("stone.$i.label", $row['label']) }}" maxlength="120" @disabled(! $can('rates')) aria-label="Stone name"></td>
                            <td class="n"><input class="num" type="number" min="0" step="1" name="stone[{{ $i }}][low]" value="{{ old("stone.$i.low", $row['low']) }}" @disabled(! $can('rates')) aria-label="Lowest price"></td>
                            <td class="n"><input class="num" type="number" min="0" step="1" name="stone[{{ $i }}][high]" value="{{ old("stone.$i.high", $row['high']) }}" @disabled(! $can('rates')) aria-label="Highest price"></td>
                            <td><select name="stone[{{ $i }}][unit]" @disabled(! $can('rates')) aria-label="Unit">@foreach ($stoneUnits as $k => $name)<option value="{{ $k }}" @selected(old("stone.$i.unit", $row['unit']) === $k)>{{ $name }}</option>@endforeach</select></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                <p class="muted" style="margin:8px 0 0">The stone and diamond rate keeps its own unit (per carat, stone or gram). It is shown on the Live Rates and Diamond pages.</p>
            </div>

            @if ($can('rates') || $can('margin'))
                @if ($confirmNeeded)<label class="confirm"><input type="checkbox" name="confirm" value="1"> I checked these changes</label>@endif
                <div class="right"><span class="muted" data-status></span><button class="btn" type="submit">Save live rates</button></div>
            @else
                <div class="note">You can see the rates but you are not allowed to change them.</div>
            @endif
        </form>
    </section>

    {{-- ===================== BAR PREMIUMS ===================== --}}
    @foreach (['gold' => 'Gold', 'silver' => 'Silver'] as $metal => $name)
        @php $baseLine = $lines[$metal === 'gold' ? 'gold_24k' : 'silver_999']; @endphp
        <section class="tab @if ($tab === $metal) on @endif" id="tab-{{ $metal }}">
            <form method="POST" action="{{ route('admin.rate-center.premiums', $metal) }}" data-form="{{ $metal }}" autocomplete="off">
                @csrf
                <h2>{{ $name }} bar premiums</h2>
                <div class="sum" data-sum="{{ $metal }}">
                    {{ $metal === 'gold' ? '24K' : 'Silver 999' }} raw {{ $rs($baseLine['raw_now']) }} + margin {{ $dot($marginBuy) }}% =
                    <b>{{ $rs($baseLine['buy_tola'], 2) }}</b> per tola · <b>{{ $rs($baseLine['buy_gram'], 2) }}</b> per gram.
                    Each bar = this rate × its weight + its own premium. Packaging is separate and is added in the cart.
                </div>
                <div class="card"><div class="scroll"><table class="stack bars">
                    <thead><tr><th>Bar</th><th class="n">Metal value</th><th style="width:190px">Premium</th><th class="n" style="width:130px">Amount</th><th class="n">Premium (Rs)</th><th class="n">Packaging</th><th class="n">Final bar price</th><th>Updated</th></tr></thead>
                    <tbody>
                    @foreach ($bars[$metal] as $r)
                        <tr data-bar="{{ $r['key'] }}">
                            <th scope="row" style="color:var(--ink);font-size:15px;text-transform:none;letter-spacing:0">{{ $r['label'] }}<div class="muted" style="font-weight:400">{{ $r['active'] }}/{{ $r['products'] }} {{ str('product')->plural($r['products']) }} on sale</div></th>
                            <td class="n" data-label="Metal value" data-bar-base>{{ $r['base'] !== null ? $rs($r['base'], 2) : '—' }}</td>
                            <td data-label="Premium"><select name="premium[{{ $r['key'] }}][type]" data-ptype aria-label="Premium type, {{ $r['label'] }}" @disabled(! $can($metal.'_premiums'))>
                                @foreach (\App\Models\BarPremium::TYPES as $k => $tn)<option value="{{ $k }}" @selected(old("premium.{$r['key']}.type", $r['type']) === $k)>{{ $tn }}</option>@endforeach
                            </select></td>
                            <td class="n" data-label="Amount"><input class="num" type="number" step="any" min="0" inputmode="decimal" name="premium[{{ $r['key'] }}][value]" value="{{ old("premium.{$r['key']}.value", $dot($r['value'])) }}" data-pvalue aria-label="Premium amount, {{ $r['label'] }}" @disabled(! $can($metal.'_premiums'))></td>
                            <td class="n" data-label="Premium (Rs)" data-bar-premium>{{ $r['premium'] !== null ? $rs($r['premium'], 2) : '—' }}</td>
                            <td class="n" data-label="Packaging">{{ $r['packaging_max'] === null ? '—' : ($r['packaging_min'] == $r['packaging_max'] ? $rs($r['packaging_max']) : $rs($r['packaging_min']).'–'.number_format($r['packaging_max'])) }}</td>
                            <td class="n" data-label="Final bar price"><b data-bar-final>{{ $r['final'] !== null ? $rs($r['final']) : '—' }}</b></td>
                            <td class="muted">{{ $when($r['updated_at']) }}@if ($r['updated_by'])<br>{{ $r['updated_by'] }}@endif</td>
                        </tr>
                    @endforeach
                    @if (empty($bars[$metal]))<tr><td colspan="8" class="muted">No {{ strtolower($name) }} bar products yet.</td></tr>@endif
                    </tbody>
                </table></div>@foreach ($bars[$metal] as $r)<input type="hidden" name="orig[premium][{{ $r['key'] }}][type]" value="{{ $r['type'] }}"><input type="hidden" name="orig[premium][{{ $r['key'] }}][value]" value="{{ $dot($r['value']) }}">@endforeach</div>
                <p class="muted">Percentage: a share of the metal value. Fixed: rupees added to each bar. No premium: the bar is sold at its metal value. This is the only place a bar premium is set: the website table, the product pages, the cart and checkout all read it.</p>
                @if ($can($metal.'_premiums'))
                    @if ($confirmNeeded)<label class="confirm"><input type="checkbox" name="confirm" value="1"> I checked these changes</label>@endif
                    <div class="right"><span class="muted" data-status></span><button class="btn" type="submit">Save {{ strtolower($name) }} premiums</button></div>
                @else
                    <div class="note">You can see these premiums but you are not allowed to change them.</div>
                @endif
            </form>
        </section>
    @endforeach

    {{-- ===================== HISTORY ===================== --}}
    @if ($can('history'))
        <section class="tab @if ($tab === 'history') on @endif" id="tab-history">
            <h2>Rate-change history</h2>
            <div class="card"><div class="scroll"><table>
                <thead><tr><th>When</th><th>Who</th><th>What</th><th>Before</th><th>After</th><th>Via</th></tr></thead>
                <tbody>
                @forelse ($changes as $c)
                    <tr><td>{{ $when($c->created_at) }}</td><td>{{ $c->user?->name ?? 'Removed user' }}</td><td>{{ $c->label }}</td><td>{{ $c->before_value ?? '—' }}</td><td><b>{{ $c->after_value }}</b></td><td>{{ $c->via }}</td></tr>
                @empty
                    <tr><td colspan="6" class="muted">No changes yet.</td></tr>
                @endforelse
                </tbody>
            </table></div></div>
            @if ($changes->hasPages())<p style="display:flex;gap:16px">@if ($changes->previousPageUrl())<a href="{{ $changes->previousPageUrl() }}">← Newer</a>@endif @if ($changes->nextPageUrl())<a href="{{ $changes->nextPageUrl() }}">Older →</a>@endif</p>@endif
        </section>
    @endif
</main>

<script>
(function () {
    const tabs = document.querySelectorAll('.tabs button'), panes = document.querySelectorAll('section.tab');
    const show = (name) => { tabs.forEach(b => b.setAttribute('aria-selected', String(b.dataset.tab === name))); panes.forEach(p => p.classList.toggle('on', p.id === 'tab-' + name)); };
    tabs.forEach(b => b.addEventListener('click', () => { show(b.dataset.tab); history.replaceState(null, '', '?tab=' + b.dataset.tab); }));

    // Preview: the numbers come from the server, through the same calculation that prices the site. Nothing is saved.
    const money = (n, d) => 'Rs. ' + Number(n).toLocaleString('en-PK', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 });
    const token = document.querySelector('meta[name=csrf-token]').content;
    let timer = null, seq = 0;
    const collect = () => {
        const fd = new FormData();
        document.querySelectorAll('[data-form=rates] [name^="raw["], [data-form=rates] [name=margin_buy], [data-form=rates] [name=margin_sell]').forEach(i => { if (!i.disabled) fd.append(i.name, i.value); });
        ['gold', 'silver'].forEach(m => document.querySelectorAll('[data-form=' + m + '] [data-bar]').forEach(tr => {
            const k = tr.dataset.bar, t = tr.querySelector('[data-ptype]'), v = tr.querySelector('[data-pvalue]');
            fd.append('premium[' + m + '][' + k + '][type]', t.value); fd.append('premium[' + m + '][' + k + '][value]', t.value === 'none' ? 0 : (v.value || 0));
        }));
        return fd;
    };
    const paint = (data) => {
        Object.entries(data.lines || {}).forEach(([key, l]) => {
            const a = document.querySelector('[data-final-tola="' + key + '"]'), b = document.querySelector('[data-final-gram="' + key + '"]');
            if (a) a.textContent = l ? money(l.buy_tola, 2) : '—';
            if (b) b.textContent = l ? money(l.buy_gram, 2) : '—';
        });
        ['gold', 'silver'].forEach(m => {
            const base = (data.lines || {})[m === 'gold' ? 'gold_24k' : 'silver_999'], sum = document.querySelector('[data-sum=' + m + ']');
            if (sum && base) sum.innerHTML = (m === 'gold' ? '24K' : 'Silver 999') + ' raw ' + money(base.raw) + ' + margin ' + (document.querySelector('[name=margin_buy]').value || 0) + '% = <b>' + money(base.buy_tola, 2) + '</b> per tola · <b>' + money(base.buy_gram, 2) + '</b> per gram. Each bar = this rate × its weight + its own premium. Packaging is separate and is added in the cart.';
            (data.bars[m] || []).forEach(r => {
                const tr = document.querySelector('[data-form=' + m + '] [data-bar="' + r.key + '"]'); if (!tr) return;
                tr.querySelector('[data-bar-base]').textContent = r.base === null ? '—' : money(r.base, 2);
                tr.querySelector('[data-bar-premium]').textContent = r.premium === null ? '—' : money(r.premium, 2);
                tr.querySelector('[data-bar-final]').textContent = r.final === null ? '—' : money(r.final);
            });
        });
    };
    const preview = () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            const mine = ++seq;
            fetch(@json(route('admin.rate-center.preview')), { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' }, body: collect(), credentials: 'same-origin' })
                .then(r => r.ok ? r.json() : Promise.reject()).then(d => { if (mine === seq) paint(d); }).catch(() => {});
        }, 250);
    };
    document.querySelectorAll('[data-form] input, [data-form] select').forEach(i => i.addEventListener('input', preview));
    document.querySelectorAll('[data-ptype]').forEach(s => s.addEventListener('change', () => { const v = s.closest('tr').querySelector('[data-pvalue]'); v.disabled = s.disabled || s.value === 'none'; preview(); }));
    document.querySelectorAll('[data-ptype]').forEach(s => { if (s.value === 'none') s.closest('tr').querySelector('[data-pvalue]').disabled = true; });
    // A disabled value box is not sent; the server reads "No premium" as zero.
    document.querySelectorAll('form[data-form]').forEach(f => f.addEventListener('submit', e => {
        const btn = f.querySelector('button[type=submit]'); if (btn) { btn.disabled = true; btn.textContent = 'Saving…'; }
    }));
})();
</script>
</body>
</html>