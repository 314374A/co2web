/* ============================================================
   GLOBAL API HELPERS – legyenek a legelső sorok a fájlban!
   ============================================================ */
(() => {
  // Dinamikus API-jelöltek (mindig az AKTUÁLIS PATH alapján)
  if (!window.__resolveApiCandidates) {
    window.__resolveApiCandidates = function (relName = 'dashboard_api.php') {
      const p = location.pathname;
      const idx = p.lastIndexOf('/public/');
      const cand = [];
      if (idx !== -1) {
        const basePublic = p.slice(0, idx + '/public/'.length);
        cand.push(`${basePublic}${relName}`);
      }
      // projekt-gyökér jelölt + sima relatív fallback
      cand.push('/co2web/public/dashboard_api.php');
      cand.push(relName);
      return [...new Set(cand)];
    };
  }

  if (!window.__getAPICandidates) {
    window.__getAPICandidates = function (relName = 'dashboard_api.php') {
      if (window.DASH_DATA_API) return [window.DASH_DATA_API];
      return window.__resolveApiCandidates(relName);
    };
  }

  // GET JSON
  if (!window.__apiFetchJSON) {
    window.__apiFetchJSON = async function (urlStr) {
      const r = await fetch(urlStr, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      const t = await r.text();
      let j = null;
      try { j = JSON.parse(t); } catch {}
      const ok = r.ok && (j?.ok === true || Array.isArray(j?.rows));
      return { ok, status: r.status, data: j, rawText: t };
    };
  }

  // POST JSON (x-www-form-urlencoded)
  if (!window.__apiPostJSON) {
    window.__apiPostJSON = async function (baseUrl, payload) {
      const body = new URLSearchParams(payload);
      const res = await fetch(baseUrl, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        },
        credentials: 'same-origin',
        body,
      });
      const txt = await res.text();
      let j = null;
      try { j = JSON.parse(txt); } catch {}
      const ok = res.ok && (j?.ok === true || Array.isArray(j?.rows));
      return { ok, status: res.status, data: j, rawText: txt };
    };
  }
})();

// Smart fetch: POST, ha 403 -> GET ugyanazzal a query-vel
async function __apiSmartJSON(baseUrl, payload) {
  try {
    const { ok, status, data } = await __apiPostJSON(baseUrl, payload);
    if (ok) return { ok: true, data };
    if (status !== 403) return { ok: false, status, data };
  } catch {}
  const url = new URL(baseUrl, location.href);
  Object.entries(payload || {}).forEach(([k, v]) => url.searchParams.set(k, String(v)));
  const { ok, status, data } = await __apiFetchJSON(url.toString());
  return { ok, status, data };
}

/* =======================================================================
   API URL + olvasó GET – mindig biztosítunk from/to tartományt
   ======================================================================= */
function resolveApiPath() {
  const cands =
    typeof __getAPICandidates === 'function'
      ? __getAPICandidates('dashboard_api.php')
      : window.DASH_DATA_API
      ? [window.DASH_DATA_API]
      : ['/co2web/public/dashboard_api.php', 'dashboard_api.php'];
  return cands[0];
}

function apiUrl(params = {}) {
  const base = resolveApiPath();
  const url = new URL(base, window.location.origin);
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && String(v).trim() !== '') url.searchParams.set(k, String(v));
  });
  return url.toString();
}

function __ensurePeriod(fromISO, toISO) {
  let from = String(fromISO || '').trim();
  let to = String(toISO || '').trim();
  if (from && !to) to = from;
  if (!from && to) from = to;
  if (!from || !to) {
    const y = new Date().getFullYear();
    from = `${y}-01-01`;
    to = `${y}-12-31`;
  }
  return { from, to };
}

/* === FÉL-NYITOTT GARANCIA (to > from) – minden API hívás előtt! ======= */
function ensureSemiOpen(fromISO, toISO, gran) {
  const DT = luxon.DateTime;
  let from = DT.fromISO(String(fromISO), { zone: 'utc' });
  let to   = DT.fromISO(String(toISO),   { zone: 'utc' });
  const add = (g) =>
    g === 'day' || g === 'daily' ? { days: 1 } :
    g === 'week' || g === 'weekly' ? { weeks: 1 } :
    (g === 'month' || g === 'monthly' || g === 'month_cum') ? { months: 1 } :
    { years: 1 };
  if (!from.isValid || !to.isValid) {
    const y = new Date().getFullYear();
    from = DT.fromISO(`${y}-01-01`, { zone: 'utc' });
    to   = from.plus({ years: 1 });
  }
  if (to <= from) to = from.plus(add(gran));
  return { from: from.toISODate(), to: to.toISODate() };
}

