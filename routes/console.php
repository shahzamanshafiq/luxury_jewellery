<?php

use App\Services\ProductPricing;
use App\Services\SpotRates;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Spot rates (gold, silver, USD/PKR). The store's own buy/sell prices are never touched here.
Artisan::command('rates:fetch {--force : Fetch even when Admin has spot rates on manual}', function (SpotRates $spot, ProductPricing $pricing) {
    if ($spot->mode() === 'manual' && ! $this->option('force')) {
        $this->info('Spot rates are on manual in Admin; nothing fetched.');

        return 0;
    }

    ['saved' => $saved, 'failed' => $failed] = $spot->fetch();
    foreach ($saved as $instrument => $value) {
        $this->line("Saved $instrument: $value");
    }
    foreach ($failed as $instrument => $reason) {
        $this->warn("Kept the last $instrument value: $reason");
    }
    if ($saved) {
        // Auto-priced board rows follow spot, so live-rate products follow them too.
        $this->line($pricing->repriceAll().' live-rate product prices updated.');
    }

    return $saved ? 0 : 1;
})->purpose('Fetch gold, silver and USD/PKR spot rates from the configured provider');

Artisan::command('rates:prune', function (SpotRates $spot) {
    $this->info($spot->prune().' old spot readings deleted.');
})->purpose('Delete spot-rate history older than config rates.keep_history_days');

// Live-rate products are repriced whenever Admin saves the rates board and after each spot fetch; this does it on demand.
Artisan::command('products:reprice', function (ProductPricing $pricing) {
    $this->info($pricing->repriceAll().' live-rate product prices updated.');
})->purpose('Recalculate the price of every live-rate product from the current Live Rates board');

$every = max(1, min(60, (int) config('rates.fetch_every_minutes', 1)));
Schedule::command('rates:fetch')->cron("*/{$every} * * * *")->withoutOverlapping(10);
Schedule::command('rates:prune')->dailyAt('03:30');

// Central rates (Admin -> Live Rates & Bar Pricing): switch the site over from the older price board without moving a price, and back.
Artisan::command('rates:adopt-central {--force : Read the older board again even if the central rates are already on} {--dry-run : Work everything out and report it, then undo it (nothing is kept)}', function () {
    try {
        $r = \App\Services\CentralRates::adopt((bool) $this->option('force'), (bool) $this->option('dry-run'));
    } catch (\RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info('Central rates are on. Raw rates per tola: '.collect($r['inputs'])->map(fn ($v, $k) => "$k ".number_format($v))->implode(', '));
    $this->line("Bar premiums: {$r['premiums']} weights. Live-rate products: {$r['before']}; repriced: {$r['changed']}; price moved by Rs. 1 or more: {$r['moved']} (of them bars: {$r['bars_moved']}).");
    foreach ($r['jewellery'] as $section => $pct) {
        $this->line('Jewellery premium started at '.$pct.'% for '.str_replace('_', ' ', $section).' (Admin -> Metal pricing) to keep today\'s prices.');
    }
    $this->line('Price change by group (how many products, how many moved, average and largest change):');
    foreach ($r['groups'] as $name => $g) {
        $this->line(sprintf('  %-18s %4d products  %4d moved  avg %+6.2f%%  largest %+6.2f%%', $name, $g['products'], $g['moved'], $g['avg_pct'], $g['max_pct']));
    }
    foreach ($r['samples'] as $s) {
        $this->line(sprintf('  %-42s %-15s %12s -> %12s', substr($s['name'], 0, 42), $s['group'], number_format($s['before']), number_format($s['after'])));
    }
    if ($r['dry_run']) {
        $this->warn('DRY RUN: nothing was changed.');
    }
})->purpose('Start the central live-rate calculation from what the rates board shows today (no price moves)');

Artisan::command('rates:release-central', function () {
    $n = \App\Services\CentralRates::release();
    $this->info("The older rates board and premiums are back in charge ($n live-rate products repriced). The central tables keep their data.");
})->purpose('Put the older rates board back in charge of prices (the central data is kept)');

Artisan::command('rates:upgrade-board', function () {
    $r = \App\Services\CentralRates::upgradeBoard();
    $this->info('Live Rates board filled in where it was empty: Rawa '.($r['rawa'] ?? 'kept').', Tezabi '.($r['tezabi'] ?? 'kept').', gold size premiums set: '.$r['gold_sizes'].', silver packing premium: '.($r['silver_pack'] ?? 'kept').'.');
    $this->line(app(\App\Services\ProductPricing::class)->repriceAll().' live-rate product prices updated.');
})->purpose('Add the Rawa and Tezabi raw rates and the per-size premiums to the Live Rates board (never overwrites a value that is set)');

Artisan::command('rates:source {mode : auto or manual}', function () {
    if (! in_array($this->argument('mode'), ['auto', 'manual'], true)) {
        $this->error('Use auto or manual.');

        return 1;
    }
    try {
        $r = \App\Services\CentralRates::switchSource($this->argument('mode'));
    } catch (\RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info('Rates source: '.$r['from'].' -> '.$r['to'].' (gold adjustment '.$r['adjust_gold'].'%, silver '.$r['adjust_silver'].'%).');
})->purpose('Set where the raw rates come from: auto (live market) or manual (as typed)');
