@extends('layouts.app')

@php
    $seo = \App\Support\Seo::page('silver-rate');
    $seo['schema'][] = array_filter([
        '@type' => 'WebPage', 'name' => $seo['title'], 'url' => $seo['canonical'], 'description' => $seo['description'],
        'dateModified' => data_get($table, 'updated_at')?->toIso8601String(),
    ]);
@endphp
@section('title', $seo['title'])
@section('meta_description', $seo['description'])
@section('canonical', $seo['canonical'])
@section('og_image', (string) data_get($bars, 'products.0.image_url', ''))
@push('jsonld'){!! \App\Support\Seo::jsonLd($seo['schema']) !!}@endpush
@push('scripts')
    <script src="{{ asset_v('js/rates.js') }}" defer></script>
@endpush
@push('styles')
    <link rel="stylesheet" href="{{ asset_v('css/rates.css') }}">
    <link rel="stylesheet" href="{{ asset_v('css/rate-pages.css') }}">
@endpush

@section('content')
<div class="rp rp-silver">
    <section class="rp-hero" aria-labelledby="rp-title">
        <div class="container">
            <div class="crumbs"><a href="{{ route('home') }}">Home</a><span class="sep">✦</span>Silver rate today in Pakistan</div>
            <p class="rp-kicker">Silver · PKR</p>
            <h1 class="display" id="rp-title">Silver rate today in Pakistan</h1>
            <p class="rp-lead">Today’s silver rate from LAX Jewellers, Islamabad, for 1 gram, 5 grams, 10 grams, 1 tola, 10 tola and 1 kg.</p>
            @include('partials.rate-nav', ['active' => 'silver'])
        </div>
    </section>
    <section class="rates-page rates-hero spot-band" data-rates data-endpoint="{{ route('rates.live') }}" data-next-in="{{ $snapshot['poll_seconds'] * 1000 }}" aria-label="Live silver market price">
        <div class="container">
            <p class="rh-kicker"><span class="live-dot" aria-hidden="true"></span>Live market price <span>US dollars per troy ounce</span></p>
            <div class="spot-single">
                @include('partials.spot-card', ['metal' => 'silver', 'snapshot' => $snapshot])
            </div>
        </div>
    </section>
    <section class="rp-section rp-board" aria-labelledby="rp-board-title">
        <div class="container rp-narrow">
            <h2 class="display" id="rp-board-title">Silver rate by size</h2>
            @include('partials.rate-table', ['table' => $table, 'first' => 'Pure silver (999)'])
        </div>
    </section>
    @if (! empty($snapshot['central']))<div class="rp">@include('partials.bar-premium-table', ['bars' => $snapshot['central']['bars'], 'metals' => ['silver']])</div>@endif
    @include('partials.rate-bars', ['bars' => $bars, 'metal' => 'silver', 'heading' => 'Silver bars', 'lead' => 'Silver bars priced from today’s silver rate, in sizes from 1 gram to 1 kg. Each bar links to its own product page.'])
    @include('partials.rate-article')
    @include('partials.rate-links', ['heading' => 'Shop silver at today’s rate', 'collections' => $collections, 'extra' => [['Gold rate today', route('rate.gold')], ['Silver bars', route('shop.category', ['parent' => 'silver-bars'])], ['Live rates', route('rates.index')]]])
    @include('partials.rate-faq')
</div>
@endsection