/** Trend olvasás biztosan action=trend_fetch-csel.
 *  gran lehet: 'day' | 'week' | 'month' | 'month_cum' | 'auto'
 */
async function fetchRows(fromISO, toISO, gran = 'auto') {
  const p = __ensurePeriod(fromISO, toISO);
  const safe = ensureSemiOpen(p.from, p.to, gran === 'auto' ? 'monthly' : gran);
  const url = apiUrl({
    action: 'trend_fetch',
    from: safe.from,
    to: safe.to,
    granularity: gran,
    g: gran,
    _ts: Date.now(),
  });
  const res = await fetch(url, { method: 'GET', credentials: 'same-origin' });
  if (!res.ok) {
    const text = await res.text().catch(() => '');
    throw new Error(`[TREND] HTTP ${res.status} ${res.statusText} ${text}`);
  }
  const j = await res.json().catch(() => null);
  if (!j || j.ok !== true || !Array.isArray(j.rows)) throw new Error('[TREND] invalid JSON payload');
  return j.rows;
}

/* =======================================================================
   Hiányzó overlay pótlása (egyetlen, egyszerű no-data overlay)
   ======================================================================= */
if (typeof window.showDataOverlayWhenNeeded !== 'function') {
  window.showDataOverlayWhenNeeded = function (containerOrId, hasData) {
    let host = containerOrId;
    if (typeof containerOrId === 'string') {
      const cv = document.getElementById(containerOrId);
      host = cv?.parentElement || document.body;
    }
    if (!host) host = document.body;
    let el = host.querySelector('#noDataOverlay');
    if (!el) {
      el = document.createElement('div');
      el.id = 'noDataOverlay';
      el.style.cssText =
        'position:absolute;inset:0;display:none;align-items:center;justify-content:center;font-size:14px;color:#9aa0a6;pointer-events:none;z-index:1;';
      el.textContent = 'No data for the selected period.';
      host.appendChild(el);
    }
    el.style.display = hasData ? 'none' : 'flex';
  };
}

/* =======================================================================
   Chart globál defaultok
   ======================================================================= */
const BRAND = { BLUE: '#2a7dff', FILL: 'rgba(42,125,255,.85)', LINE: '#2a7dff', GRID: 'rgba(148,163,184,.20)', LABEL: '#cbd5e1' };

(function setChartDefaultsOnce() {
  function apply() {
    if (!window.Chart) return;
    Chart.defaults.color = BRAND.LABEL;
    Chart.defaults.font.size = 12;
    Chart.defaults.scale.grid.color = BRAND.GRID;
    Chart.defaults.scale.ticks.backdropColor = 'transparent';
    Chart.defaults.elements.line.borderWidth = 2;
    Chart.defaults.elements.point.radius = 2;
    Chart.defaults.plugins.legend.labels.boxWidth = 10;
    Chart.defaults.datasets.bar = Chart.defaults.datasets.bar || {};
    Chart.defaults.datasets.bar.backgroundColor = BRAND.FILL;
    Chart.defaults.datasets.bar.borderColor = BRAND.BLUE;
    Chart.defaults.datasets.bar.borderWidth = 1.5;
    Chart.defaults.datasets.bar.borderSkipped = false;
    Chart.defaults.datasets.line = Chart.defaults.datasets.line || {};
    Chart.defaults.datasets.line.borderColor = BRAND.LINE;
    Chart.defaults.datasets.line.backgroundColor = 'transparent';
    Chart.defaults.elements.point.backgroundColor = BRAND.LINE;
    Chart.defaults.elements.point.borderColor = BRAND.LINE;
  }
  if (document.readyState === 'complete' || document.readyState === 'interactive') apply();
  else document.addEventListener('DOMContentLoaded', apply);
})();

/* =======================================================================
   Safe guard – egyszerű context getter
   ======================================================================= */
(() => {
  if (!window.safeCtxById) {
    window.safeCtxById = function (id) {
      const el = document.getElementById(id);
      if (!el || typeof el.getContext !== 'function') {
        console.info('[charts] missing canvas:', id);
        return null;
      }
      return el.getContext('2d');
    };
  }
})();

/* =======================================================================
   LEGACY #trend rajzoló – külön canvas: id="trend"
   ======================================================================= */
