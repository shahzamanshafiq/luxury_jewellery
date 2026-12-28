{{-- One table of premium rows (bar weights, or the rate-board sizes). $tableRows, $metal and the page's helpers come from rate-center.blade.php. --}}
            <div class="card"><div class="scroll"><table class="stack bars">
                <thead><tr><th>Size / bar</th><th class="n">Metal value</th><th style="width:190px">Premium</th><th class="n" style="width:130px">Amount</th><th class="n">Premium (Rs)</th><th class="n">Packaging</th><th class="n">Final price</th><th>Updated</th></tr></thead>
                <tbody>
                @foreach ($tableRows as $r)
                <tr data-bar="{{ $r['key'] }}">
                    <th scope="row" style="color:var(--ink);font-size:15px;text-transform:none;letter-spacing:0">{{ $r['label'] }}@if ($r['products'] > 0)<div class="muted" style="font-weight:400">{{ $r['active'] }}/{{ $r['products'] }} {{ str('product')->plural($r['products']) }} on sale</div>@endif</th>
                    <td class="n" data-label="Metal value" data-bar-base>{{ $r['base'] !== null ? $rs($r['base'], 2) : '—' }}</td>
                    <td data-label="Premium"><select name="premium[{{ $r['key'] }}][type]" data-ptype aria-label="Premium type, {{ $r['label'] }}" @disabled(! $can($metal.'_premiums'))>
                        @foreach (\App\Models\BarPremium::TYPES as $k => $tn)<option value="{{ $k }}" @selected(old("premium.{$r['key']}.type", $r['type']) === $k)>{{ $tn }}</option>@endforeach
                    </select></td>
                    <td class="n" data-label="Amount"><input class="num" type="number" step="any" min="0" inputmode="decimal" name="premium[{{ $r['key'] }}][value]" value="{{ old("premium.{$r['key']}.value", $dot($r['value'])) }}" data-pvalue aria-label="Premium amount, {{ $r['label'] }}" @disabled(! $can($metal.'_premiums'))></td>
                    <td class="n" data-label="Premium (Rs)" data-bar-premium>{{ $r['premium'] !== null ? $rs($r['premium'], 2) : '—' }}</td>
                    <td class="n" data-label="Packaging">{{ $r['packaging_max'] === null ? '—' : ($r['packaging_min'] == $r['packaging_max'] ? $rs($r['packaging_max']) : $rs($r['packaging_min']).'–'.number_format($r['packaging_max'])) }}</td>
                    <td class="n" data-label="Final price"><b data-bar-final>{{ $r['final'] !== null ? $rs($r['final']) : '—' }}</b></td>
                    <td class="muted">{{ $when($r['updated_at']) }}@if ($r['updated_by'])<br>{{ $r['updated_by'] }}@endif</td>
                </tr>
                @endforeach
                @if (empty($tableRows))<tr><td colspan="8" class="muted">No {{ strtolower($name) }} bar products yet.</td></tr>@endif
                </tbody>
            </table></div>@foreach ($tableRows as $r)<input type="hidden" name="orig[premium][{{ $r['key'] }}][type]" value="{{ $r['type'] }}"><input type="hidden" name="orig[premium][{{ $r['key'] }}][value]" value="{{ $dot($r['value']) }}">@endforeach</div>
