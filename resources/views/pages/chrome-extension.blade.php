@extends('layouts.app')

@php
    $url = route('extension.index');
    $seo = [
        'title' => 'LAX Jewellers Chrome Extension – Live Gold & Silver Rates',
        'description' => 'Get live gold, silver and diamond rates in Pakistan directly from your Chrome browser. Install the free LAX Jewellers Chrome Extension.',
        'canonical' => $url,
        'faqs' => [
            ['Is the LAX Jewellers Chrome extension free?', 'Yes. It is free to install and free to use. There is no account to create, no subscription and no advertising.'],
            ['How frequently do the rates update?', 'The extension asks our website for the latest rates each time you open it, and refreshes them every minute while it stays open. You can also press Refresh Rates at any time. The figures themselves change as our Live Rates board changes, which follows the international gold and silver market through the day.'],
            ['Does the extension work on Google Chrome?', 'Yes. It is built for Google Chrome on a computer (version 110 or newer). Other browsers based on Chromium, such as Microsoft Edge, may run it, but we only test it on Chrome.'],
            ['Where do the rates come from?', 'From the same live rates board that runs this website: the Gold Rate, Silver Rate and Live Rates pages. The extension does not use any other source and does not work out its own prices, so what you see in your browser matches what you see here. Diamonds have no live market rate, so the diamond section shows our indicative price guide and says clearly that it is not live.'],
            ['Does the extension collect personal information?', 'No. It does not read your browsing history, the pages you visit or any personal details. It only asks laxjewellers.com for the current rates, and it keeps the last rates it received on your computer so it can show them if you are offline. See the privacy information below.'],
            ['Will it ever show old rates as live?', 'No. It only says "Live" when the rates were updated in the last 15 minutes. Older rates are marked Not recent or Outdated, and if our website cannot be reached the extension says so and labels any saved rates as not live.'],
        ],
    ];
    $schema = [
        \App\Support\Seo::breadcrumbList([['Home', url('/')], ['Chrome Extension', $url]]),
        ['@type' => 'WebPage', 'name' => $seo['title'], 'url' => $url, 'description' => $seo['description']],
        \App\Support\Seo::faqPage($seo['faqs']),
    ];
    $features = [
        ['Live gold rates', 'Today\'s gold rate in Pakistan, updated from our live rates board, without opening a website.'],
        ['24K, 22K, 21K and 18K', 'Gold price per gram and per tola for each purity, in rupees (PKR).'],
        ['Silver rate', 'The silver rate per gram and per tola, taken from the same board.'],
        ['Diamond price guide', 'An indicative diamond price guide in PKR, clearly marked as a guide and not a live price.'],
        ['Quick refresh', 'One click on Refresh Rates fetches the newest figures. They also refresh every minute while the window is open.'],
        ['Last updated time', 'See exactly when the rates were last updated, and a clear warning if they are not recent.'],
        ['Free to use', 'No sign-up, no subscription and no adverts. It does not track what you browse.'],
    ];
    $steps = [
        ['Open the Chrome Web Store page', 'Click the Install Extension button on this page. It opens the LAX Jewellers Live Rates page on the Chrome Web Store.'],
        ['Add it to Chrome', 'Click Add to Chrome, then confirm with Add extension.'],
        ['Pin it to your toolbar', 'Click the puzzle-piece Extensions icon at the top right of Chrome and pin LAX Jewellers – Live Rates.'],
        ['Check the rates', 'Click the LAX Jewellers icon whenever you want today\'s gold, silver and diamond rates.'],
    ];
@endphp

@section('title', $seo['title'])
@section('meta_description', $seo['description'])
@section('canonical', $seo['canonical'])
@section('og_image', asset('media/extension/lax-extension-og.jpg'))
@push('jsonld'){!! \App\Support\Seo::jsonLd(array_values(array_filter($schema))) !!}@endpush
@push('styles')
    <link rel="stylesheet" href="{{ asset_v('css/rate-pages.css') }}">
    <link rel="stylesheet" href="{{ asset_v('css/extension.css') }}">
@endpush

