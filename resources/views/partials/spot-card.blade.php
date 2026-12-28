{{-- One live market card (spot price in dollars, 24h change, bid/ask, rupee equivalent, sparkline).
     Needs $metal ('gold' or 'silver') and $snapshot (LiveRates::snapshot()). rates.js keeps it live inside a [data-rates] element. --}}
@php
    $elements = [
        'gold' => ['sym' => 'Au', 'num' => 79, 'name' => 'Gold', 'pair' => 'XAU/USD'],
        'silver' => ['sym' => 'Ag', 'num' => 47, 'name' => 'Silver', 'pair' => 'XAG/USD'],
    ];
    $el = $elements[$metal];
    $rs = fn ($v) => 'Rs '.number_format($v);
    $usd = fn ($v) => '$'.number_format($v, 2);
    $spot = $snapshot['spot'][$metal] ?? ['price' => 0, 'change' => 0, 'change_pct' => 0, 'history' => [], 'bid_usd_oz' => null, 'ask_usd_oz' => null, 'pkr_per_tola' => null, 'pkr_per_gram' => null];
    $dir = $spot['change'] >= 0 ? 'up' : 'down';
@endphp
<article class="spot-card spot-{{ $metal }}" data-spot="{{ $metal }}">
                        <div class="element-tile" aria-hidden="true">
                            <span class="el-num">{{ $el['num'] }}</span>
                            <span class="el-sym">{{ $el['sym'] }}</span>
                            <span class="el-name">{{ $el['name'] }}</span>
                        </div>
                        <div class="spot-body">
                            <h2 class="spot-name">{{ $el['name'] }} <span>{{ $el['pair'] }}</span></h2>
                            <p class="spot-price" data-price aria-live="polite">{{ $spot['price'] ? $usd($spot['price']) : '—' }}</p>
                            <p class="spot-change is-{{ $dir }}" data-change>
                                <span class="arrow" aria-hidden="true"></span>
                                <span data-change-text>{{ ($spot['change'] >= 0 ? '+' : '−').$usd(abs($spot['change'])) }} ({{ number_format(abs($spot['change_pct']), 2) }}%)</span>
                                <span class="spot-period">24h</span>
                            </p>
                            <dl class="spot-meta">
                                <div @if ($spot['bid_usd_oz'] === $spot['ask_usd_oz']) hidden @endif data-bidask-row><dt>Bid / Ask</dt><dd data-bidask>{{ $spot['bid_usd_oz'] ? $usd($spot['bid_usd_oz']).' / '.$usd($spot['ask_usd_oz']) : '' }}</dd></div>
                                <div @unless ($spot['pkr_per_tola']) hidden @endunless data-pkr-row><dt>In rupees</dt><dd data-pkr>{{ $spot['pkr_per_tola'] ? $rs($spot['pkr_per_tola']).' / tola · '.$rs($spot['pkr_per_gram']).' / gram' : '' }}</dd></div>
                            </dl>
                        </div>
                        <svg class="spark" viewBox="0 0 320 90" preserveAspectRatio="none" aria-hidden="true" data-spark='@json($spot['history'])'>
                            <defs>
                                <linearGradient id="spark-{{ $metal }}" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0" stop-color="currentColor" stop-opacity=".35"/>
                                    <stop offset="1" stop-color="currentColor" stop-opacity="0"/>
                                </linearGradient>
                            </defs>
                            <path class="spark-fill" fill="url(#spark-{{ $metal }})"/>
                            <path class="spark-line"/>
                            <circle class="spark-dot" r="4"/>
                        </svg>
                    </article>