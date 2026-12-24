# LAX Jewellers – Live Gold & Silver Rates (Chrome extension)

A small Manifest V3 extension that shows today's **gold**, **silver** and **diamond** rates in Pakistan (PKR) from LAX Jewellers, Islamabad.
Website: <https://laxjewellers.com/> · Landing page: <https://laxjewellers.com/chrome-extension> · Support: <https://laxjewellers.com/contact>

## What it shows

| Section | What is shown |
|---|---|
| Gold | 24K, 22K, 21K and 18K, per gram and per tola |
| Silver | Pure silver (999), per gram and per tola |
| Diamond | The website's own diamond information: the rates saved in Admin → Diamond rates, or else the converted price guide. Always labelled **Indicative · not live**, because there is no live diamond market rate |
| Status | Live / Not recent / Outdated / Not live, and the last updated date and time (PKT) |
| Buttons | Refresh Rates, View All Live Rates (opens <https://laxjewellers.com/rates>), Visit LAX Jewellers, "Powered by LAX Jewellers" |

## Where the numbers come from

The extension has **no rates of its own** and calculates nothing. It reads one public, read-only address on the website:

```
GET https://laxjewellers.com/api/v1/rates
```

That feed is built by `App\Services\ExtensionRates` in the Laravel project, which calls the same classes that build the website's Gold Rate, Silver Rate and Diamond pages (`RateTables`, `DiamondRates`, `DiamondPkr`). The price board in Admin → Live rates (with the Rate premium applied) is the single source, so the extension, the website, the product pages and the cart always agree.

Response shape (all money is whole rupees, all times are ISO 8601 in Pakistan time):

```json
{
  "ok": true, "currency": "PKR", "tola_grams": 11.6638,
  "generated_at": "...", "updated_at": "...", "stale": false, "stale_after_hours": 24,
  "gold":   { "updated_at": "...", "stale": false, "rows": [ { "karat": "24K", "per_gram": 35031, "per_10_gram": 346909, "per_tola": 404628 } ] },
  "silver": { "updated_at": "...", "stale": false, "purity": "Pure silver (999)", "per_gram": 524, "per_10_gram": 5238, "per_tola": 6109 },
  "diamond": { "type": "store_rates | price_guide", "live": false, "title": "...", "updated_on": "...", "note": "...", "rows": [ ... ] },
  "links": { "site": "...", "live_rates": "...", "gold_rate": "...", "silver_rate": "...", "diamond_rate": "...", "contact": "..." }
}
```

If the price board has no gold or silver price the feed answers `503 {"ok": false}` and the extension shows an error. The feed sends `Cache-Control: public, max-age=30`, `X-Robots-Tag: noindex`, is limited to 60 requests a minute per address, accepts GET only and sets no cookies.

## Never showing old rates as live

* **Live** is shown only when the rates were updated in the last 15 minutes and the website has not flagged them stale.
* Older than 15 minutes: **Not recent**, with a warning. Older than the website's own limit (24 hours): **Outdated**.
* If the website cannot be reached the popup shows an error, or, if it has a saved copy, shows that copy marked **Not live** with a warning that it may be out of date.

## Files

```
manifest.json   Manifest V3. Permissions: "storage" and host access to https://laxjewellers.com/api/v1/* only
popup.html      The popup
popup.css       Styles (system fonts, no remote files)
popup.js        Fetches the feed, renders it, handles refresh, errors and offline
icons/          16, 32, 48 and 128 px icons, and logo.png used in the popup header
```

There is no background script, no content script and no remote code. No Chrome Web Store-only files (README, privacy text) go into the ZIP.

## Refreshing

* Each time the popup opens it asks the feed for fresh rates (a 30 second browser cache applies).
* While it stays open it refreshes every 60 seconds.
* **Refresh Rates** bypasses the cache.
* The last good response is stored in `chrome.storage.local` (key `lax_rates_v1`) only so it can be shown, marked not live, when the network is down.

## Run it locally

See `TESTING.md` (in the delivery folder next to the ZIP). In short: open `chrome://extensions`, turn on **Developer mode**, click **Load unpacked** and choose this `chrome-extension` folder.

## Build the Web Store package

The ZIP contains only the files above (manifest at the root). The finished file is `lax-jewellers-live-rates-1.0.0.zip` in the delivery folder. To rebuild it, zip `manifest.json`, `popup.html`, `popup.css`, `popup.js` and the `icons` folder, with forward-slash paths.

## Changing the version

Edit `"version"` in `manifest.json` (for example 1.0.1) before each new upload to the Chrome Web Store. Google rejects an upload with the same or a lower version.

## Privacy

See `PRIVACY.md`. In one line: the extension collects nothing about you.