@section('content')
<div class="rp ext">
    <section class="rp-hero ext-hero" aria-labelledby="ext-title">
        <div class="container ext-hero-grid">
            <div>
                <div class="crumbs"><a href="{{ route('home') }}">Home</a><span class="sep">✦</span>Chrome extension</div>
                <p class="rp-kicker">Free Chrome extension</p>
                <h1 class="display" id="ext-title">Live Gold &amp; Silver Rates – Right in Your Chrome Browser</h1>
                <p class="rp-lead">{{ $intro }}</p>
                <div class="ext-actions">
                    @if ($storeUrl)
                        <a class="btn ext-btn" href="{{ $storeUrl }}" target="_blank" rel="noopener">Install Extension</a>
                    @else
                        <span class="btn ext-btn is-soon" role="note">Coming soon to the Chrome Web Store</span>
                    @endif
                    <a class="btn btn-light" href="{{ route('rates.index') }}">View All Live Rates</a>
                </div>
                @unless ($storeUrl)
                    <p class="ext-soon">The extension is being prepared for the Chrome Web Store. This button becomes an Install link as soon as it is published.</p>
                @endunless
            </div>
            <div class="ext-hero-art">
                <img class="ext-logo" src="{{ asset('media/extension/lax-extension-icon.png') }}" alt="LAX Jewellers Live Rates extension logo" width="96" height="96">
                <figure class="ext-shot">
                    <img src="{{ asset('media/extension/popup-gold.png') }}" alt="The LAX Jewellers Live Rates popup showing gold rates for 24K, 22K, 21K and 18K per gram and per tola, and the silver rate" width="380" height="600" fetchpriority="high">
                </figure>
            </div>
        </div>
    </section>

    <section class="rp-section ext-preview" aria-labelledby="ext-preview-title">
        <div class="container">
            <h2 class="display rp-center" id="ext-preview-title">See it in action</h2>
            <p class="rp-center rp-sub">Gold, silver and diamond rates in one small window. These are screenshots of the real extension, using rates taken from this website on 24 December 2026. When you open it you always see today's rates.</p>
            <div class="ext-shots">
                <figure class="ext-shot">
                    <img src="{{ asset('media/extension/popup-gold.png') }}" alt="Gold rates by purity, per gram and per tola, with the live status and last updated time" width="380" height="600" loading="lazy">
                    <figcaption>Gold rates by purity, with a live status and the last updated time</figcaption>
                </figure>
                <figure class="ext-shot">
                    <img src="{{ asset('media/extension/popup-silver-diamond.png') }}" alt="The silver rate per gram and per tola and the indicative diamond price guide" width="380" height="600" loading="lazy">
                    <figcaption>Silver per gram and per tola, and the diamond price guide</figcaption>
                </figure>
                <figure class="ext-shot">
                    <img src="{{ asset('media/extension/popup-offline.png') }}" alt="The extension warning that it cannot reach the website, with the last saved rates marked as not live" width="380" height="600" loading="lazy">
                    <figcaption>If we cannot be reached, saved rates are clearly marked as not live</figcaption>
                </figure>
            </div>
        </div>
    </section>

    <section class="rp-section ext-features" aria-labelledby="ext-features-title">
        <div class="container">
            <h2 class="display rp-center" id="ext-features-title">Everything you need to check the rate</h2>
            <div class="ext-grid">
                @foreach ($features as [$name, $text])
                    <article class="ext-card">
                        <h3>{{ $name }}</h3>
                        <p>{{ $text }}</p>
                    </article>
                @endforeach
            </div>
            <p class="rp-center ext-links">Prefer the website? See today's <a href="{{ route('rate.gold') }}">gold rate in Pakistan</a> (price per gram and per tola), the <a href="{{ route('rate.silver') }}">silver rate</a>, the <a href="{{ route('rate.diamond') }}">diamond rate guide</a> or all <a href="{{ route('rates.index') }}">live rates</a>.</p>
        </div>
    </section>

    <section class="rp-section ext-install" aria-labelledby="ext-install-title">
        <div class="container rp-narrow">
            <h2 class="display" id="ext-install-title">How to install</h2>
            <ol class="ext-steps">
                @foreach ($steps as $i => [$name, $text])
                    <li><span class="ext-n" aria-hidden="true">{{ $i + 1 }}</span><div><h3>{{ $name }}</h3><p>{{ $text }}</p></div></li>
                @endforeach
            </ol>
            @if ($storeUrl)
                <p><a class="btn ext-btn" href="{{ $storeUrl }}" target="_blank" rel="noopener">Install Extension</a></p>
            @else
                <p class="ext-soon-dark">The extension is not on the Chrome Web Store yet. Once it is published, the Install Extension button on this page will open its Chrome Web Store page.</p>
            @endif
        </div>
    </section>

    @include('partials.rate-faq')

    <section class="rp-section ext-privacy" id="privacy" aria-labelledby="ext-privacy-title">
        <div class="container rp-narrow">
            <h2 class="display" id="ext-privacy-title">Privacy information for the extension</h2>
            <p>The LAX Jewellers Live Rates extension does not collect, store or share personal information.</p>
            <ul>
                <li><b>What it reads.</b> Only the public rates from <code>https://laxjewellers.com/api/v1/rates</code>. It cannot read the pages you visit or your browsing history, and it asks for no access to other websites.</li>
                <li><b>What it keeps.</b> The last rates it received, saved on your own computer through Chrome's extension storage, so it can show them (marked as not live) if you are offline, and whether you chose PKR or USD. Nothing else is saved, and it is removed when you uninstall the extension.</li>
                <li><b>What it sends.</b> A request for the rates, like any website visit, which our server sees as an ordinary request (an IP address and the time). The request carries no cookies and no account or personal details.</li>
                <li><b>Links.</b> The "View All Live Rates" and "Visit LAX Jewellers" links open our website with a small tag that tells us the visit came from the extension. It contains no personal information.</li>
                <li><b>No third parties.</b> No analytics, no advertising and no outside services are used.</li>
                <li><b>Permissions.</b> <i>storage</i> (to keep the last rates and your PKR or USD choice) and access to <code>laxjewellers.com/api/v1/*</code> (to fetch them). Nothing else.</li>
            </ul>
            <p>Questions? <a href="{{ route('page.contact') }}">Contact LAX Jewellers</a> at F-7 Markaz, Islamabad.</p>
        </div>
    </section>

    <section class="ext-cta" aria-labelledby="ext-cta-title">
        <div class="container">
            <h2 class="display" id="ext-cta-title">{{ $cta }}</h2>
            <p>Free, quick and always in your toolbar.</p>
            <div class="ext-actions ext-actions-center">
                @if ($storeUrl)
                    <a class="btn ext-btn" href="{{ $storeUrl }}" target="_blank" rel="noopener">{{ $cta }}</a>
                @else
                    <span class="btn ext-btn is-soon" role="note">Coming soon to the Chrome Web Store</span>
                @endif
                <a class="btn btn-light" href="{{ route('rates.index') }}">View All Live Rates</a>
            </div>
        </div>
    </section>
</div>
@endsection
