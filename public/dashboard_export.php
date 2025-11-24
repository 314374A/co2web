<?php
declare(strict_types=1);

/**
 * Dashboard breakdown export – CSV + PDF
 * KÜLÖN FÁJL, NEM JSON API.
 */

if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', true);
}
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

// Bootstrap
$bootstrap = __DIR__ . '/../app/bootstrap.php';
if (is_file($bootstrap)) {
    require_once $bootstrap;
}

// Fallback DB helper, ha bootstrap-ben nincs db()
if (!function_exists('db')) {
    function db(): object {
        static $pdo = null;
        if (!$pdo) {
            $dsn = 'mysql:host=127.0.0.1;port=3306;dbname=co2db;charset=utf8mb4';
            $pdo = new PDO($dsn, 'root', '', [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("SET time_zone = 'SYSTEM'");
            $pdo->exec("SET sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        }
        return new class($pdo) {
            private PDO $pdo;
            function __construct(PDO $pdo){ $this->pdo = $pdo; }
            function pdo(): PDO { return $this->pdo; }
        };
    }
}

/* ===== Helper függvények (kicsit másolat az API-ból) ===== */

function ex_is_date(string $s): bool {
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $s);
}
function ex_ensure_date_range(string $from, string $to): void {
    if (!ex_is_date($from) || !ex_is_date($to)) {
        http_response_code(400);
        echo "bad_date (YYYY-MM-DD expected)";
        exit;
    }
    if ($from >= $to) {
        http_response_code(400);
        echo "bad_range (from must be < to)";
        exit;
    }
    $df = new DateTime($from);
    $dt = new DateTime($to);
    $days = (int)$df->diff($dt)->format('%a');
    if ($days > 20000) {
        http_response_code(400);
        echo "range_too_long";
        exit;
    }
}

function ex_db_has_table(PDO $pdo, string $name): bool {
    $st = $pdo->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:n LIMIT 1");
    $st->execute([':n'=>$name]);
    return (bool)$st->fetchColumn();
}
function ex_db_has_view(PDO $pdo, string $name): bool {
    $st = $pdo->prepare("SELECT 1 FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:n LIMIT 1");
    $st->execute([':n'=>$name]);
    return (bool)$st->fetchColumn();
}

/**
 * Közös helper exporthoz:
 *  month_start, category, item, unit, quantity, co2e_kg
 * – pontosan ugyanaz, mint az API export_breakdown_rows()-a.
 */
function ex_export_breakdown_rows(PDO $pdo, string $from, string $to): array {
    if (ex_db_has_view($pdo, 'v_co2_month_cat_act_prorated')) {
        $sql = "SELECT month_start,
                       category,
                       item,
                       unit,
                       SUM(quantity) AS quantity,
                       SUM(co2e_kg) AS co2e_kg
                FROM v_co2_month_cat_act_prorated
                WHERE month_start >= :from AND month_start < :to
                GROUP BY month_start, category, item, unit
                ORDER BY month_start ASC, category, item";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':from'=>$from, ':to'=>$to]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    if (ex_db_has_table($pdo, 'emissions_calc')) {
        $sql = <<<SQL
WITH RECURSIVE dates AS (
  SELECT CAST(:from AS DATE) AS d
  UNION ALL
  SELECT DATE_ADD(d, INTERVAL 1 DAY) FROM dates WHERE d < DATE_SUB(:to, INTERVAL 1 DAY)
),
ec AS (
  SELECT scope, period_start, period_end, co2e_kg
  FROM emissions_calc
  WHERE period_end >= :from AND period_start < :to
),
dist AS (
  SELECT
    dates.d AS day,
    ec.scope AS category,
    SUM(
      CASE
        WHEN ec.period_start <= dates.d AND ec.period_end >= dates.d
        THEN ec.co2e_kg / (DATEDIFF(ec.period_end, ec.period_start) + 1)
        ELSE 0
      END
    ) AS co2e_kg
  FROM dates
  LEFT JOIN ec ON ec.period_start <= dates.d AND ec.period_end >= dates.d
  GROUP BY dates.d, ec.scope
)
SELECT
  DATE_FORMAT(day,'%Y-%m-01') AS month_start,
  COALESCE(category,'S?')     AS category,
  'TOTAL'                     AS item,
  'kgCO2e'                    AS unit,
  NULL                        AS quantity,
  SUM(co2e_kg)                AS co2e_kg
FROM dist
GROUP BY DATE_FORMAT(day,'%Y-%m-01'), category
ORDER BY month_start ASC, category ASC
SQL;
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':from'=>$from, ':to'=>$to]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    return [];
}

/* ===== Fő export vezérlés ===== */

try {
    $db  = db();
    $pdo = method_exists($db, 'pdo') ? $db->pdo() : null;
    if (!($pdo instanceof PDO)) {
        http_response_code(500);
        echo "DB adapter error";
        exit;
    }

    // POST az első, de GET-ből is engedjük (ha valaha kellene)
    $from = trim((string)($_POST['from'] ?? $_GET['from'] ?? ''));
    $to   = trim((string)($_POST['to']   ?? $_GET['to']   ?? ''));
    $fmt  = strtolower(trim((string)($_POST['format'] ?? $_GET['format'] ?? 'csv')));
    $lang = (string)($_POST['lang'] ?? $_GET['lang'] ?? 'en,de');

    if ($from === '' || $to === '') {
        http_response_code(400);
        echo "missing period";
        exit;
    }
    ex_ensure_date_range($from, $to);

    $rows = ex_export_breakdown_rows($pdo, $from, $to);
    $rangeLabel = "{$from}_to_{$to}";

    // közös EN/DE fejlécek
    $headers = [
        'month_start' => 'Month start / Monatsbeginn',
        'category'    => 'Scope / Kategorie',
        'item'        => 'Item / Posten',
        'unit'        => 'Unit / Einheit',
        'quantity'    => 'Quantity / Menge',
        'co2e_kg'     => 'CO₂e (kg)',
    ];

    /* -------- CSV -------- */
    if ($fmt === 'csv') {
        header_remove('Content-Type');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="breakdown_'.$rangeLabel.'.csv"');

        $out = fopen('php://output','w');
        // UTF-8 BOM
        fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

        // fejléc
        fputcsv($out, array_values($headers), ';');

        foreach ($rows as $row) {
            $line = [];
            foreach (array_keys($headers) as $key) {
                if ($key === 'quantity') {
                    $val = $row[$key] ?? null;
                    $line[] = ($val === null || $val === '')
                        ? ''
                        : number_format((float)$val, 2, ',', ' ');
                } elseif ($key === 'co2e_kg') {
                    $line[] = number_format((float)($row[$key] ?? 0), 2, ',', ' ');
                } else {
                    $line[] = $row[$key] ?? '';
                }
            }
            fputcsv($out, $line, ';');
        }

        if (!$rows) {
            fputcsv($out, ['No data for given period / Keine Daten für den angegebenen Zeitraum'], ';');
        }

        fclose($out);
        exit;
    }

    /* -------- PDF -------- */
    if ($fmt === 'pdf') {
        if (!class_exists('\Dompdf\Dompdf')) {
            header_remove('Content-Type');
            header('Content-Type: text/plain; charset=utf-8');
            http_response_code(409);
            echo "composer require dompdf/dompdf";
            exit;
        }

        if ($rows) {
            $htmlRows = '';
            foreach ($rows as $r) {
                $htmlRows .= '<tr>'
                  . '<td>'.htmlspecialchars((string)($r['month_start'] ?? ''), ENT_QUOTES, 'UTF-8').'</td>'
                  . '<td>'.htmlspecialchars((string)($r['category'] ?? ''),     ENT_QUOTES, 'UTF-8').'</td>'
                  . '<td>'.htmlspecialchars((string)($r['item'] ?? ''),          ENT_QUOTES, 'UTF-8').'</td>'
                  . '<td>'.htmlspecialchars((string)($r['unit'] ?? ''),          ENT_QUOTES, 'UTF-8').'</td>'
                  . '<td style="text-align:right;">'
                      . (($r['quantity'] ?? '') === null || $r['quantity'] === ''
                         ? ''
                         : number_format((float)$r['quantity'], 2, '.', ' '))
                  . '</td>'
                  . '<td style="text-align:right;">'
                      . number_format((float)($r['co2e_kg'] ?? 0), 2, '.', ' ')
                  . '</td>'
                  . '</tr>';
            }
        } else {
            $htmlRows = '<tr><td colspan="6" style="color:#64748b;">'
                      . 'No data for given period / Keine Daten für den angegebenen Zeitraum'
                      . '</td></tr>';
        }

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8">
<style>
  body{ font-family: DejaVu Sans, Arial, sans-serif; font-size:11px; }
  h1{ font-size:15px; margin:0 0 10px 0; }
  table{ width:100%; border-collapse: collapse; }
  th, td{ border:1px solid #e5e7eb; padding:5px 7px; }
  th{ background:#f8fafc; text-align:left; }
</style></head>
<body>
  <h1>CO₂ breakdown report / CO₂-Detailbericht {$rangeLabel}</h1>
  <table>
    <thead>
      <tr>
        <th>{$headers['month_start']}</th>
        <th>{$headers['category']}</th>
        <th>{$headers['item']}</th>
        <th>{$headers['unit']}</th>
        <th style="text-align:right;">{$headers['quantity']}</th>
        <th style="text-align:right;">{$headers['co2e_kg']}</th>
      </tr>
    </thead>
    <tbody>{$htmlRows}</tbody>
  </table>
</body></html>
HTML;

        header_remove('Content-Type');
        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled'=>false]);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4','portrait');
        $dompdf->render();
        $dompdf->stream("breakdown_{$rangeLabel}.pdf", ['Attachment'=>true]);
        exit;
    }

    http_response_code(400);
    echo "unknown format (csv|pdf)";
    exit;

} catch (Throwable $e) {
    if (APP_DEBUG) {
        http_response_code(500);
        echo "export failed: ".$e->getMessage();
    } else {
        http_response_code(500);
        echo "export failed";
    }
}
