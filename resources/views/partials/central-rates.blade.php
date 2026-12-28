{{-- The Live Rates tables under the central calculation: the main table (purity, per gram, per tola) and, separately below it,
     the gold and silver bar premium table. $snapshot['central'] comes from App\Services\RateEngine::publicSnapshot(). --}}
@php
    $c = $snapshot['central'] ?? null;
    $money = fn ($v, $d = null) => 'Rs '.number_format((float) $v, $d ?? (fmod((float) $v, 1.0) == 0.0 ? 0 : 2));
    $stone = \App\Services\DiamondRates::manual();
@endphp
@if ($c)
<div class="rp rp-central" data-central>
    <section class="rp-section" id="live-rates-table" aria-labelledby="lr-title">
        <div class="container">
            <h2 class="display" id="lr-title">Live gold and silver rates</h2>
            <p class="rp-sub rp-left">Today's rates in Pakistani rupees, per gram and per tola. One tola = {{ rtrim(rtrim(number_format($c['tola_grams'], 4), '0'), '.') }} grams. These are the metal rates only: bar premiums are shown separately below.</p>
            <div class="rp-table-wrap">
                <table class="rp-table">
                    <caption class="sr-only">Gold and silver rates in Pakistani rupees</caption>
                    <thead><tr><th scope="col">Metal and purity</th><th scope="col">Per gram</th><th scope="col">Per tola</th></tr></thead>
                    <tbody>
                        @foreach ($c['gold'] as $row)
                            <tr data-c-row="{{ $row['key'] }}">
                                <th scope="row">{{ $row['label'] }} gold</th>
                                <td data-label="Per gram" data-c-gram>{{ $money($row['gram'], 2) }}</td>
                                <td data-label="Per tola" data-c-tola>{{ $money($row['tola']) }}</td>
                            </tr>
                        @endforeach
                        @if ($c['silver'])
                            <tr data-c-row="{{ $c['silver']['key'] }}">
                                <th scope="row">Silver 999</th>
                                <td data-label="Per gram" data-c-gram>{{ $money($c['silver']['gram'], 2) }}</td>
                                <td data-label="Per tola" data-c-tola>{{ $money($c['silver']['tola']) }}</td>
                            </tr>
                        @endif
                        @foreach (($stone['rows'] ?? []) as $s)
                            <tr>
                                <th scope="row">{{ $s['label'] }}<small>stone / diamond</small></th>
                                <td colspan="2" data-label="Rate">{{ $money($s['low']) }} – {{ $money($s['high']) }} <small>{{ \App\Services\DiamondRates::UNITS[$s['unit']] ?? '' }}</small></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    @include('partials.bar-premium-table', ['bars' => $c['bars'], 'metals' => ['gold', 'silver']])
</div>
@push('scripts')
<script>
// Keep the tables in step with the page's live refresh.
document.addEventListener('lux:rates', ({ detail }) => {
    const c = detail && detail.central; if (!c) return;
    const money = (v, d) => 'Rs ' + Number(v).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
    const lines = c.gold.concat(c.silver ? [c.silver] : []);
    lines.forEach(l => { const tr = document.querySelector('[data-c-row="' + l.key + '"]'); if (!tr) return;
        tr.querySelector('[data-c-gram]').textContent = money(l.gram, 2);
        tr.querySelector('[data-c-tola]').textContent = money(l.tola, Number.isInteger(l.tola) ? 0 : 2); });
    ['gold', 'silver'].forEach(m => (c.bars[m] || []).forEach(b => { const tr = document.querySelector('[data-bar-row="' + m + ':' + b.key + '"]'); if (!tr) return;
        tr.querySelector('[data-b-base]').textContent = b.base === null ? '—' : money(b.base, 0);
        tr.querySelector('[data-b-premium]').textContent = b.premium_text;
        tr.querySelector('[data-b-final]').textContent = b.final === null ? '—' : money(b.final, 0); }));
});
</script>
@endpush
@endif