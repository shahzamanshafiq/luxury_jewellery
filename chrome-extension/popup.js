/*
 * LAX Jewellers – Live Gold & Silver Rates (Chrome extension popup).
 *
 * Every figure shown comes from the website's own read-only feed (GET https://laxjewellers.com/api/v1/rates), which is
 * built by the same code as the website's Gold Rate, Silver Rate and Diamond pages. Nothing is calculated or typed in here.
 * The only data kept on the device is the last successful response (chrome.storage.local), so the popup can say what it
 * last knew when the network is down. No browsing history, no personal data, no analytics.
 */
(function () {
  'use strict';

  const SITE = 'https://laxjewellers.com';
  const PROD_API = SITE + '/api/v1/rates';
  const UTM = '?utm_source=chrome_extension&utm_medium=popup&utm_campaign=live_rates';
  const CACHE_KEY = 'lax_rates_v1';
  const PREF_KEY = 'lax_ccy_v1'; // only the choice "PKR" or "USD"
  let ccy = 'PKR';               // what the rate tables are shown in
  let shown = null;              // the last payload on screen, so a currency change needs no new request
  const AUTO_REFRESH_MS = 60 * 1000; // while the popup is open
  const REQUEST_TIMEOUT_MS = 10 * 1000;
  const LIVE_MAX_AGE_MIN = 15; // older than this is never labelled "Live"

  const inExtension = typeof chrome !== 'undefined' && !!(chrome.runtime && chrome.runtime.id);
  // Outside the extension (local testing in a normal tab) the feed address may be given as ?api=...; inside it never can.
  const API = inExtension ? PROD_API : (new URLSearchParams(location.search).get('api') || PROD_API);

  const $ = (id) => document.getElementById(id);
  const fmt = (n) => Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 });
  const rs = (n) => { const s = document.createDocumentFragment(); s.append(span('cur', 'PKR'), document.createTextNode(fmt(n))); return s; };

  function span(cls, text) { const e = document.createElement('span'); e.className = cls; e.textContent = text; return e; }
  function el(tag, cls, text) { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; }
  function clear(node) { while (node.firstChild) node.removeChild(node.firstChild); }

  // ---------- storage (last good response only) ----------
  const store = {
    get(key) {
      key = key || CACHE_KEY;
      return new Promise((resolve) => {
        try {
          if (inExtension && chrome.storage && chrome.storage.local) {
            chrome.storage.local.get(key, (r) => resolve((r && r[key]) || null));
          } else {
            resolve(JSON.parse(localStorage.getItem(key) || 'null'));
          }
        } catch (e) { resolve(null); }
      });
    },
    set(value, key) {
      key = key || CACHE_KEY;
      try {
        if (inExtension && chrome.storage && chrome.storage.local) chrome.storage.local.set({ [key]: value });
        else localStorage.setItem(key, JSON.stringify(value));
      } catch (e) { /* storing is optional */ }
    },
  };

  // ---------- time ----------
  function pkt(iso) {
    const d = new Date(iso);
    if (isNaN(d)) return '';
    return new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Karachi', day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true }).format(d).replace(/\bam\b/i, 'am').replace(/\bpm\b/i, 'pm') + ' PKT';
  }
  function ago(iso) {
    const mins = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000));
    if (mins < 1) return 'just now';
    if (mins < 60) return mins + ' min ago';
    const h = Math.floor(mins / 60);
    if (h < 48) return h + (h === 1 ? ' hour ago' : ' hours ago');
    const d = Math.floor(h / 24);
    return d + ' days ago';
  }

  // ---------- validation ----------
  function valid(p) {
    return p && p.ok === true && p.currency === 'PKR'
      && p.gold && Array.isArray(p.gold.rows) && p.gold.rows.length > 0
      && p.gold.rows.every((r) => typeof r.karat === 'string' && Number.isFinite(r.per_gram) && Number.isFinite(r.per_tola))
      && (!p.silver || (Number.isFinite(p.silver.per_gram) && Number.isFinite(p.silver.per_tola)));
  }

  // ---------- fetching ----------
  async function load(force) {
    const ctl = new AbortController();
    const timer = setTimeout(() => ctl.abort(), REQUEST_TIMEOUT_MS);
    try {
      const res = await fetch(API, { headers: { Accept: 'application/json' }, cache: force ? 'reload' : 'default', credentials: 'omit', signal: ctl.signal });
      if (res.status === 429) throw new Error('rate-limit');
      if (res.status === 503) throw new Error('unavailable');
      if (!res.ok) throw new Error('http-' + res.status);
      const payload = await res.json();
      if (!valid(payload)) throw new Error('bad-data');
      return payload;
    } finally {
      clearTimeout(timer);
    }
  }

  function explain(err) {
    const m = String((err && err.message) || err);
    if (m === 'rate-limit') return 'Too many requests. Please wait a minute and try again.';
    if (m === 'unavailable') return 'LAX Jewellers rates are temporarily unavailable. Please try again in a few minutes.';
    if (m === 'bad-data') return 'The rates feed returned data this version of the extension cannot read. Please try again later or open laxjewellers.com.';
    if (err && err.name === 'AbortError') return 'The request took too long. Check your internet connection and try again.';
    if (/^http-/.test(m)) return 'The rates feed answered with an error (' + m.replace('http-', '') + '). Please try again later.';
    return 'Could not reach laxjewellers.com. Check your internet connection and try again.';
  }

  // ---------- rendering ----------
  function setStatus(kind, label, text) {
    const pill = $('pill');
    pill.className = 'pill pill-' + kind;
    pill.textContent = label;
    $('updated').textContent = text;
  }
  function notice(text, bad) {
    const n = $('notice');
    n.hidden = !text;
    n.textContent = text || '';
    n.className = 'notice' + (bad ? ' bad' : '');
  }

  // ----- the live market (world spot prices in US dollars) -----
  const fmt2 = (n) => Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const usd = (n, dp) => { const s = document.createDocumentFragment(); s.append(span('cur', '$'), document.createTextNode(dp === 0 ? fmt(n) : fmt2(n))); return s; };

  // The market block is optional: it is used only when its numbers are real numbers.
  function marketOf(p) {
    const m = p && p.market;
    if (!m || typeof m !== 'object') return null;
    const ok = (s) => s && Number.isFinite(s.price) && Number.isFinite(s.per_gram) && Number.isFinite(s.per_tola);
    if (!ok(m.gold) && !ok(m.silver)) return null;
    return { usd_pkr: Number.isFinite(m.usd_pkr) ? m.usd_pkr : null, updated_at: m.updated_at || null, gold: ok(m.gold) ? m.gold : null, silver: ok(m.silver) ? m.silver : null };
  }

  function spark(svg, history) {
    const line = svg.querySelector('polyline');
    const h = Array.isArray(history) ? history.filter(Number.isFinite) : [];
    if (h.length < 2) { svg.hidden = true; return; }
    svg.hidden = false;
    const lo = Math.min.apply(null, h), hi = Math.max.apply(null, h), span_ = hi - lo || 1;
    line.setAttribute('points', h.map((v, i) => (i * 100 / (h.length - 1)).toFixed(1) + ',' + (24 - ((v - lo) / span_) * 22).toFixed(1)).join(' '));
  }

  function renderMarket(m) {
    const card = $('market-card');
    if (!m) { card.hidden = true; return; }
    card.hidden = false;
    [['gold', 'mkt-gold'], ['silver', 'mkt-silver']].forEach(([k, id]) => {
      const box = $(id), s = m[k];
      box.hidden = !s;
      if (!s) return;
      const price = $(id + '-price'); clear(price); price.append(usd(s.price));
      const up = !(s.change < 0);
      const chip = $(id + '-chip');
      chip.className = 'chip ' + (up ? 'up' : 'down');
      chip.textContent = (up ? '▲ +$' : '▼ −$') + fmt2(Math.abs(s.change)) + ' (' + fmt2(Math.abs(s.change_pct)) + '%)';
      $(id + '-sub').textContent = Number.isFinite(s.bid) && Number.isFinite(s.ask) && s.bid !== s.ask ? 'Bid $' + fmt2(s.bid) + ' · Ask $' + fmt2(s.ask) : '24h change';
      spark($(id + '-spark'), s.history);
    });
  }

  // ----- gold, silver, diamond, in PKR (the shop's own rates) or USD (the world market) -----
  function renderGold(rows, m) {
    const body = $('gold-rows');
    clear(body);
    $('gold-ccy').textContent = ccy === 'USD' ? 'USD · market' : 'PKR';
    rows.forEach((r) => {
      const tr = document.createElement('tr');
      tr.append(el('td', '', r.karat));
      const g = document.createElement('td'), t = document.createElement('td'), b = el('b');
      if (ccy === 'USD' && m && m.gold) {
        const f = (parseInt(r.karat, 10) || 24) / 24; // 22K is 22/24 of pure gold, and so on
        g.append(usd(m.gold.per_gram * f)); b.append(usd(m.gold.per_tola * f));
      } else { g.append(rs(r.per_gram)); b.append(rs(r.per_tola)); }
      t.append(b);
      tr.append(g, t);
      body.append(tr);
    });
  }

  function renderSilver(s, m) {
    $('silver-purity').textContent = s.purity || 'Pure silver (999)';
    const useUsd = ccy === 'USD' && m && m.silver;
    ['silver-gram', 'silver-tola'].forEach((id, i) => {
      const e = $(id); clear(e);
      if (useUsd) e.append(usd(i === 0 ? m.silver.per_gram : m.silver.per_tola));
      else e.append(rs(i === 0 ? s.per_gram : s.per_tola));
    });
  }

  const range = (a, b) => { const f = document.createDocumentFragment(); f.append(span('cur', 'PKR'), document.createTextNode(fmt(a) + ' – ' + fmt(b))); return f; };
  const rangeUsd = (a, b, rate) => { const f = document.createDocumentFragment(); f.append(span('cur', '$'), document.createTextNode(fmt(a / rate) + ' – ' + fmt(b / rate))); return f; };

  function renderDiamond(d, m) {
    const card = $('diamond-card');
    if (!d || !Array.isArray(d.rows) || d.rows.length === 0) { card.hidden = true; return; }
    const rate = ccy === 'USD' && m && m.usd_pkr ? m.usd_pkr : null;
    if (ccy === 'USD' && !rate) { card.hidden = true; return; } // no dollar rate, so no honest conversion
    card.hidden = false;
    $('diamond-sub').textContent = d.title + (d.updated_on ? ' · ' + d.updated_on : '');
    const head = $('diamond-head'), body = $('diamond-rows');
    clear(head); clear(body);
    const hr = document.createElement('tr');
    const cell = (lo, hi) => (rate ? rangeUsd(lo, hi, rate) : range(lo, hi));
    if (d.type === 'price_guide') {
      ['Carat', 'Price per carat'].forEach((t) => hr.append(el('th', '', t)));
      head.append(hr);
      d.rows.forEach((r) => {
        const tr = document.createElement('tr');
        tr.append(el('td', '', r.label));
        const c = document.createElement('td'); c.append(cell(r.per_carat_low, r.per_carat_high));
        tr.append(c); body.append(tr);
      });
    } else {
      ['Stone', 'Price'].forEach((t) => hr.append(el('th', '', t)));
      head.append(hr);
      d.rows.forEach((r) => {
        const tr = document.createElement('tr');
        tr.append(el('td', '', r.label));
        const c = document.createElement('td'); c.append(cell(r.low, r.high));
        if (r.unit) c.append(el('small', '', r.unit));
        tr.append(c); body.append(tr);
      });
    }
    $('diamond-note').textContent = (d.note || 'Indicative only. Not a live price.') + (rate ? ' Shown in US dollars at Rs ' + fmt2(rate) + ' to the dollar.' : '');
  }

  // The PKR / USD switch: shown only when the feed has a market price to work from.
  function syncCurrency(m) {
    const bar = $('ccy');
    bar.hidden = !m;
    if (!m) ccy = 'PKR';
    ['PKR', 'USD'].forEach((c) => $('ccy-' + c.toLowerCase()).setAttribute('aria-pressed', String(ccy === c)));
    const b = $('brand-ccy'); b.textContent = ccy; b.title = ccy === 'USD' ? 'US dollars' : 'Pakistani rupees';
    $('usd-note').hidden = !(ccy === 'USD' && m);
  }

  function setCurrency(c) {
    ccy = c;
    store.set(c, PREF_KEY);
    if (shown) drawTables(shown.payload);
  }

  function drawTables(payload) {
    const m = marketOf(payload);
    syncCurrency(m);
    renderMarket(m);
    renderGold(payload.gold.rows, m);
    if (payload.silver) renderSilver(payload.silver, m);
    $('silver-gram').closest('section').hidden = !payload.silver;
    renderDiamond(payload.diamond, m);
  }

  function show(which) {
    $('loading').hidden = which !== 'loading';
    $('error').hidden = which !== 'error';
    $('rates').hidden = which !== 'rates';
    $('content').setAttribute('aria-busy', which === 'loading' ? 'true' : 'false');
  }

  function render(payload, opts) {
    opts = opts || {};
    shown = { payload: payload };
    drawTables(payload);
    show('rates');

    const when = payload.updated_at;
    const ageMin = when ? (Date.now() - new Date(when).getTime()) / 60000 : Infinity;
    const stamp = when ? 'Updated ' + pkt(when) : 'Update time unknown';

    if (opts.offline) {
      setStatus('bad', 'Not live', stamp + ' (' + (when ? ago(when) : '?') + ')');
      notice('Showing the last rates saved on this computer. They may be out of date. ' + opts.reason, true);
    } else if (payload.stale) {
      setStatus('bad', 'Outdated', stamp);
      notice('These rates have not been updated for more than ' + (payload.stale_after_hours || 24) + ' hours. Please check laxjewellers.com before relying on them.', true);
    } else if (ageMin > LIVE_MAX_AGE_MIN) {
      setStatus('old', 'Not recent', stamp + ' (' + ago(when) + ')');
      notice('The rates have not been refreshed in the last ' + LIVE_MAX_AGE_MIN + ' minutes. They may have moved.', false);
    } else {
      setStatus('live', 'Live', stamp);
      notice('', false);
    }
  }

  // ---------- flow ----------
  let busy = false;
  async function refresh(force) {
    if (busy) return;
    busy = true;
    const btn = $('refresh');
    btn.disabled = true;
    $('refresh-label').textContent = 'Refreshing…';
    const hasRates = !$('rates').hidden;
    if (!hasRates) { show('loading'); setStatus('wait', 'Loading', 'Fetching the latest rates…'); }
    try {
      const payload = await load(force);
      store.set({ payload: payload, savedAt: Date.now() });
      render(payload);
    } catch (err) {
      const reason = explain(err);
      const cached = await store.get();
      if (cached && valid(cached.payload)) {
        render(cached.payload, { offline: true, reason: reason });
      } else if (hasRates) {
        // Keep what is on screen, but say it did not refresh.
        notice('Could not refresh: ' + reason, true);
        setStatus('bad', 'Not live', $('updated').textContent);
      } else {
        show('error');
        $('error-msg').textContent = reason;
        setStatus('bad', 'Error', 'No rates to show');
        notice('', false);
      }
    } finally {
      busy = false;
      btn.disabled = false;
      $('refresh-label').textContent = 'Refresh Rates';
    }
  }

  document.addEventListener('DOMContentLoaded', async () => {
    $('link-rates').href = SITE + '/rates' + UTM;
    $('link-site').href = SITE + '/' + UTM;
    $('refresh').addEventListener('click', () => refresh(true));
    $('ccy-pkr').addEventListener('click', () => setCurrency('PKR'));
    $('ccy-usd').addEventListener('click', () => setCurrency('USD'));
    const pref = await store.get(PREF_KEY);
    if (pref === 'USD' || pref === 'PKR') ccy = pref;
    refresh(false);
    setInterval(() => { if (!document.hidden) refresh(true); }, AUTO_REFRESH_MS);
  });
})();
