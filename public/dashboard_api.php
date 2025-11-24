<?php
declare(strict_types=1);

/**
 * Dashboard API – CLEAN 2025-11-17 (EXPORT NÉLKÜL)
 * - trend_fetch: explicit from/to, fél-nyitott tartomány (< :to)
 * - granularity: view | g | granularity (daily|weekly|monthly|yearly|month_cum|auto)
 * - breakdown_fetch: < :to (dashboard oldalsáv)
 * - POST breakdown: < :to (JSON breakdown.js-nek)
 * - POST delete_activity: aktivitás törlése (CSRF + audit_log)
 *
 * Általános fallback sorrend:
 *   1) Ha van megfelelő VIEW → azt használjuk (v_co2_*).
 *   2) Ha nincs VIEW, de van activity_expanded_days → napi CTE (from/to tartományra).
 *   3) Ha az sincs, de van emissions_calc → emissions_calc CTE.
 *   4) Ha semmi sincs → üres rows.
 */

if (!defined('APP_DEBUG')) {
  define('APP_DEBUG', true);
}
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

/* ===== Bootstrap (opcionális) ===== */
$bootstrap = __DIR__ . '/../app/bootstrap.php';
if (is_file($bootstrap)) require_once $bootstrap;

/* ===== Guardok (fallback) ===== */
if (!function_exists('require_login')) {
  function require_login(): void {
    if (APP_DEBUG) return;
    http_response_code(403);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['ok'=>false,'error'=>'unauthorized']);
    exit;
  }
}

