/* app/dashboard/assets/breakdown.js
 * Breakdown panel – unified chart (#chartMain) támogatással,
 * pontos dátumtartomány (data-from/to vagy inputok), CSV/PDF export.
 * A megjelenést a view.php határozza meg.
 */
/* eslint-disable no-console */
(function () {
  'use strict';

  // ===== Helpers =====
  const qs  = (s, r=document) => r.querySelector(s);
  const qsa = (s, r=document) => Array.from(r.querySelectorAll(s));

  const getActiveCanvas = () =>
      qs('#chartMain') ||
      qs('#trend')     ||
      qs('canvas[data-chart="main"]') || null;

  function getTrendChart(){
    try{
      if (window.Chart && typeof Chart.getChart === 'function') {
        return Chart.getChart('chartMain') || Chart.getChart('trend') || null;
      }
      return window.myTrendChart || window.trendChart || null;
    }catch(_){ return null; }
  }

  // ===== I18N (szövegek a view-ből) =====
  const I18N = (() => {
    const el = qs('#bd-i18n');
    if (!el) {
      return {
        loading      : 'Loading…',
        noData       : 'No data for the selected period.',
        missingRange : 'Date range missing.',
        errorPrefix  : 'Error: '
      };
    }
    const d = el.dataset || {};
    return {
      loading      : d.loading      || 'Loading…',
      noData       : d.noData       || 'No data for the selected period.',
      missingRange : d.missingRange || 'Date range missing.',
      errorPrefix  : d.errorPrefix  || 'Error: '
    };
  })();

  // === aktuális dashboard tartomány (pl. datepicker vagy data-from/to) ===
  function currentPeriod(){
    const cv = getActiveCanvas();
    const df = cv?.getAttribute?.('data-from');
    const dt = cv?.getAttribute?.('data-to');
    if (df && dt) return { from: df, to: dt };

    const a = qs('#periodFrom'), b = qs('#periodTo');
    const from = a?.value ? String(a.value) : '';
    const to   = b?.value ? String(b.value) : '';
    if (from && to) return { from, to };

    const L = Array.isArray(window.DASH_LABELS_ISO) ? window.DASH_LABELS_ISO
            : (Array.isArray(window.DASH_LABELS) ? window.DASH_LABELS : []);
    if (L.length) return { from: String(L[0]), to: String(L[L.length-1]) };

    return { from:'', to:'' };
  }

  function escapeHtml(s){
    return String(s).replace(/[&<>"']/g, m => ({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    }[m]));
  }

  // ===== Dátum / granularitás segéd =====
  function detectGranularity(chart){
    const unit = chart?.options?.scales?.x?.time?.unit || '';
    if (unit === 'day')   return 'daily';
    if (unit === 'week')  return 'weekly';
    if (unit === 'month') return 'monthly';
    if (unit === 'year')  return 'yearly';

    if (typeof window.DASH_GRANULARITY === 'string' && window.DASH_GRANULARITY) {
      return window.DASH_GRANULARITY;
    }
    return 'monthly';
  }

  function addStepISO(fromISO, gran){
    const lux = window.luxon && window.luxon.DateTime ? window.luxon.DateTime : null;
    if (lux) {
      let dt = lux.fromISO(String(fromISO || ''), { zone: 'utc' });
      if (!dt.isValid) return fromISO;
      switch (gran) {
        case 'daily':     dt = dt.plus({ days: 1 });   break;
        case 'weekly':    dt = dt.plus({ weeks: 1 });  break;
        case 'yearly':    dt = dt.plus({ years: 1 });  break;
        case 'month_cum':
        case 'monthly':
        default:          dt = dt.plus({ months: 1 }); break;
      }
      return dt.toISODate();
    }
    // egyszerű Date fallback
    const d = new Date(fromISO);
    if (Number.isNaN(+d)) return fromISO;
    switch (gran) {
      case 'daily':   d.setDate(d.getDate()+1);              break;
      case 'weekly':  d.setDate(d.getDate()+7);              break;
      case 'yearly':  d.setFullYear(d.getFullYear()+1);      break;
      case 'month_cum':
      case 'monthly':
      default:        d.setMonth(d.getMonth()+1);            break;
    }
    return d.toISOString().slice(0,10);
  }

  // Kattintott gyertya → {from,to}
  function bucketPeriodFromChart(chart, index){
    if (!chart || typeof index !== 'number') return null;
    const labelsISO =
      (Array.isArray(window.DASH_LABELS_ISO) && window.DASH_LABELS_ISO.length === chart.data.labels.length)
        ? window.DASH_LABELS_ISO
        : (chart.data.labels || []);
    const from = labelsISO[index] ? String(labelsISO[index]) : null;
    if (!from) return null;
    const gran = detectGranularity(chart);
    const to   = addStepISO(from, gran);
    return { from, to };
  }

  // ===== API =====
  function apiBase(){
    if (typeof window.__getAPICandidates === 'function') {
      const c = window.__getAPICandidates('dashboard_api.php');
      if (c && c.length) return c[0];
    }
    return 'dashboard_api.php';
  }

  async function fetchBreakdown(fromISO, toISO){
    const url  = apiBase();
    const body = new URLSearchParams();
    body.set('action','breakdown');
    body.set('from',fromISO);
    body.set('to',toISO);

    const res  = await fetch(url, {
      method:'POST',
      headers: {
        'Accept':'application/json',
        'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'
      },
      credentials:'same-origin',
      body
    });

    const text = await res.text();
    let data = null; try{ data = JSON.parse(text); }catch(_){}
    if (!res.ok) throw new Error('HTTP '+res.status + (data?.error?(': '+data.error):''));
    return Array.isArray(data?.rows) ? data.rows : [];
  }

  // ===== Panel (view.php markupjára építve) =====
  function showPanel(){
    const panel = qs('#breakdownPanel');
    if (!panel) return;
    panel.style.display = 'block'; // csak láthatóvá tesszük, a "fül" kezeli a collapsed-et
  }

  function collapsePanel(){
    const panel = qs('#breakdownPanel');
    if (!panel) return;
    panel.classList.add('bd-collapsed');
  }

  function expandPanel(){
    const panel = qs('#breakdownPanel');
    if (!panel) return;
    panel.classList.remove('bd-collapsed');
  }

  function togglePanel(){
    const panel = qs('#breakdownPanel');
    if (!panel) return;
    panel.classList.toggle('bd-collapsed');
  }

  function setLoading(on){
    const sp = qs('#bdSpinner');
    if (!sp) return;
    if (on) {
      sp.hidden = false;
      sp.setAttribute('aria-hidden','false');
    } else {
      sp.hidden = true;
      sp.setAttribute('aria-hidden','true');
    }
  }

  function updateRangeLabel(fromISO, toISO){
    const panel = qs('#breakdownPanel');
    if (!panel) return;
    const rangeEl = qs('#bdRange', panel);
    if (!rangeEl) return;

    if (fromISO && toISO) {
      rangeEl.textContent = `${fromISO} → ${toISO}`;
    } else {
      rangeEl.textContent = '';
    }
  }

  function openPanel(fromISO, toISO, innerHTML, resetBase){
    const panel = qs('#breakdownPanel');
    if (!panel) return;

    showPanel();

    if (resetBase) {
      panel.setAttribute('data-base-from', fromISO || '');
      panel.setAttribute('data-base-to',   toISO   || '');
    }

    panel.setAttribute('data-from', fromISO || '');
    panel.setAttribute('data-to',   toISO   || '');
    panel.removeAttribute('data-sel-from');
    panel.removeAttribute('data-sel-to');

    updateRangeLabel(fromISO, toISO);

    const wrap = qs('#breakdownTableWrap', panel);
    if (wrap && typeof innerHTML === 'string') {
      wrap.innerHTML = innerHTML;
    }
  }

  function renderTable(rows){
    const panel = qs('#breakdownPanel');
    if (!panel) return;
    const wrap = qs('#breakdownTableWrap', panel);
    if (!wrap) return;

    if (!Array.isArray(rows) || !rows.length) {
      wrap.innerHTML = `<div class="bd-empty">${escapeHtml(I18N.noData)}</div>`;
      return;
    }

    const cols = Object.keys(rows[0]);
    let html = '<table class="bd-table"><thead><tr>';
    cols.forEach(c => { html += `<th>${escapeHtml(c)}</th>`; });
    html += '</tr></thead><tbody>';
    rows.forEach((r) => {
      html += '<tr>';
      cols.forEach(c => {
        const val = r[c] == null ? '' : r[c];
        html += `<td>${escapeHtml(val)}</td>`;
      });
      html += '</tr>';
    });
    html += '</tbody></table>';
    wrap.innerHTML = html;

    // ===== sor-kattintás: csak KIJELÖLÉS exporthoz (nem töltünk újra) =====
    const headCells     = qsa('thead th', wrap);
    const firstColName  = headCells.length ? headCells[0].textContent.trim().toLowerCase() : '';
    const granGuess =
      firstColName.includes('day')  || firstColName.includes('date') ? 'daily'  :
      firstColName.includes('week')                                ? 'weekly' :
      firstColName.includes('year')                                ? 'yearly' :
                                                                      'monthly';

    const rowEls = qsa('tbody tr', wrap);
    rowEls.forEach((tr) => {
      tr.addEventListener('click', () => {
        // aktív sor kiemelése
        rowEls.forEach(r => r.classList.remove('bd-row-active'));
        tr.classList.add('bd-row-active');

        const firstCell = tr.querySelector('td');
        if (!firstCell) return;
        const key = firstCell.textContent.trim();
        if (!key) return;

        const selFrom = key;
        const selTo   = addStepISO(key, granGuess);

        panel.setAttribute('data-sel-from', selFrom);
        panel.setAttribute('data-sel-to',   selTo);

        updateRangeLabel(selFrom, selTo);
      }, { passive:true });
    });
  }

  // ===== CSV / PDF EXPORT – KÜLÖN PHP ENDPOINTRA =====
  function doExport(fmt){
    const panel = qs('#breakdownPanel');
    if (!panel) return;

    const allChk  = qs('#bdExportAll');
    const wantAll = !!(allChk && allChk.checked);

    let fromISO = '';
    let toISO   = '';

    if (wantAll) {
      const period = currentPeriod();
      fromISO = period.from;
      toISO   = period.to;
    } else {
      const selFrom  = panel.getAttribute('data-sel-from') || '';
      const selTo    = panel.getAttribute('data-sel-to')   || '';
      const baseFrom = panel.getAttribute('data-from')     || '';
      const baseTo   = panel.getAttribute('data-to')       || '';
      fromISO = selFrom || baseFrom;
      toISO   = selTo   || baseTo;
    }

    if (!fromISO || !toISO) return;

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'dashboard_export.php';   // KÜLÖN export endpoint
    form.target = '_blank';

    const add = (k,v)=>{
      const i = document.createElement('input');
      i.type  = 'hidden';
      i.name  = k;
      i.value = v;
      form.appendChild(i);
    };

    add('format', String(fmt || 'csv'));
    add('from', fromISO);
    add('to',   toISO);
    add('lang', 'en,de');

    document.body.appendChild(form);
    form.submit();
    setTimeout(() => form.remove(), 800);
  }

  function initPanelExports(){
    const panel = qs('#breakdownPanel');
    if (!panel || panel.__bdExportsInit) return;
    panel.__bdExportsInit = true;

    qsa('[data-bd-export]', panel).forEach(btn => {
      btn.addEventListener('click', (ev) => {
        ev.preventDefault();
        const fmt = btn.getAttribute('data-bd-export') || 'csv';
        doExport(fmt);
      });
    });
  }

  function initPanelToggle(){
    const panel  = qs('#breakdownPanel');
    const toggle = qs('#bdToggle');
    if (!panel || !toggle || panel.__bdToggleInit) return;
    panel.__bdToggleInit = true;

    toggle.addEventListener('click', (e) => {
      e.preventDefault();
      togglePanel();
    });
  }

  // ===== Hook a chartra és a vászonra =====
  function hook(){
    initPanelExports();
    initPanelToggle();

    const chart  = getTrendChart();
    const canvas = getActiveCanvas();

    // Chart.js onClick – gyertyára kattintás → panel tartalom frissítés
    if (chart && !chart.__bdHooked) {
      const orig = chart.options?.onClick;
      chart.options = chart.options || {};
      chart.options.onClick = function(evt, elems){
        try { if (typeof orig === 'function') orig.call(this, evt, elems); } catch(_){}

        let range = currentPeriod();
        if (Array.isArray(elems) && elems.length) {
          const idx    = elems[0].index;
          const bucket = bucketPeriodFromChart(chart, idx);
          if (bucket && bucket.from && bucket.to) {
            range = bucket;
          }
        }

        const { from, to } = range;
        if (!from || !to) {
          openPanel(from, to, `<div class="bd-empty">${escapeHtml(I18N.missingRange)}</div>`, true);
          return;
        }

        openPanel(from, to, `<div class="bd-empty">${escapeHtml(I18N.loading)}</div>`, true);
        setLoading(true);
        fetchBreakdown(from, to)
          .then(renderTable)
          .catch(err => {
            openPanel(
              from,
              to,
              `<div class="bd-empty bd-error">${escapeHtml(I18N.errorPrefix)}${escapeHtml(err.message || String(err))}</div>`,
              true
            );
          })
          .finally(() => setLoading(false));
      };
      chart.__bdHooked = true;
    }

    // fallback: ha nincs chart példány, de van canvas
    if (canvas && !canvas.__bdHooked) {
      canvas.addEventListener('click', () => {
        const { from, to } = currentPeriod();

        if (!from || !to) {
          openPanel(from, to, `<div class="bd-empty">${escapeHtml(I18N.missingRange)}</div>`, true);
          return;
        }

        openPanel(from, to, `<div class="bd-empty">${escapeHtml(I18N.loading)}</div>`, true);
        setLoading(true);
        fetchBreakdown(from, to)
          .then(renderTable)
          .catch(err => {
            openPanel(
              from,
              to,
              `<div class="bd-empty bd-error">${escapeHtml(I18N.errorPrefix)}${escapeHtml(err.message || String(err))}</div>`,
              true
            );
          })
          .finally(() => setLoading(false));
      }, { passive:true });
      canvas.__bdHooked = true;
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', hook);
  } else {
    hook();
  }
})();
