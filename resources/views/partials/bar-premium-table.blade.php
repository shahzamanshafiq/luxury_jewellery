{{-- The bar premium table: every gold and silver bar weight on sale, its metal value, its premium and its price.
     $bars = ['gold' => [...], 'silver' => [...]] from RateEngine::publicSnapshot(); $metals = which tables to show. --}}
@php $money = fn ($v) => 'Rs '.number_format((float) $v); @endphp
@foreach ($metals as $metal)
    @continue(empty($bars[$metal]))
    <section class="rp-section" id="{{ $metal }}-bar-premiums" aria-labelledby="bp-{{ $metal }}-title">
        <div class="container">
            <h2 class="display" id="bp-{{ $metal }}-title">{{ ucfirst($metal) }} bar prices and premiums</h2>
            <p class="rp-sub rp-left">Each bar is priced from the {{ $metal === 'gold' ? '24K gold' : 'pure silver (999)' }} rate above, by its weight, plus the premium for that size. Packaging, where a bar has it, is extra and shown in your cart.</p>
            <div class="rp-table-wrap">
                <table class="rp-table rp-table-bars">
                    <caption class="sr-only">{{ ucfirst($metal) }} bar prices in Pakistani rupees</caption>
                    <thead><tr><th scope="col">Bar</th><th scope="col">Metal value</th><th scope="col">Premium</th><th scope="col">Bar price</th><th scope="col">Packaging</th></tr></thead>
                    <tbody>
                        @foreach ($bars[$metal] as $b)
                            <tr data-bar-row="{{ $metal }}:{{ $b['key'] }}">
                                <th scope="row">{{ $b['label'] }}</th>
                                <td data-label="Metal value" data-b-base>{{ $b['base'] === null ? '—' : $money($b['base']) }}</td>
                                <td data-label="Premium" data-b-premium>{{ $b['premium_text'] }}</td>
                                <td data-label="Bar price" data-b-final><b>{{ $b['final'] === null ? '—' : $money($b['final']) }}</b></td>
                                <td data-label="Packaging">{{ $b['packaging'] === null ? '—' : (is_array($b['packaging']) ? $money($b['packaging'][0]).' – '.number_format($b['packaging'][1]) : ($b['packaging'] > 0 ? $money($b['packaging']) : 'none')) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endforeach