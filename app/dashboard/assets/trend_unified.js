/* app/dashboard/assets/trend_unified.js
   Egységes trend vezérlés – a nézetváltás NEM változtatja a dátumtartományt */

(() => {
  const DT = luxon.DateTime;

  // --- API URL a globál helper alapján ---
  function getApiUrl() {
    if (window.DASH_DATA_API) return window.DASH_DATA_API;
    if (window.DASH_API)      return window.DASH_API;
    if (typeof resolveApiPath === 'function') return resolveApiPath();
    return 'dashboard_api.php';
  }

  // --- API hívás: action=trend_fetch + view + granularity + g ---
  async function apiTrendFetch({ granularity, from, to }) {
    const api = getApiUrl();

    const params = new URLSearchParams();
    params.set('action', 'trend_fetch');
    params.set('from', from);
    params.set('to', to);
    // több név egyszerre, hogy bármelyiket is olvassa az API, jó legyen
    params.set('granularity', granularity);
    params.set('g', granularity);
    // „view” is érthető a backendnek (month/day/week/year)
    if (granularity === 'daily')        params.set('view', 'day');
    else if (granularity === 'weekly')  params.set('view', 'week');
    else if (granularity === 'yearly')  params.set('view', 'year');
    else if (granularity === 'month_cum') params.set('view', 'month_cum');
    else params.set('view', 'month'); // monthly

    const url = `${api}?${params.toString()}`;

    const r = await fetch(url, {
      method: 'GET',
      headers: { Accept: 'application/json' },
      credentials: 'same-origin'
    });

    if (!r.ok) {
      const txt = await r.text().catch(() => '');
      throw new Error(`HTTP ${r.status} @ ${url}\n${txt}`);
    }
    return r.json();
  }

  // --- DOM elemek ---
  const root = document.getElementById('trend-unified-card');
  if (!root) return;

  const canvas = document.getElementById('chartMain');
  if (!canvas) return;

  const ctx = canvas.getContext('2d');
  const viewButtons = root.querySelectorAll('.view-btn[data-view]');
  const typeToggle  = root.querySelector('#trendTypeToggle');

  // --- állapot ---
  const st = {
    from: null,
    to: null,
    granularity: 'monthly',
    chartType: 'line'
  };

  // --- dátumtartomány beolvasása a canvas data attribútumaiból ---
  (function initRange() {
    let from = (canvas.dataset.from || '').trim();
    let to   = (canvas.dataset.to   || '').trim();

    if (!/^\d{4}-\d{2}-\d{2}$/.test(from)) {
      const y = DT.now().year;
      from = `${y}-01-01`;
    }

    if (!/^\d{4}-\d{2}-\d{2}$/.test(to)) {
      const y = DT.fromISO(from, { zone: 'utc' }).year;
      to = `${y + 1}-01-01`;
    }

    st.from = from;
    st.to   = to;
  })();

  // --- X normalizálása: mindig YYYY-MM-DD string legyen ---
  function normX(x) {
    const s = String(x ?? '').trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
    if (/^\d{4}-\d{2}$/.test(s))       return `${s}-01`;
    const d = DT.fromISO(s, { zone: 'utc' });
    return d.isValid ? d.toISODate() : s;
  }

  let chart = null;
  let renderToken = 0;

  async function render() {
    const myToken = ++renderToken;

    try {
      const gran = st.granularity;

      const resp = await apiTrendFetch({
        granularity: gran,
        from: st.from,
        to: st.to
      });

      const ok   = (resp && typeof resp.ok !== 'undefined') ? resp.ok : true;
      const rows = resp.rows || [];
      const granularity = resp.granularity || gran;

      if (myToken !== renderToken) return;
      if (!ok) throw new Error('API not ok');

      const rowsAsc = Array.isArray(rows)
        ? [...rows].sort((a, b) =>
            String(a.x ?? a.day ?? a.week_start ?? a.month ?? '')
              .localeCompare(String(b.x ?? b.day ?? b.week_start ?? b.month ?? ''))
          )
        : [];

      const pts = rowsAsc.map(r => ({
        x: normX(r.x ?? r.day ?? r.week_start ?? r.month),
        y: Number(r.y ?? r.co2e_kg) || 0
      }));

      // --- Category skála: amit az API ad, azt látjuk címkének ---
      const options = {
        parsing: { xAxisKey: 'x', yAxisKey: 'y' },
        animation: false,
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          x: {
            type: 'category',
            grid: { display: false },
            ticks: {
              autoSkip: true,
              maxRotation: 60,
              callback: function(value) {
                // value → index, labelt a scale adja
                if (this && typeof this.getLabelForValue === 'function') {
                  return this.getLabelForValue(value);
                }
                return value;
              }
            }
          },
          y: {
            beginAtZero: true
          }
        },
        plugins: {
          legend: { display: false },
          tooltip: {
            mode: 'index',
            intersect: false,
            callbacks: {
              title(items) {
                if (!items || !items.length) return '';
                // label = a dátum string, amit a kategória skála használ
                return items[0].label || '';
              }
            }
          }
        }
      };

      const dataset = {
        label: window.DASH_YLABEL || 'CO₂e',
        data: pts,
        tension: 0.2,
        pointRadius: 2
      };

      // előző chart biztos törlése
      try {
        if (window.Chart && typeof Chart.getChart === 'function') {
          const existing = Chart.getChart(canvas) || Chart.getChart(canvas.id);
          if (existing && existing !== chart && typeof existing.destroy === 'function') {
            existing.destroy();
          }
        }
      } catch (e) {
        console.warn('[trend_unified] Chart.getChart cleanup hiba:', e);
      }

      if (chart && typeof chart.destroy === 'function') {
        chart.destroy();
        chart = null;
      }

      chart = new Chart(ctx, {
        type: st.chartType === 'bar' ? 'bar' : 'line',
        data: { datasets: [dataset] },
        options
      });

      const firstISO = pts[0]?.x ? String(pts[0].x).slice(0, 10) : '';
      const lastISO  = pts.length ? String(pts[pts.length - 1].x).slice(0, 10) : '';
      if (firstISO) canvas.setAttribute('data-from', firstISO);
      if (lastISO)  canvas.setAttribute('data-to',   lastISO);

      // debughoz hasznos lehet:
      // console.log('[trend_unified] granularity:', granularity, 'points:', pts.length);

    } catch (e) {
      console.error('[trend_unified] render error:', e);
    }
  }

  // --- nézet váltása (daily / weekly / monthly / yearly) ---
  function setGranularity(view) {
    if (!view) return;

    let gran = view;
    if (gran === 'day')   gran = 'daily';
    if (gran === 'week')  gran = 'weekly';
    if (gran === 'month') gran = 'monthly';
    if (gran === 'year')  gran = 'yearly';

    if (gran === st.granularity) return;
    st.granularity = gran;

    viewButtons.forEach(btn => {
      const v = btn.dataset.view;
      const active = (v === view);
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });

    render();
  }

  // --- típus váltása (Line / Bar) ---
  function toggleType() {
    st.chartType = st.chartType === 'bar' ? 'line' : 'bar';
    if (typeToggle) {
      typeToggle.textContent = st.chartType === 'bar' ? 'Bar' : 'Line';
    }
    render();
  }

  // --- események bekötése ---
  viewButtons.forEach(btn => {
    btn.addEventListener('click', ev => {
      ev.preventDefault();
      const v = btn.dataset.view; // day / week / month / year
      setGranularity(v);
    });
  });

  if (typeToggle) {
    typeToggle.addEventListener('click', ev => {
      ev.preventDefault();
      toggleType();
    });
  }

  // --- kezdeti granularity az aktív gombból ---
  (function initGran() {
    const active = root.querySelector('.view-btn.is-active[data-view]');
    const view = active ? active.dataset.view : 'month';
    setGranularity(view);
  })();

  // --- kilépéskor destroy ---
  window.addEventListener('beforeunload', () => {
    try {
      if (chart && typeof chart.destroy === 'function') chart.destroy();
      if (window.Chart && typeof Chart.getChart === 'function') {
        const existing = Chart.getChart(canvas) || Chart.getChart(canvas.id);
        if (existing && existing !== chart && typeof existing.destroy === 'function') {
          existing.destroy();
        }
      }
    } catch (e) {
      console.warn('[trend_unified] destroy hiba:', e);
    }
  });
})();
