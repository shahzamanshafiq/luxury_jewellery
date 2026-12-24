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
    get() {
      return new Promise((resolve) => {
        try {
          if (inExtension && chrome.storage && chrome.storage.local) {
            chrome.storage.local.get(CACHE_KEY, (r) => resolve((r && r[CACHE_KEY]) || null));
          } else {
            resolve(JSON.parse(localStorage.getItem(CACHE_KEY) || 'null'));
          }
        } catch (e) { resolve(null); }
      });
    },
    set(value) {
      try {
        if (inExtension && chrome.storage && chrome.storage.local) chrome.storage.local.set({ [CACHE_KEY]: value });
        else localStorage.setItem(CACHE_KEY, JSON.stringify(value));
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

  function renderGold(rows) {
    const body = $('gold-rows');
    clear(body);
    rows.forEach((r) => {
      const tr = document.createElement('tr');
      tr.append(el('td', '', r.karat));
      const g = document.createElement('td'); g.append(rs(r.per_gram));
      const t = document.createElement('td'); const b = el('b'); b.append(rs(r.per_tola)); t.append(b);
      tr.append(g, t);
      body.append(tr);
    });
  }

  function renderSilver(s) {
    $('silver-purity').textContent = s.purity || 'Pure silver (999)';
    ['silver-gram', 'silver-tola'].forEach((id, i) => { const e = $(id); clear(e); e.append(rs(i === 0 ? s.per_gram : s.per_tola)); });
  }

  const range = (a, b) => { const f = document.createDocumentFragment(); f.append(span('cur', 'PKR'), document.createTextNode(fmt(a) + ' – ' + fmt(b))); return f; };

  function renderDiamond(d) {
    const card = $('diamond-card');
    if (!d || !Array.isArray(d.rows) || d.rows.length === 0) { card.hidden = true; return; }
    card.hidden = false;
    $('diamond-sub').textContent = d.title + (d.updated_on ? ' · ' + d.updated_on : '');
    const head = $('diamond-head'), body = $('diamond-rows');
    clear(head); clear(body);
    const hr = document.createElement('tr');
    if (d.type === 'price_guide') {
      ['Carat', 'Price per carat'].forEach((t) => hr.append(el('th', '', t)));
      head.append(hr);
      d.rows.forEach((r) => {
        const tr = document.createElement('tr');
        tr.append(el('td', '', r.label));
        const c = document.createElement('td'); c.append(range(r.per_carat_low, r.per_carat_high));
        tr.append(c); body.append(tr);
      });
    } else {
      ['Stone', 'Price'].forEach((t) => hr.append(el('th', '', t)));
      head.append(hr);
      d.rows.forEach((r) => {
        const tr = document.createElement('tr');
        tr.append(el('td', '', r.label));
        const c = document.createElement('td'); c.append(range(r.low, r.high));
        if (r.unit) c.append(el('small', '', r.unit));
        tr.append(c); body.append(tr);
      });
    }
    $('diamond-note').textContent = d.note || 'Indicative only. Not a live price.';
  }

  function show(which) {
    $('loading').hidden = which !== 'loading';
    $('error').hidden = which !== 'error';
    $('rates').hidden = which !== 'rates';
    $('content').setAttribute('aria-busy', which === 'loading' ? 'true' : 'false');
  }

  function render(payload, opts) {
    opts = opts || {};
    renderGold(payload.gold.rows);
    if (payload.silver) renderSilver(payload.silver);
    $('silver-gram').closest('section').hidden = !payload.silver;
    renderDiamond(payload.diamond);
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

  document.addEventListener('DOMContentLoaded', () => {
    $('link-rates').href = SITE + '/rates' + UTM;
    $('link-site').href = SITE + '/' + UTM;
    $('refresh').addEventListener('click', () => refresh(true));
    refresh(false);
    setInterval(() => { if (!document.hidden) refresh(true); }, AUTO_REFRESH_MS);
  });
})();
