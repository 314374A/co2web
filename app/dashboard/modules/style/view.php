<?php
// app/dashboard/modules/style/view.php

// Kiszámoljuk a gyökér URL-t, hogy minden asset jó helyről jöjjön
$PUBLIC_BASE = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\'); // /co2web/public
$ROOT_BASE   = preg_replace('#/public$#','',$PUBLIC_BASE);          // /co2web
$TREND_JS    = $ROOT_BASE . '/app/dashboard/assets/trend_unified.js';
?>
<link rel="stylesheet" href="<?= $ROOT_BASE ?>/app/dashboard/assets/styles.css">

<!-- Flatpickr -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr" defer></script>

<script>
// Backendből jövő sorozatok (biztonságos defaultokkal)
window.DASH_LABELS     = <?= $ctx['labelsJson']     ?? '[]' ?>;
window.DASH_SERIES     = <?= $ctx['seriesJson']     ?? '[]' ?>;
window.DASH_LABELS_ISO = <?= $ctx['labelsIsoJson']  ?? '[]' ?>;

(function () {
  const toNum = (v) => {
    if (typeof v === 'number') return v;
    let s = String(v ?? '').replace(/\u00A0/g, '').replace(/\s+/g, '');
    s = s.replace(/[^\d,\.\-]/g, '');
    if (s.includes(',') && !s.includes('.')) s = s.replace(',', '.');
    const n = Number(s);
    return Number.isFinite(n) ? n : 0;
  };
  const iso = Array.isArray(window.DASH_LABELS_ISO) ? window.DASH_LABELS_ISO : [];
  const ser = Array.isArray(window.DASH_SERIES)     ? window.DASH_SERIES     : [];
  window.DASH_POINTS = (iso.length === ser.length)
    ? iso.map((d, i) => ({ x: String(d), y: toNum(ser[i]) }))
    : [];
})();

window.DASH_YLABEL = <?= json_encode(t('chart.y')) ?>;
window.DASH_API    = '<?= $PUBLIC_BASE ?>/dashboard_api.php';
window.DASH_CSRF   = <?= json_encode($ctx['CSRF_DASH'] ?? '') ?>;
// trend js útvonal JS-globálban (ha valamelyik oldal itt akarja betölteni)
window.TREND_JS_URL = <?= json_encode($TREND_JS, JSON_UNESCAPED_SLASHES) ?>;
</script>

<!-- Szigorú sorrend: Chart -> Luxon -> adapter -> saját JS -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/luxon@3.4.4/build/global/luxon.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-luxon@1.3.1" defer></script>

<!-- Saját kód -->
<script src="<?= $ROOT_BASE ?>/app/dashboard/assets/scripts.js" defer></script>