(() => {
  const hasTimeAdapter = () =>
    !!(window.luxon && window.Chart && Chart._adapters && Chart._adapters._date);

  function getTrendPoints() {
    const pts = Array.isArray(window.DASH_POINTS) ? window.DASH_POINTS : [];
    if (pts.length) {
      return pts.map(p => ({ x: String(p?.x ?? ''), y: Number(p?.y ?? 0) || 0 }));
    }
    if (Array.isArray(window.DASH_LABELS) && Array.isArray(window.DASH_SERIES)) {
      return window.DASH_LABELS.map((lbl, i) => ({ x: String(lbl), y: Number(window.DASH_SERIES?.[i]) || 0 }));
    }
    return [];
  }

  function drawTrend() {
    const el = document.getElementById('trend');
    if (!el) return;

    try {
      if (window.Chart && typeof Chart.getChart === 'function') {
        const existing = Chart.getChart(el) || Chart.getChart(el.id);
        if (existing && typeof existing.destroy === 'function') existing.destroy();
      }
    } catch {}

    const raw = getTrendPoints();
    if (!raw.length) return;

    const points = raw.map(p => ({ x: new Date(String(p.x) + 'T00:00:00'), y: Number(p.y) || 0 }));
    const ctx = el.getContext('2d');
    const isoOK = /^\d{4}-\d{2}-\d{2}/.test(String(raw[0].x));
    const first = points[0].x, last = points[points.length - 1].x;
    const rangeDays = Math.max(1, Math.round((last - first) / 86400000));
    const unit = rangeDays > 45 ? 'month' : 'day';

    const common = {
      animation: false, responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false }, tooltip: { mode: 'index', intersect: false } },
    };

    if (isoOK && hasTimeAdapter()) {
      new Chart(ctx, {
        type: 'line',
        data: { datasets: [{ label: window.DASH_YLABEL || 'Trend', data: points, parsing: { xAxisKey: 'x', yAxisKey: 'y' } }] },
        options: { ...common, scales: { x: { type: 'time', time: { unit }, grid: { display: false } }, y: { beginAtZero: true } } },
      });
      return;
    }

    new Chart(ctx, {
      type: 'line',
      data: {
        labels: points.map(p => {
          const d = p.x instanceof Date ? p.x : new Date(p.x);
          return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
        }),
        datasets: [{ label: window.DASH_YLABEL || 'Trend', data: points.map(p => p.y) }],
      },
      options: { ...common, scales: { x: { type: 'category', grid: { display: false } }, y: { beginAtZero: true } } },
    });
  }
  window.__drawTrend = drawTrend;

  if (window.luxon?.Settings) {
    try { luxon.Settings.defaultLocale = navigator.language || 'en-US'; } catch {}
  }
  document.addEventListener('DOMContentLoaded', drawTrend);
})();

/* =======================================================================
   Period (flatpickr), chips, tabs, qty-filter, delete – kisebb utilok
   ======================================================================= */
