<?php
// app/dashboard/modules/report/view.php
declare(strict_types=1);

/**
 * ESRS E1 – Export UI (i18n-kompatibilis)
 * - Minden felirat a t() fordítón megy át (esrs.* kulcsok)
 * - NINCS header() és NINCS require az export handlerre
 * - A letöltések külön HTTP-kérésben futnak: /public/report.php
 */

// Period paraméterek a queryből (opcionális)
$pf = isset($_GET['from']) ? substr((string)$_GET['from'], 0, 10) : '';
$pt = isset($_GET['to'])   ? substr((string)$_GET['to'],   0, 10) : '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pf)) $pf = '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pt)) $pt = '';

// Publikus export endpoint abszolút URL-je a /public alatt
$PUBLIC_BASE = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$exportUrl   = $PUBLIC_BASE . '/report.php';

// Helper a lekérdezős URL-hez
$exportHref = static function(string $action, string $from, string $to) use ($exportUrl): string {
  $qs = [
    'action'      => $action,
    'period_from' => $from,
    'period_to'   => $to,
  ];
  return $exportUrl . '?' . http_build_query($qs);
};
?>

<section class="card">
  <h2><?= t('esrs.export_title') ?></h2>

  <form class="form-inline" method="get" action="">
    <label>
      <?= t('esrs.period_from') ?>
      <input type="date" name="from" value="<?= htmlspecialchars($pf, ENT_QUOTES) ?>">
    </label>
    <label>
      <?= t('esrs.period_to') ?>
      <input type="date" name="to" value="<?= htmlspecialchars($pt, ENT_QUOTES) ?>">
    </label>
    <button type="submit"><?= t('esrs.apply') ?></button>
  </form>

  <div class="export-actions" style="margin-top:12px; display:flex; gap:8px; flex-wrap:wrap;">
    <a class="btn" href="<?= htmlspecialchars($exportHref('export_html',     $pf, $pt), ENT_QUOTES) ?>" target="_blank" rel="noopener">
      <?= t('esrs.download_html') ?>
    </a>
    <a class="btn" href="<?= htmlspecialchars($exportHref('export_esrs_pdf', $pf, $pt), ENT_QUOTES) ?>" target="_blank" rel="noopener">
      <?= t('esrs.download_pdf') ?>
    </a>
    <a class="btn" href="<?= htmlspecialchars($exportHref('export_esrs_csv', $pf, $pt), ENT_QUOTES) ?>" target="_blank" rel="noopener">
      <?= t('esrs.download_csv') ?>
    </a>
  </div>

  <p class="muted" style="margin-top:8px;">
    <?= t('esrs.hint_autoperiod') ?>
  </p>
</section>