if (!function_exists('db')) {
  function db(): object {
    static $pdo = null;
    if (!$pdo) {
      $dsn = 'mysql:host=127.0.0.1;port=3306;dbname=co2db;charset=utf8mb4';
      $pdo = new PDO($dsn, 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      ]);
      $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
      $pdo->exec("SET time_zone = 'SYSTEM'");
      $pdo->exec("SET sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    }
    return new class($pdo) {
      private PDO $pdo;
      function __construct(PDO $pdo){ $this->pdo=$pdo; }
      function pdo(): PDO { return $this->pdo; }
    };
  }
}

/* ===== JSON headerek alapból (GET/JSON útvonalak) ===== */
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

/* ===== JSON segédek ===== */
function json_ok(array $data=[]): void {
  http_response_code(200);
  echo json_encode(['ok'=>true]+$data, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
  exit;
}
function json_fail(int $code, string $error, string $msg=null, array $extra=[]): void {
  http_response_code($code);
  $out=['ok'=>false,'error'=>$error];
  if ($msg!==null) $out['msg']=$msg;
  if ($extra) $out['extra']=$extra;
  echo json_encode($out, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
  exit;
}
function debug_payload(Throwable $e): array {
  return APP_DEBUG ? ['detail'=>$e->getMessage(),'trace'=>substr($e->getTraceAsString(),0,2000)] : [];
}

/* ===== Helpers ===== */
function is_date(string $s): bool { return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $s); }
function ensure_date_range(string $from, string $to): void {
  if (!is_date($from) || !is_date($to)) json_fail(400,'bad_date','YYYY-MM-DD expected');
  if ($from >= $to) json_fail(400,'bad_range','from must be < to (exclusive upper bound)');
  $df=new DateTime($from); $dt=new DateTime($to);
  $days=(int)$df->diff($dt)->format('%a');
  if ($days>20000) json_fail(400,'range_too_long','date range too long');
}

function db_has_table(PDO $pdo, string $name): bool {
  $st=$pdo->prepare("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:n LIMIT 1");
  $st->execute([':n'=>$name]);
  return (bool)$st->fetchColumn();
}
function db_has_view(PDO $pdo, string $name): bool {
  $st=$pdo->prepare("SELECT 1 FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:n LIMIT 1");
  $st->execute([':n'=>$name]);
  return (bool)$st->fetchColumn();
}

/**
 * Rekurzív CTE: napi CO2e az activity_expanded_days-ből
 */
function sql_daily_from_activity_expanded_days(): string {
  return <<<SQL
WITH RECURSIVE dates AS (
  SELECT CAST(:from AS DATE) AS d
  UNION ALL
  SELECT DATE_ADD(d, INTERVAL 1 DAY)
  FROM dates
  WHERE d < DATE_SUB(:to, INTERVAL 1 DAY)
)
SELECT
  dates.d AS x,
  COALESCE(SUM(e.kgco2e_prorated), 0) AS y
FROM dates
LEFT JOIN activity_expanded_days e
  ON e.day = dates.d
GROUP BY dates.d
ORDER BY dates.d ASC
SQL;
}

/** Rekurzív CTE: napi CO2e az emissions_calc-ból */
function sql_daily_from_emissions_calc(): string {
  return <<<SQL
WITH RECURSIVE dates AS (
  SELECT CAST(:from AS DATE) AS d
  UNION ALL
  SELECT DATE_ADD(d, INTERVAL 1 DAY) FROM dates WHERE d < DATE_SUB(:to, INTERVAL 1 DAY)
),
ec AS (
  SELECT period_start, period_end, co2e_kg
  FROM emissions_calc
  WHERE period_end >= :from AND period_start < :to
),
dist AS (
  SELECT
    dates.d AS day,
    SUM(
      CASE
        WHEN ec.period_start <= dates.d AND ec.period_end >= dates.d
        THEN ec.co2e_kg / (DATEDIFF(ec.period_end, ec.period_start) + 1)
        ELSE 0
      END
    ) AS co2e_kg
  FROM dates
  LEFT JOIN ec ON ec.period_start <= dates.d AND ec.period_end >= dates.d
  GROUP BY dates.d
)
SELECT day AS x, co2e_kg AS y
FROM dist
ORDER BY day ASC
SQL;
}

/** Heti aggregálás napi eredményből */
function sql_weekly_from_daily(string $dailySubquery): string {
  return <<<SQL
SELECT DATE_SUB(x, INTERVAL WEEKDAY(x) DAY) AS x, SUM(y) AS y
FROM (
  {$dailySubquery}
) d
GROUP BY DATE_SUB(x, INTERVAL WEEKDAY(x) DAY)
ORDER BY x ASC
SQL;
}

/** Havi aggregálás napi eredményből */
function sql_monthly_from_daily(string $dailySubquery): string {
  return <<<SQL
SELECT DATE_FORMAT(x, '%Y-%m-01') AS x, SUM(y) AS y
FROM (
  {$dailySubquery}
) d
GROUP BY DATE_FORMAT(x, '%Y-%m-01')
ORDER BY DATE_FORMAT(x, '%Y-%m-01') ASC
SQL;
}

/** Éves aggregálás napi eredményből */
function sql_yearly_from_daily(string $dailySubquery): string {
  return <<<SQL
SELECT DATE_FORMAT(x, '%Y-01-01') AS x, SUM(y) AS y
FROM (
  {$dailySubquery}
) d
GROUP BY DATE_FORMAT(x, '%Y-01-01')
ORDER BY DATE_FORMAT(x, '%Y-01-01') ASC
SQL;
}

/* ===== Fő vezérlés ===== */
try {
  $db  = db();
  $pdo = method_exists($db, 'pdo') ? $db->pdo() : null;
  if (!($pdo instanceof PDO)) json_fail(500,'server','DB adapter does not expose PDO via ->pdo()');

  $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
  $action = (string)($_REQUEST['action'] ?? '');
  if ($action === 'trend')     $action = 'trend_fetch';      // alias
  if ($action === 'breakdown') $action = 'breakdown_fetch';  // alias GET-hez

  /* ================= trend_fetch (GET/POST) ================= */
  if ($action === 'trend_fetch' && in_array($method, ['GET','POST'], true)) {
    $from = trim((string)($_REQUEST['from'] ?? ''));
    $to   = trim((string)($_REQUEST['to']   ?? ''));
    $view = strtolower(trim((string)($_REQUEST['view'] ?? '')));
    $g    = strtolower(trim((string)($_REQUEST['g'] ?? ($_REQUEST['granularity'] ?? ''))));
    $gran = $view ?: $g ?: 'auto';  // daily|weekly|monthly|yearly|month_cum|auto

    if ($from === '' || $to === '') {
      $y = (int)date('Y');
      $from = sprintf('%04d-01-01', $y);
      $to   = sprintf('%04d-01-01', $y+1); // EXKLUZÍV felső perem
    }
    ensure_date_range($from, $to);

    if ($gran === 'auto') {
      $days = (int)(new DateTime($from))->diff(new DateTime($to))->format('%a');
      $gran = ($days <= 35) ? 'daily' : (($days <= 180) ? 'weekly' : 'monthly');
    }
    if ($gran === 'day')   $gran = 'daily';
    if ($gran === 'week')  $gran = 'weekly';
    if ($gran === 'month') $gran = 'monthly';
    if ($gran === 'year')  $gran = 'yearly';

    $has_expanded   = db_has_table($pdo, 'activity_expanded_days');
    $has_ec_table   = db_has_table($pdo, 'emissions_calc');
    $has_day_view   = db_has_view($pdo, 'v_co2_day_prorated');
    $has_week_view  = db_has_view($pdo, 'v_co2_week_prorated');
    $has_month_view = db_has_view($pdo, 'v_co2_month_prorated_compat');

    try {
      switch ($gran) {
        /* ---------- DAILY ---------- */
        case 'daily': {
          if ($has_day_view) {
            $st = $pdo->prepare("
              SELECT day AS x, SUM(co2e_kg) AS y
              FROM v_co2_day_prorated
              WHERE day >= :from AND day < :to
              GROUP BY day
              ORDER BY day ASC
            ");
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'daily','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } elseif ($has_expanded) {
            $sql = sql_daily_from_activity_expanded_days();
            $st  = $pdo->prepare($sql);
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'daily','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } elseif ($has_ec_table) {
            $sql = sql_daily_from_emissions_calc();
            $st  = $pdo->prepare($sql);
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'daily','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } else {
            json_ok(['granularity'=>'daily','rows'=>[]]);
          }
        }

        /* ---------- WEEKLY ---------- */
        case 'weekly': {
          if ($has_week_view) {
            $st = $pdo->prepare("
              SELECT week_start AS x, SUM(co2e_kg) AS y
              FROM v_co2_week_prorated
              WHERE week_start >= :from AND week_start < :to
              GROUP BY week_start
              ORDER BY week_start ASC
            ");
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'weekly','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } elseif ($has_day_view) {
            $st = $pdo->prepare("
              SELECT DATE_SUB(day, INTERVAL WEEKDAY(day) DAY) AS x, SUM(co2e_kg) AS y
              FROM v_co2_day_prorated
              WHERE day >= :from AND day < :to
              GROUP BY DATE_SUB(day, INTERVAL WEEKDAY(day) DAY)
              ORDER BY x ASC
            ");
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'weekly','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } elseif ($has_expanded) {
            $sqlW = sql_weekly_from_daily(sql_daily_from_activity_expanded_days());
            $st   = $pdo->prepare($sqlW);
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'weekly','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } elseif ($has_ec_table) {
            $sqlW = sql_weekly_from_daily(sql_daily_from_emissions_calc());
            $st   = $pdo->prepare($sqlW);
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'weekly','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } else {
            json_ok(['granularity'=>'weekly','rows'=>[]]);
          }
        }

        /* ---------- MONTH_CUM ---------- */
        case 'month_cum': {
          if ($has_month_view) {
            $fromMonth = (new DateTimeImmutable($from, new DateTimeZone('UTC')))->format('Y-m-01');
            $toMonth   = (new DateTimeImmutable($to,   new DateTimeZone('UTC')))->format('Y-m-01');

            $st = $pdo->prepare("
              SELECT m.month AS x,
                     m.co2e_kg AS y,
                     (@run := @run + m.co2e_kg) AS cum_y
              FROM (
                SELECT month, SUM(co2e_kg) AS co2e_kg
                FROM v_co2_month_prorated_compat
                WHERE month >= :from_month
                  AND month <  :to_month
                GROUP BY month
                ORDER BY month ASC
              ) AS m
              JOIN (SELECT @run := 0) AS vars
              ORDER BY m.month ASC
            ");
            $st->execute([':from_month'=>$fromMonth, ':to_month'=>$toMonth]);
            json_ok(['granularity'=>'month_cum','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } elseif ($has_expanded) {
            $sqlM = sql_monthly_from_daily(sql_daily_from_activity_expanded_days());
            $st   = $pdo->prepare("
              SELECT m.x,
                     m.y,
                     (@run := @run + m.y) AS cum_y
              FROM ({$sqlM}) AS m
              JOIN (SELECT @run := 0) AS vars
              ORDER BY m.x ASC
            ");
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'month_cum','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } elseif ($has_ec_table) {
            $sqlM = sql_monthly_from_daily(sql_daily_from_emissions_calc());
            $st   = $pdo->prepare("
              SELECT m.x,
                     m.y,
                     (@run := @run + m.y) AS cum_y
              FROM ({$sqlM}) AS m
              JOIN (SELECT @run := 0) AS vars
              ORDER BY m.x ASC
            ");
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'month_cum','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } else {
            json_ok(['granularity'=>'month_cum','rows'=>[]]);
          }
        }

        /* ---------- YEARLY ---------- */
        case 'yearly': {
          if ($has_day_view) {
            $st = $pdo->prepare("
              SELECT DATE_FORMAT(d, '%Y-01-01') AS x, SUM(y) AS y FROM (
                SELECT day AS d, co2e_kg AS y
                FROM v_co2_day_prorated
                WHERE day >= :from AND day < :to
              ) s
              GROUP BY DATE_FORMAT(d, '%Y-01-01')
              ORDER BY x ASC
            ");
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'yearly','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } elseif ($has_expanded) {
            $sqlY = sql_yearly_from_daily(sql_daily_from_activity_expanded_days());
            $st   = $pdo->prepare($sqlY);
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'yearly','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } elseif ($has_ec_table) {
            $sqlY = sql_yearly_from_daily(sql_daily_from_emissions_calc());
            $st   = $pdo->prepare($sqlY);
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'yearly','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } else {
            json_ok(['granularity'=>'yearly','rows'=>[]]);
          }
        }

        /* ---------- MONTHLY (default) ---------- */
        case 'monthly':
        default: {
          if ($has_month_view) {
            $fromMonth = (new DateTimeImmutable($from, new DateTimeZone('UTC')))->format('Y-m-01');
            $toMonth   = (new DateTimeImmutable($to,   new DateTimeZone('UTC')))->format('Y-m-01');

            $st = $pdo->prepare("
              SELECT month AS x, co2e_kg AS y
              FROM v_co2_month_prorated_compat
              WHERE month >= :from_month
                AND month <  :to_month
              ORDER BY month ASC
            ");
            $st->execute([':from_month'=>$fromMonth, ':to_month'=>$toMonth]);
            json_ok(['granularity'=>'monthly','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } elseif ($has_expanded) {
            $sqlM = sql_monthly_from_daily(sql_daily_from_activity_expanded_days());
            $st   = $pdo->prepare($sqlM);
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'monthly','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } elseif ($has_ec_table) {
            $sqlM = sql_monthly_from_daily(sql_daily_from_emissions_calc());
            $st   = $pdo->prepare($sqlM);
            $st->execute([':from'=>$from, ':to'=>$to]);
            json_ok(['granularity'=>'monthly','rows'=>$st->fetchAll(PDO::FETCH_ASSOC)]);
          } else {
            json_ok(['granularity'=>'monthly','rows'=>[]]);
          }
        }
      }
    } catch (Throwable $e) {
      $extra = debug_payload($e);
      if ($extra && isset($extra['detail'])) header('X-Debug-Detail: '.rawurlencode($extra['detail']));
      json_fail(500,'server','query failed',$extra);
    }
  }

  /* ================= breakdown_fetch (GET/POST) – oldalsáv ================= */
  if ($action === 'breakdown_fetch' && in_array($method, ['GET','POST'], true)) {
    $from = trim((string)($_REQUEST['from'] ?? ''));
    $to   = trim((string)($_REQUEST['to']   ?? ''));
    if ($from === '' || $to === '') {
      $y = (int)date('Y');
      $from = sprintf('%04d-01-01', $y);
      $to   = sprintf('%04d-01-01', $y+1);
    }
    ensure_date_range($from, $to);

    try {
      if (db_has_view($pdo, 'v_co2_month_cat_act_prorated')) {
        $sql = "SELECT month_start, category, item, unit,
                       SUM(quantity) AS quantity, SUM(co2e_kg) AS co2e_kg
                FROM v_co2_month_cat_act_prorated
                WHERE month_start >= :from AND month_start < :to
                GROUP BY month_start, category, item, unit
                ORDER BY month_start ASC, category, item";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':from'=>$from, ':to'=>$to]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        json_ok(['rows'=>$rows]);
      } elseif (db_has_table($pdo, 'emissions_calc')) {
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
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        json_ok(['rows'=>$rows]);
      } else {
        json_ok(['rows'=>[]]);
      }
    } catch (Throwable $e) {
      $extra = debug_payload($e);
      if ($extra && isset($extra['detail'])) header('X-Debug-Detail: '.rawurlencode($extra['detail']));
      json_fail(500,'server','query failed',$extra);
    }
  }

  /* ================= Innentől POST-only ================= */
  if (!in_array($action, ['trend_fetch','breakdown_fetch'], true) && $method !== 'POST') {
    json_fail(405,'method_not_allowed','Use GET for trend/breakdown, POST for modifiers');
  }

  // POST akciók
  if ($method === 'POST') {
    $postAction = (string)($_POST['action'] ?? $action);

    // export_breakdown kikerült – itt már nincs rá POST
    $noCsrf = ['trend_fetch','breakdown_fetch','breakdown'];
    $csrf_required = !in_array($postAction, $noCsrf, true);

    if ($csrf_required) {
      if (!function_exists('csrf_validate')) json_fail(500,'missing_fn','csrf_validate() missing');
      $token = (string)($_POST['dash'] ?? $_POST['CSRF_DASH'] ?? $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_DASH'] ?? ''));
      $ok=false; foreach (['dash','CSRF_DASH'] as $k) {
        try { if (csrf_validate($k,$token)) { $ok=true; break; } }
        catch(Throwable $e){ try{ if (csrf_validate($token,$k)) { $ok=true; break; } }catch(Throwable $e2){} }
      }
      if (!$ok) json_fail(403,'invalid_csrf','CSRF token invalid or expired');
      if (function_exists('require_login')) require_login();
    }

    /* --------- POST: breakdown (JSON) --------- */
    if ($postAction === 'breakdown') {
      $_REQUEST += $_POST;
      $from = trim((string)($_REQUEST['from'] ?? ''));
      $to   = trim((string)($_REQUEST['to']   ?? ''));
      if ($from === '' || $to === '') json_fail(400,'missing_period','from/to required');
      ensure_date_range($from, $to);

      try {
        if (db_has_table($pdo, 'activity_expanded_days')) {
          $st = $pdo->prepare("
            SELECT e.scope AS category, e.type AS item, e.unit,
                   SUM(e.quantity_prorated) AS quantity,
                   SUM(e.kgco2e_prorated)   AS co2e_kg
            FROM activity_expanded_days e
            WHERE e.day >= :from AND e.day < :to
            GROUP BY e.scope, e.type, e.unit
            ORDER BY co2e_kg DESC, category ASC, item ASC
          ");
          $st->execute([':from'=>$from, ':to'=>$to]);
          json_ok(['rows'=>$st->fetchAll(PDO::FETCH_ASSOC) ?: []]);
        } elseif (db_has_table($pdo, 'emissions_calc')) {
          $st = $pdo->prepare("
            SELECT ec.scope AS category,
                   'TOTAL'  AS item,
                   'kgCO2e' AS unit,
                   NULL     AS quantity,
                   SUM(ec.co2e_kg) AS co2e_kg
            FROM emissions_calc ec
            WHERE ec.period_end >= :from AND ec.period_start < :to
            GROUP BY ec.scope
            ORDER BY co2e_kg DESC, category ASC
          ");
          $st->execute([':from'=>$from, ':to'=>$to]);
          json_ok(['rows'=>$st->fetchAll(PDO::FETCH_ASSOC) ?: []]);
        } else {
          json_ok(['rows'=>[]]);
        }
      } catch (Throwable $e) {
        $extra = debug_payload($e);
        if ($extra && isset($extra['detail'])) header('X-Debug-Detail: '.rawurlencode($extra['detail']));
        json_fail(500,'server','query failed',$extra);
      }
    }

    /* --------- POST: delete_activity --------- */
    if ($postAction === 'delete_activity') {
      $id = (int)($_POST['id'] ?? 0);
      if ($id <= 0) json_fail(400,'bad_id','Invalid or missing id');

      $pdo->beginTransaction();
      try {
        try {
          $st = $pdo->query("SHOW TABLES LIKE 'emissions_calc'");
          if ($st && $st->fetch()) {
            try { $pdo->prepare("DELETE FROM emissions_calc WHERE activity_id=?")->execute([$id]); } catch(Throwable $___){}
          }
        } catch(Throwable $__) {}

        $pdo->prepare("DELETE FROM activity_data WHERE id=?")->execute([$id]);

        try {
          $st = $pdo->query("SHOW TABLES LIKE 'audit_log'");
          if ($st && $st->fetch()) {
            $ins = $pdo->prepare("INSERT INTO audit_log (user_id, action, entity, entity_id, details) VALUES (?, 'delete_activity', 'activity_data', ?, 'api')");
            $ins->execute([(int)($_SESSION['user']['id'] ?? 0), $id]);
          }
        } catch(Throwable $__) {}

        $pdo->commit();
        json_ok(['deleted_id'=>$id]);
      } catch(Throwable $e) {
        try { if ($pdo->inTransaction()) $pdo->rollBack(); } catch(Throwable $__) {}
        $extra = debug_payload($e);
        if ($extra && isset($extra['detail'])) header('X-Debug-Detail: '.rawurlencode($extra['detail']));
        json_fail(500,'server','Delete failed on server',$extra);
      }
    }

    // ha ide esik be valami ismeretlen POST action
    json_fail(400,'unknown_action',"Unknown POST action: {$postAction}");
  }

  // ha ide jutunk GET-tel és már mindent kezeltünk volna
  json_fail(400,'unknown_action',"Unknown action: {$action}");

} catch (Throwable $e) {
  $extra = debug_payload($e);
  if ($extra && isset($extra['detail'])) header('X-Debug-Detail: '.rawurlencode($extra['detail']));
  json_fail(500,'server','Fatal error',$extra);
}