(() => {
  let theVal = null;

  function initPeriodPicker() {
    const start = document.getElementById('periodStart');
    const end = document.getElementById('periodEnd');
    const startIso = document.getElementById('periodStartIso');
    const endIso = document.getElementById('periodEndIso');
    if (!start || !end || !startIso || !endIso || !window.flatpickr) return;

    const toIso = d =>
      (d instanceof Date
        ? `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
        : '');

    let fpStart, fpEnd;
    fpStart = flatpickr(start, {
      dateFormat: 'm/d/Y',
      altInput: true,
      altFormat: 'F j, Y',
      onChange: sel => {
        if (sel[0]) {
          if (fpEnd) fpEnd.set('minDate', sel[0]);
          startIso.value = toIso(sel[0]);
          if (!endIso.value) { endIso.value = startIso.value; try { fpEnd && fpEnd.setDate(sel[0], true); } catch {} }
          const ed = fpEnd?.selectedDates?.[0];
          if (ed && ed < sel[0]) { endIso.value = startIso.value; fpEnd.setDate(sel[0], true); }
        } else startIso.value = '';
      },
    });

    fpEnd = flatpickr(end, {
      dateFormat: 'm/d/Y',
      altInput: true,
      altFormat: 'F j, Y',
      onChange: sel => (endIso.value = sel[0] ? toIso(sel[0]) : ''),
    });

    const form = start.closest('form');
    if (form) {
      form.addEventListener('submit', e => {
        const sISO = startIso.value.trim();
        const eISO = endIso.value.trim();
        if (!sISO || !eISO || eISO < sISO) {
          e.preventDefault();
          alert('Please pick a valid period (Start date must be before End date).');
        }
      });
    }
  }

  function addOrReplaceQuery(key, val) {
    const url = new URL(window.location.href);
    if (val == null || String(val).trim() === '') url.searchParams.delete(key);
    else url.searchParams.set(key, String(val));
    if (key === 'range') url.searchParams.delete('year');
    if (key === 'year') url.searchParams.delete('range');
    return url.toString();
  }

  function setActiveChips(param, value) {
    document.querySelectorAll('.js-range, .js-year').forEach(el => {
      if (el.classList.contains('js-range') && param === 'range') {
        const active = String(el.dataset.range) === String(value);
        el.classList.toggle('is-active', active);
        el.setAttribute('aria-pressed', active ? 'true' : 'false');
      } else if (el.classList.contains('js-year') && param === 'year') {
        const active = String(el.dataset.year) === String(value);
        el.classList.toggle('is-active', active);
        el.setAttribute('aria-pressed', active ? 'true' : 'false');
      }
    });
  }

  function initChips() {
    const params = new URL(location.href).searchParams;
    const r = params.get('range');
    theVal = r;
    const y = params.get('year');
    if (r) setActiveChips('range', r);
    if (y) setActiveChips('year', y);
  }

  document.addEventListener(
    'click',
    e => {
      const chip = e.target.closest('.js-range, .js-year');
      if (!chip) return;
      e.preventDefault();
      try { chip.focus(); } catch {}
      const isRange = chip.classList.contains('js-range');
      theVal = isRange ? chip.dataset.range : chip.dataset.year;
      const url = addOrReplaceQuery(isRange ? 'range' : 'year', theVal);
      window.location.assign(url);
    },
    true
  );

  function initTabs() {
    document.querySelectorAll('.tab').forEach(btn => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.tab').forEach(b => {
          b.classList.remove('is-active');
          b.setAttribute('aria-selected', 'false');
        });
        document.querySelectorAll('.tabpane').forEach(p => p.classList.remove('is-active'));
        btn.classList.add('is-active');
        btn.setAttribute('aria-selected', 'true');
        const pane = document.getElementById(btn.dataset.tab);
        if (pane) pane.classList.add('is-active');
        try { sessionStorage.setItem('activeTab', btn.dataset.tab || ''); } catch {}
      });
    });
    const saved = (() => { try { return sessionStorage.getItem('activeTab'); } catch { return null; } })();
    if (saved) document.querySelector(`.tab[data-tab="${saved}"]`)?.click();
    else {
      const hash = (location.hash || '').replace('#', '');
      if (hash) document.querySelector(`.tab[data-tab="${hash}"]`)?.click();
    }
  }

  function initQtyFilter() {
    const qty = document.querySelector('input[name="quantity"]');
    if (!qty) return;
    qty.addEventListener('keypress', e => { if (!/[0-9.,]/.test(e.key)) e.preventDefault(); });
  }

  function initInventoryDelete() {
    async function doDelete(btn) {
      const id = btn.dataset.id;
      if (!id) return;
      if (!confirm('Delete this activity?')) return;
      if (!window.DASH_API)  return alert('Delete failed: API missing');
      if (!window.DASH_CSRF) return alert('Delete failed: CSRF missing');

      const fd = new FormData();
      fd.append('action', 'delete_activity');
      fd.append('id', id);
      fd.append('csrf', window.DASH_CSRF);

      try {
        const res = await fetch(window.DASH_API, { method: 'POST', body: fd });
        const txt = await res.text();
        let data = null;
        try { data = JSON.parse(txt); } catch {}
        if (!res.ok || !data || !data.ok) return alert('Delete failed: ' + (data?.error || res.statusText || 'server'));
        btn.closest('tr')?.remove();
      } catch {
        alert('Delete failed: network');
      }
    }

    document.addEventListener(
      'click',
      e => {
        const btn = e.target.closest?.('.js-del-activity');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        doDelete(btn);
      },
      true
    );
  }

  document.addEventListener('DOMContentLoaded', () => {
    initPeriodPicker();
    initChips();
    initTabs();
    initQtyFilter();
    initInventoryDelete();
  });
})();

/* =======================================================================
   Egyszerű wrapper overlayhez (fix tartomány)
   ======================================================================= */
async function renderOverlayForPeriod(fromISO, toISO) {
  try {
    const rows = await fetchRows(fromISO, toISO, 'auto');
    const hasData = Array.isArray(rows) && rows.length > 0;
    window.showDataOverlayWhenNeeded?.(document.body, hasData);
  } catch (err) {
    console.error(err);
    window.showDataOverlayWhenNeeded?.(document.body, false);
  }
}
