<?php
/** Trend (unified) – 2025.11.10 FINAL – CLEANED
 * Egységesített CO₂ trend panel
 * - explicit évválasztók
 * - Daily / Weekly / Monthly nézetek
 * - Yearly nézet REVOKED (eltávolítva)
 */

if (!function_exists('h')) {
  function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
  }
}

// Év + fél-nyitott tartomány
$selYear   = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$startYear = 2025;
$curYear   = (int)date('Y');

$from = sprintf('%04d-01-01', $selYear);
$to   = sprintf('%04d-01-01', $selYear + 1);
?>
<section class="card section" id="trend-unified-card">
  <h3 style="margin:0 0 12px">Trend (unified)</h3>

  <!-- Eszköztár -->
  <div class="tabs" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-bottom:10px;">

    <!-- Év választók -->
    <?php for ($y = $startYear; $y <= $curYear; $y++): ?>
      <a class="chip js-year<?= ($selYear == $y ? ' is-active' : '') ?>"
         href="#"
         data-year="<?= h((string)$y) ?>"
         role="button"
         aria-pressed="<?= ($selYear == $y ? 'true' : 'false') ?>">
         <?= h((string)$y) ?>
      </a>
    <?php endfor; ?>

    <span style="flex:1 1 auto"></span>

    <!-- Granularity – Yearly gomb ELTÁVOLÍTVA -->
    <div class="group" role="tablist" aria-label="View" style="display:flex; gap:6px;">
      <button class="chip view-btn is-active" data-view="day" aria-selected="true">Daily</button>
      <button class="chip view-btn" data-view="week" aria-selected="false">Weekly</button>
      <button class="chip view-btn" data-view="month" aria-selected="false">Monthly</button>
    </div>

    <!-- Type toggle -->
    <button id="trendTypeToggle" class="chip" type="button">Line</button>
  </div>

  <!-- Chart -->
  <div class="chart-slot" style="min-height:300px; position:relative;">
    <canvas
      id="chartMain"
      data-from="<?= h($from) ?>"
      data-to="<?= h($to) ?>"></canvas>
    <div id="chartMainEmpty" style="
      position:absolute; inset:0; display:none;
      align-items:center; justify-content:center;
      color:#9aa4b2; font-size:14px;
      pointer-events:none;">No data for the selected period.</div>
  </div>
</section>

<?php
// Lokális API path
$scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), "/\\");
$apiPath   = $scriptDir . '/dashboard_api.php';
?>
<script>
(function ensureDashAPI(){
  if (!window.DASH_DATA_API)
    window.DASH_DATA_API = <?= json_encode($apiPath) ?>;

  // Yearly nézet is törölve innen is
  if (!window.DASH_TYPES)
    window.DASH_TYPES = { day:'day', week:'week', month:'month' };
})();
</script>
