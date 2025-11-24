<?php
// app/dashboard/report.php
declare(strict_types=1);

/*
 * ESRS E1 Export (HTML / CSV / PDF)
 * - Biztonságos, best-effort lekérdezések
 * - Kettős üzem: önálló endpoint ÉS modul-handler
 *
 * Használat 1 (önálló endpoint):
 *   public/report.php -> require_once __DIR__ . '/../app/dashboard/report.php';
 *   URL: /public/report.php?action=export_html&period_from=YYYY-MM-DD&period_to=YYYY-MM-DD
 *
 * Használat 2 (modul):
 *   module_handle($action, $db, $userId, $orgId, $_POST, $_FILES);
 */

// NINCS BASE_PATH define itt! A bootstrap úgyis beállítja.
require_once dirname(__DIR__) . '/bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}


/* ---------------------------- helpers ---------------------------- */

function dbh(): PDO { return db(); }

function qcol(string $sql, array $p = [], $default = null) {
    try {
        $st = dbh()->prepare($sql);
        $st->execute($p);
        $v = $st->fetchColumn();
        return ($v === false || $v === null) ? $default : $v;
    } catch (\Throwable $e) { return $default; }
}

function qall(string $sql, array $p = []): array {
    try {
        $st = dbh()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (\Throwable $e) { return []; }
}

function num($v, int $dec = 2): string { return number_format((float)$v, $dec, '.', ' '); }

if (!function_exists('t')) {
    function t(string $k): string {
        static $map = [
            'title'           => 'ESRS E1 – Üvegházhatású gázok jelentés',
            'summary'         => 'Összefoglaló',
            'period'          => 'Jelentési időszak',
            'generated_at'    => 'Generálás ideje',
            'org'             => 'Szervezet',
            'total'           => 'Összes CO₂e',
            'scope_breakdown' => 'Scope bontás',
            'intensity'       => 'Intenzitási mutatók',
            'kg_per_revenue'  => 'kgCO₂e / árbevétel',
            'kg_per_m2'       => 'kgCO₂e / m²',
            'kg_per_unit'     => 'kgCO₂e / termék',
            'efs'             => 'Emissziós faktor források',
            'data_lineage'    => 'Adat-eredet és módosítási napló',
            'na'              => 'N/A',
            'S1'              => 'Scope 1 (közvetlen)',
            'S2'              => 'Scope 2 (vásárolt energia)',
            'S3'              => 'Scope 3 (egyéb közvetett)',
        ];
        return $map[$k] ?? $k;
    }
}

/* ---------------------------- domain logic ---------------------------- */

function sanitize_date(?string $s): string {
    $s = substr((string)$s, 0, 10);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : '';
}

function detect_period(int $orgId, string $fromReq, string $toReq): array {
    $from = sanitize_date($fromReq);
    $to   = sanitize_date($toReq);

    if ($from === '' || $to === '') {
        $min = qcol("SELECT MIN(date) FROM emissions_calc WHERE org_id=:o", [':o'=>$orgId]);
        $max = qcol("SELECT MAX(date) FROM emissions_calc WHERE org_id=:o", [':o'=>$orgId]);
        if ($min && $from === '') $from = (string)$min;
        if ($max && $to   === '') $to   = (string)$max;
    }
    if ($from === '' || $to === '') {
        $min = qcol("SELECT MIN(day) FROM activity_expanded_days WHERE org_id=:o", [':o'=>$orgId]);
        $max = qcol("SELECT MAX(day) FROM activity_expanded_days WHERE org_id=:o", [':o'=>$orgId]);
        if ($min && $from === '') $from = (string)$min;
        if ($max && $to   === '') $to   = (string)$max;
    }
    if ($from === '' || $to === '') {
        $y = (int)date('Y'); $from = "$y-01-01"; $to = "$y-12-31";
    }
    return [$from, $to];
}

function collect_totals(int $orgId, string $from, string $to): array {
    $S1 = (float)(qcol("SELECT COALESCE(SUM(kgco2e),0) FROM emissions_calc WHERE org_id=:o AND scope='S1' AND date BETWEEN :f AND :t",
        [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0));
    $S2 = (float)(qcol("SELECT COALESCE(SUM(kgco2e),0) FROM emissions_calc WHERE org_id=:o AND scope='S2' AND date BETWEEN :f AND :t",
        [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0));
    $S3 = (float)(qcol("SELECT COALESCE(SUM(kgco2e),0) FROM emissions_calc WHERE org_id=:o AND scope='S3' AND date BETWEEN :f AND :t",
        [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0));
    $total = $S1 + $S2 + $S3;

    // fallback activity_expanded_days, ha emissions_calc üres
    if ($total <= 0.0) {
        $S1 = (float)(qcol("SELECT COALESCE(SUM(kgco2e_prorated),0) FROM activity_expanded_days WHERE org_id=:o AND scope='S1' AND day BETWEEN :f AND :t",
            [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0));
        $S2 = (float)(qcol("SELECT COALESCE(SUM(kgco2e_prorated),0) FROM activity_expanded_days WHERE org_id=:o AND scope='S2' AND day BETWEEN :f AND :t",
            [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0));
        $S3 = (float)(qcol("SELECT COALESCE(SUM(kgco2e_prorated),0) FROM activity_expanded_days WHERE org_id=:o AND scope='S3' AND day BETWEEN :f AND :t",
            [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0));
        $total = $S1 + $S2 + $S3;
    }

    return ['total_kg'=>$total, 'by_scope'=>['S1'=>$S1,'S2'=>$S2,'S3'=>$S3]];
}

function collect_intensities(int $orgId, string $from, string $to, float $totalKg): array {
    $rev   = (float)qcol("SELECT COALESCE(SUM(revenue_eur),0) FROM org_kpis WHERE org_id=:o AND period_from>=:f AND period_to<=:t",
             [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0);
    if ($rev <= 0.0) {
        $rev = (float)qcol("SELECT COALESCE(SUM(revenue_eur),0) FROM org_metrics WHERE org_id=:o AND date BETWEEN :f AND :t",
               [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0);
    }

    $area  = (float)qcol("SELECT COALESCE(MAX(area_m2),0) FROM org_kpis WHERE org_id=:o AND period_from>=:f AND period_to<=:t",
             [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0);
    if ($area <= 0.0) {
        $area = (float)qcol("SELECT COALESCE(MAX(area_m2),0) FROM org_metrics WHERE org_id=:o AND date BETWEEN :f AND :t",
                [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0);
    }

    $units = (float)qcol("SELECT COALESCE(SUM(product_units),0) FROM org_kpis WHERE org_id=:o AND period_from>=:f AND period_to<=:t",
             [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0);
    if ($units <= 0.0) {
        $units = (float)qcol("SELECT COALESCE(SUM(product_units),0) FROM org_metrics WHERE org_id=:o AND date BETWEEN :f AND :t",
                 [':o'=>$orgId, ':f'=>$from, ':t'=>$to], 0.0);
    }

    return [
        'revenue_eur'    => $rev,
        'area_m2'        => $area,
        'units'          => $units,
        'kg_per_revenue' => ($rev   > 0.0) ? $totalKg / $rev   : null,
        'kg_per_m2'      => ($area  > 0.0) ? $totalKg / $area  : null,
        'kg_per_unit'    => ($units > 0.0) ? $totalKg / $units : null,
    ];
}

function collect_ef_sources(int $orgId, string $from, string $to): array {
    return qall(
        "SELECT name, publisher, version, valid_from, valid_to, url
           FROM ef_sources
          WHERE (org_id=:o OR org_id IS NULL)
            AND ( (valid_from IS NULL OR valid_from<=:to)
              AND  (valid_to   IS NULL OR valid_to>=:from) )",
        [':o'=>$orgId, ':from'=>$from, ':to'=>$to]
    );
}

function collect_lineage(int $orgId, string $from, string $to): array {
    $last = qcol("SELECT MAX(updated_at) FROM activity_data WHERE org_id=:o", [':o'=>$orgId]);
    if (!$last) $last = qcol("SELECT MAX(updated_at) FROM activity_expanded_days WHERE org_id=:o", [':o'=>$orgId]);
    $audit = qall(
        "SELECT actor, action, created_at
           FROM audit_log
          WHERE org_id=:o AND created_at BETWEEN :f AND :t
          ORDER BY created_at DESC
          LIMIT 10",
        [':o'=>$orgId, ':f'=>$from . ' 00:00:00', ':t'=>$to . ' 23:59:59']
    );
    return ['last_modified'=>$last ?: null, 'audit'=>$audit];
}

/* ---------------------------- renderers ---------------------------- */

function render_html(array $ctx): string {
    $S   = $ctx['summary'];
    $INT = $ctx['intensity'];
    $EFS = $ctx['efs'];
    $LIN = $ctx['lineage'];

    $fmt = fn($v,$d=2)=> num($v,$d);
    $na  = t('na');

    ob_start(); ?>
<!DOCTYPE html>
<html lang="hu">
<head>
  <meta charset="utf-8">
  <title><?= htmlspecialchars(t('title')) ?></title>
  <style>
    @page { margin: 20mm; }
    body { font-family: Arial, Helvetica, sans-serif; line-height: 1.5; color: #111; }
    h1,h2 { margin: 0 0 8px; }
    h1 { font-size: 20px; } h2 { font-size: 16px; margin-top: 18px; }
    .muted { color:#666; } .kpi { font-size:24px; font-weight:600; }
    table { border-collapse: collapse; width:100%; margin-top:8px; }
    th,td { border:1px solid #ddd; padding:6px 8px; text-align:left; }
    th { background:#f7f7f7; } .chip { display:inline-block; padding:3px 8px; border:1px solid #ddd; border-radius:999px; margin-right:6px; font-size:12px; }
    .pagebreak { page-break-before: always; }
  </style>
</head>
<body>
  <h1><?= htmlspecialchars(t('title')) ?></h1>
  <p><strong><?= htmlspecialchars(t('org')) ?>:</strong> <?= htmlspecialchars((string)$ctx['org']) ?></p>
  <p><strong><?= htmlspecialchars(t('period')) ?>:</strong> <?= htmlspecialchars((string)$ctx['periodFrom']) ?> → <?= htmlspecialchars((string)$ctx['periodTo']) ?></p>
  <p class="muted"><?= htmlspecialchars(t('generated_at')) ?>: <?= htmlspecialchars((string)$ctx['generatedAt']) ?></p>

  <h2><?= htmlspecialchars(t('summary')) ?></h2>
  <table><tbody>
    <tr><td style="width:40%"><?= htmlspecialchars(t('total')) ?></td><td class="kpi"><?= $fmt($S['total_kg']) ?> <span class="muted">kgCO₂e</span></td></tr>
    <tr><td><?= htmlspecialchars(t('scope_breakdown')) ?></td><td>
      <span class="chip"><?= t('S1') ?>: <?= $fmt($S['by_scope']['S1']) ?> kg</span>
      <span class="chip"><?= t('S2') ?>: <?= $fmt($S['by_scope']['S2']) ?> kg</span>
      <span class="chip"><?= t('S3') ?>: <?= $fmt($S['by_scope']['S3']) ?> kg</span>
    </td></tr>
  </tbody></table>

  <h2><?= htmlspecialchars(t('intensity')) ?></h2>
  <table>
    <thead><tr><th><?= t('value') ?></th><th><?= t('unit') ?></th><th>Megjegyzés</th></tr></thead>
    <tbody>
      <tr><td><?= ($INT['kg_per_revenue'] !== null) ? $fmt($INT['kg_per_revenue'],6) : $na ?></td><td>kg / EUR</td><td>Árbevétel: <?= $fmt($INT['revenue_eur']) ?> EUR</td></tr>
      <tr><td><?= ($INT['kg_per_m2'] !== null) ? $fmt($INT['kg_per_m2'],6) : $na ?></td><td>kg / m²</td><td>Alapterület: <?= $fmt($INT['area_m2']) ?> m²</td></tr>
      <tr><td><?= ($INT['kg_per_unit'] !== null) ? $fmt($INT['kg_per_unit'],6) : $na ?></td><td>kg / termék</td><td>Termékszám: <?= $fmt($INT['units']) ?> db</td></tr>
    </tbody>
  </table>

  <div class="pagebreak"></div>

  <h2><?= htmlspecialchars(t('efs')) ?></h2>
  <?php if (!empty($EFS)): ?>
    <table><thead><tr><th>Név</th><th>Kiadó</th><th>Verzió</th><th>Érvényesség</th><th>Hivatkozás</th></tr></thead><tbody>
      <?php foreach ($EFS as $r): ?>
        <tr>
          <td><?= htmlspecialchars((string)($r['name'] ?? '')) ?></td>
          <td><?= htmlspecialchars((string)($r['publisher'] ?? '')) ?></td>
          <td><?= htmlspecialchars((string)($r['version'] ?? '')) ?></td>
          <td><?= htmlspecialchars((string)($r['valid_from'] ?? '')) ?> – <?= htmlspecialchars((string)($r['valid_to'] ?? '')) ?></td>
          <td><?= htmlspecialchars((string)($r['url'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody></table>
  <?php else: ?>
    <p class="muted">Nincs rögzített EF forrás ebben az időszakban.</p>
  <?php endif; ?>

  <h2><?= htmlspecialchars(t('data_lineage')) ?></h2>
  <p>Utolsó módosítás: <strong><?= htmlspecialchars((string)($LIN['last_modified'] ?? t('na'))) ?></strong></p>
  <?php if (!empty($LIN['audit'])): ?>
    <table><thead><tr><th>Időpont</th><th>Aktor</th><th>Esemény</th></tr></thead><tbody>
      <?php foreach ($LIN['audit'] as $a): ?>
        <tr><td><?= htmlspecialchars((string)($a['created_at'] ?? '')) ?></td><td><?= htmlspecialchars((string)($a['actor'] ?? '')) ?></td><td><?= htmlspecialchars((string)($a['action'] ?? '')) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
  <?php else: ?>
    <p class="muted">Nincs audit esemény a megadott időszakban.</p>
  <?php endif; ?>
</body>
</html>
<?php
    return (string)ob_get_clean();
}

/* ---------------------------- streamers ---------------------------- */

function stream_csv(array $ctx): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="esrs_e1_report.csv"');
    $out = fopen('php://output', 'w');

    $S   = $ctx['summary'];
    $INT = $ctx['intensity'];
    $EFS = $ctx['efs'];
    $LIN = $ctx['lineage'];

    fputcsv($out, ['Report', t('title')]);
    fputcsv($out, ['Org', (string)$ctx['org']]);
    fputcsv($out, ['Period', $ctx['periodFrom'] . ' -> ' . $ctx['periodTo']]);
    fputcsv($out, ['Generated At', (string)$ctx['generatedAt']]);
    fputcsv($out, []);

    fputcsv($out, ['Section', t('summary')]);
    fputcsv($out, ['Metric','Value','Unit']);
    fputcsv($out, [t('total'), num($S['total_kg']), 'kgCO2e']);
    fputcsv($out, [t('S1'),   num($S['by_scope']['S1']), 'kgCO2e']);
    fputcsv($out, [t('S2'),   num($S['by_scope']['S2']), 'kgCO2e']);
    fputcsv($out, [t('S3'),   num($S['by_scope']['S3']), 'kgCO2e']);
    fputcsv($out, []);

    fputcsv($out, ['Section', t('intensity')]);
    fputcsv($out, ['Metric','Value','Unit']);
    fputcsv($out, [t('kg_per_revenue'), $INT['kg_per_revenue']!==null ? num($INT['kg_per_revenue'],6) : t('na'), 'kg/EUR']);
    fputcsv($out, [t('kg_per_m2'),      $INT['kg_per_m2']!==null      ? num($INT['kg_per_m2'],6)      : t('na'), 'kg/m2']);
    fputcsv($out, [t('kg_per_unit'),    $INT['kg_per_unit']!==null    ? num($INT['kg_per_unit'],6)    : t('na'), 'kg/unit']);
    fputcsv($out, ['Revenue (EUR)', num($INT['revenue_eur'])]);
    fputcsv($out, ['Area (m2)',      num($INT['area_m2'])]);
    fputcsv($out, ['Units (pcs)',    num($INT['units'])]);
    fputcsv($out, []);

    fputcsv($out, ['Section', t('efs')]);
    fputcsv($out, ['Name','Publisher','Version','Valid From','Valid To','URL']);
    foreach ($EFS as $r) {
        fputcsv($out, [
            (string)($r['name'] ?? ''), (string)($r['publisher'] ?? ''), (string)($r['version'] ?? ''),
            (string)($r['valid_from'] ?? ''), (string)($r['valid_to'] ?? ''), (string)($r['url'] ?? '')
        ]);
    }
    fputcsv($out, []);

    fputcsv($out, ['Section', t('data_lineage')]);
    fputcsv($out, ['Last Modified', (string)($LIN['last_modified'] ?? t('na'))]);
    fputcsv($out, ['Created At','Actor','Action']);
    foreach ($LIN['audit'] as $a) {
        fputcsv($out, [(string)($a['created_at'] ?? ''), (string)($a['actor'] ?? ''), (string)($a['action'] ?? '')]);
    }

    fclose($out);
    exit;
}

function stream_pdf(string $html): void {
    if (!class_exists('\\Dompdf\\Dompdf')) {
        header('Content-Type: text/plain; charset=utf-8', true, 409);
        echo "composer require dompdf/dompdf";
        exit;
    }
    $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled'=>false]);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    $dompdf->stream('esrs_e1_report.pdf', ['Attachment'=>true]);
    exit;
}

/* ---------------------------- dispatcher core ---------------------------- */

function build_ctx(int $orgId, string $from, string $to): array {
    $orgName    = (string)($_SESSION['org']['name'] ?? (defined('SITE_NAME') ? SITE_NAME : 'Szervezet'));
    $generated  = date('Y-m-d H:i:s');
    $summary    = collect_totals($orgId, $from, $to);
    $intensity  = collect_intensities($orgId, $from, $to, (float)$summary['total_kg']);
    $efs        = collect_ef_sources($orgId, $from, $to);
    $lineage    = collect_lineage($orgId, $from, $to);
    return [
        'org'        => $orgName,
        'orgId'      => $orgId,
        'periodFrom' => $from,
        'periodTo'   => $to,
        'generatedAt'=> $generated,
        'summary'    => $summary,
        'intensity'  => $intensity,
        'efs'        => $efs,
        'lineage'    => $lineage,
    ];
}

function handle_export_action(string $action, array $ctx): void {
    if ($action === 'export_html') {
        $html = render_html($ctx);
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: attachment; filename="esrs_e1_report.html"');
        echo $html; exit;
    }
    if ($action === 'export_esrs_csv') {
        stream_csv($ctx); // exit-et hív
    }
    if ($action === 'export_esrs_pdf') {
        $html = render_html($ctx);
        stream_pdf($html); // exit-et hív
    }
    // Ismeretlen action – kulturált hiba
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Unknown ESRS action';
    exit;
}

/* ---------------------------- modul-handler API ---------------------------- */
/**
 * Modulból hívható egységes handler.
 * FIGYELEM: csak akkor hívd, ha NINCS még HTML kimenet!
 */
function module_handle(string $action, $db, int $userId, int $orgId, array $post, array $files): void {
    if (!in_array($action, ['export_html','export_esrs_csv','export_esrs_pdf'], true)) return;

    [$from, $to] = detect_period($orgId, (string)($post['period_from'] ?? ''), (string)($post['period_to'] ?? ''));
    $ctx = build_ctx($orgId, $from, $to);
    handle_export_action($action, $ctx);
}

/* ---------------------------- önálló endpoint mód ---------------------------- */

if (php_sapi_name() !== 'cli') {
    // Akkor lép működésbe, ha közvetlenül hívják (pl. public/report.php behúzza ezt a fájlt)
    $action = (string)($_REQUEST['action'] ?? '');
    if ($action !== '') {
        $orgId = (int)($_SESSION['org']['id'] ?? $_SESSION['user']['org_id'] ?? 1);
        [$from, $to] = detect_period($orgId, (string)($_REQUEST['period_from'] ?? ''), (string)($_REQUEST['period_to'] ?? ''));
        $ctx = build_ctx($orgId, $from, $to);
        handle_export_action($action, $ctx);
    }
}
// Ha nincs action és include-olva lett, akkor csendben visszatér (nincs kimenet).
