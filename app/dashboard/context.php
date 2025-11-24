<?php
// app/dashboard/context.php
declare(strict_types=1);

/**
 * Közös view-helpek + dashboard-összesítések, ütközésmentesen.
 * - NINCS t() itt (csak az app/i18n.php definiálhatja).
 * - Minden más helper guard alatt.
 * - DB/CSRF hiányában is safe defaultokkal működik.
 */

/* --- flash helper --- */
if (!function_exists('flash')) {
    /**
     * flash('ok', 'Mentve!')  // beállít
     * flash('ok')             // kiolvassa és törli
     */
    function flash(string $k, ?string $v = null) {
        if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
        if ($v !== null) { $_SESSION['flash'][$k] = $v; return true; }
        $val = $_SESSION['flash'][$k] ?? null;
        if ($val !== null) unset($_SESSION['flash'][$k]);
        return $val;
    }
}

/* --- SAFE HTML helper (NULL-t is elvisel) --- */
if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* --- számformázók (globális helpek a view-knak) --- */
if (!function_exists('fmt_qty')) {
    /**
     * Egységtől függő tizedesek:
     * pénz: 2; energia/üzemanyag: 3; távolság: 1; alapértelmezés: 2
     */
    function fmt_qty(float $v, ?string $unit = null): string {
        $toLower = static function(string $s): string {
            return function_exists('mb_strtolower') ? mb_strtolower($s) : strtolower($s);
        };
        $u = $toLower((string)$unit);
        if (in_array($u, ['eur','huf','$','usd'], true)) {
            $d = 2;
        } elseif (in_array($u, ['kwh','l','m³','m3'], true)) {
            $d = 3;
        } elseif ($u === 'km') {
            $d = 1;
        } else {
            $d = 2;
        }
        return number_format($v, $d, '.', ' ');
    }
}
if (!function_exists('fmt_int')) {
    function fmt_int(float $v): string { return number_format($v, 0, '.', ' '); }
}

/* --- DB + alapok (safe) --- */
$DB_AVAILABLE = function_exists('db');
$db = null;
if ($DB_AVAILABLE) {
    try { $db = db(); } catch (Throwable $e) { $db = null; }
}

if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
$userId = (int)($_SESSION['user']['id'] ?? 0);
/** orgId kompat: támogatjuk a korábbi org_id és az új $_SESSION['org']['id'] kulcsot is */
$orgId  = isset($_SESSION['org_id'])
    ? (int)$_SESSION['org_id']
    : (int)($_SESSION['org']['id'] ?? 1); // ha nincs org, 1-re esik vissza (igény szerint lehet 0)

/* --- idősíkok --- */
$YEAR_MIN   = 1900;
$YEAR_MAX   = (int)date('Y') + 50;
$PERIOD_MIN = '2000-01-01';
$PERIOD_MAX = date('Y-m-d');

/* --- CSRF token (safe) --- */
$CSRF_DASH = '';
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

/**
 * POST alatt NEM generálunk új tokent, csak kiolvassuk a meglévőt,
 * különben felülírnánk a session értéket a validáció előtt.
 * Olvasási sorrend: dash, CSRF_DASH, csrf[dash]
 */
if ($method === 'POST') {
    $CSRF_DASH = (string)(
        $_SESSION['dash']
        ?? $_SESSION['CSRF_DASH']
        ?? ($_SESSION['csrf']['dash'] ?? '')
    );
} else {
    if (function_exists('csrf_token')) {
        try { $CSRF_DASH = (string)csrf_token('dash'); } catch (Throwable $e) { $CSRF_DASH = ''; }
    }
}

/* --- ORG szűrő segédek --- */
$orgSql   = ($orgId > 0) ? ' AND a.org_id = ?' : '';
$orgParam = ($orgId > 0) ? [$orgId] : [];

/* --- Összegzők (safe DB hívásokkal) --- */
$sumS1 = 0.0; $sumS2 = 0.0; $sumS3 = 0.0;
if ($db) {
    try {
        $sumS1 = (float)$db->fetchColumn(
            "SELECT COALESCE(SUM(ec.kgco2e),0)
               FROM emissions_calc ec
               JOIN activity_data a ON a.id = ec.activity_id
              WHERE a.scope = 'S1'{$orgSql}",
            $orgParam
        );
    } catch (Throwable $e) {}
    try {
        $sumS2 = (float)$db->fetchColumn(
            "SELECT COALESCE(SUM(ec.kgco2e),0)
               FROM emissions_calc ec
               JOIN activity_data a ON a.id = ec.activity_id
              WHERE a.scope = 'S2'{$orgSql}",
            $orgParam
        );
    } catch (Throwable $e) {}
    try {
        $sumS3 = (float)$db->fetchColumn(
            "SELECT COALESCE(SUM(ec.kgco2e),0)
               FROM emissions_calc ec
               JOIN activity_data a ON a.id = ec.activity_id
              WHERE a.scope = 'S3'{$orgSql}",
            $orgParam
        );
    } catch (Throwable $e) {}
}
$sumAll = $sumS1 + $sumS2 + $sumS3;

/* --- Trend (3/6/12 hó vagy éves nézet 2020-tól) --- */
$range = (int)($_GET['range'] ?? 12);
if (!in_array($range, [3,6,12], true)) $range = 12;

$yearView = isset($_GET['year']) ? (int)$_GET['year'] : null;
if ($yearView !== null && ($yearView < 2020 || $yearView > (int)date('Y'))) {
    $yearView = null;
}

$labels = []; $labelsIso = []; $series = [];

/** Dátummező: COALESCE(a.period_start, a.period) */
if ($db) {
    if ($yearView !== null) {
        // havi bontás a választott évre
        for ($m = 1; $m <= 12; $m++) {
            $ym = sprintf('%04d-%02d-01', $yearView, $m);
            $labels[]    = sprintf('%d.%02d', $yearView, $m);
            $labelsIso[] = $ym;

            $val = 0.0;
            try {
                $params = array_merge([$ym], $orgParam);
                $val = (float)$db->fetchColumn(
                    "SELECT COALESCE(SUM(ec.kgco2e),0)
                       FROM emissions_calc ec
                       JOIN activity_data a ON a.id=ec.activity_id
                      WHERE DATE_FORMAT(COALESCE(a.period_start, a.period),'%Y-%m-01') = ?{$orgSql}",
                    $params
                );
            } catch (Throwable $e) {}

            if (!is_finite($val) || $val <= 0) {
                try {
                    $params = array_merge([$ym], ($orgId>0?[$orgId]:[]));
                    $val = (float)$db->fetchColumn(
                        "SELECT COALESCE(SUM(quantity),0)
                           FROM activity_data a
                          WHERE DATE_FORMAT(COALESCE(a.period_start, a.period),'%Y-%m-01') = ?"
                          . (($orgId>0)?' AND a.org_id = ?':'' ),
                        $params
                    );
                } catch (Throwable $e) {}
                if (!is_finite($val) || $val < 0) $val = 0.0;
            }
            $series[] = round($val, 6);
        }
    } else {
        // utolsó N hónap
        for ($i = $range - 1; $i >= 0; $i--) {
            $d = new DateTime();
            $d->modify("first day of -{$i} month");
            $month = $d->format('Y-m-01');

            $labels[]    = (new DateTime($month))->format('Y.m');
            $labelsIso[] = $month;

            $val = 0.0;
            try {
                $params = array_merge([$month], $orgParam);
                $val = (float)$db->fetchColumn(
                    "SELECT COALESCE(SUM(ec.kgco2e),0)
                       FROM emissions_calc ec
                       JOIN activity_data a ON a.id=ec.activity_id
                      WHERE DATE_FORMAT(COALESCE(a.period_start, a.period),'%Y-%m-01') = ?{$orgSql}",
                    $params
                );
            } catch (Throwable $e) {}

            if (!is_finite($val) || $val <= 0) {
                try {
                    $params = array_merge([$month], ($orgId>0?[$orgId]:[]));
                    $val = (float)$db->fetchColumn(
                        "SELECT COALESCE(SUM(quantity),0)
                           FROM activity_data a
                          WHERE DATE_FORMAT(COALESCE(a.period_start, a.period),'%Y-%m-01') = ?"
                          . (($orgId>0)?' AND a.org_id = ?':'' ),
                        $params
                    );
                } catch (Throwable $e) {}
                if (!is_finite($val) || $val < 0) $val = 0.0;
            }
            $series[] = round($val, 6);
        }
    }
}

/* --- Listák a kártyákhoz / táblákhoz (safe) --- */
$recentAct = []; $targets = []; $risks = []; $suppl = []; $evid = [];
if ($db) {
    try {
        if ($orgId > 0) {
            $recentAct = $db->fetchAll("
                SELECT id, scope, type, quantity, unit, period_start, period_end, period
                  FROM activity_data
                 WHERE org_id = ?
                 ORDER BY id DESC
                 LIMIT 8
            ", [$orgId]);
        } else {
            $recentAct = $db->fetchAll("
                SELECT id, scope, type, quantity, unit, period_start, period_end, period
                  FROM activity_data
                 ORDER BY id DESC
                 LIMIT 8
            ");
        }
    } catch (Throwable $e) {}

    try { $targets = $db->fetchAll("SELECT * FROM targets ORDER BY target_year"); } catch (Throwable $e) {}
    try { $risks   = $db->fetchAll("SELECT * FROM risks_opps ORDER BY id DESC LIMIT 8"); } catch (Throwable $e) {}
    try { $suppl   = $db->fetchAll("SELECT * FROM suppliers ORDER BY id DESC LIMIT 8"); } catch (Throwable $e) {}
    try { $evid    = $db->fetchAll("SELECT * FROM evidence_store ORDER BY uploaded_at DESC, id DESC LIMIT 8"); } catch (Throwable $e) {}
}

/* --- JSON a frontnak --- */
$labelsJson = json_encode(
    $labels,
    JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE
);

/* a series biztosan float legyen (védő normalizálás) */
$series = array_map(static function($v){
    if (is_numeric($v)) return (float)$v;
    $s = (string)$v;
    $s = str_replace(["\xC2\xA0", ' '], '', $s);        // NBSP + space
    $s = preg_replace('/[^\d,\.\-]/', '', $s);          // csak szám/jel
    if (strpos($s, ',') !== false && strpos($s, '.') === false) {
        $s = str_replace(',', '.', $s);
    }
    return (float)$s;
}, $series);

$seriesJson = json_encode(
    $series,
    JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE
);

$labelsIsoJson = json_encode(
    $labelsIso,
    JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE
);

/* --- Biztonság: azonos hossz (ritka védelem) --- */
if (count($labelsIso) !== count($series)) {
    $min = min(count($labelsIso), count($series));
    $labelsIso = $min ? array_slice($labelsIso, -$min) : array_values($labelsIso);
    $series    = $min ? array_slice($series,    -$min) : array_values($series);

    $labelsJson = json_encode(
        $labels,
        JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE
    );
    $seriesJson = json_encode(
        $series,
        JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE
    );
    $labelsIsoJson = json_encode(
        $labelsIso,
        JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE
    );
}

/* --- Ezt látják a view modulok --- */
$ctx = [
    'db'         => $db,
    'userId'     => $userId,
    'orgId'      => $orgId,
    'YEAR_MIN'   => $YEAR_MIN,
    'YEAR_MAX'   => $YEAR_MAX,
    'PERIOD_MIN' => $PERIOD_MIN,
    'PERIOD_MAX' => $PERIOD_MAX,
    'CSRF_DASH'  => $CSRF_DASH,

    'sumS1'      => $sumS1,
    'sumS2'      => $sumS2,
    'sumS3'      => $sumS3,
    'sumAll'     => $sumAll,

    'labelsJson'    => $labelsJson,
    'seriesJson'    => $seriesJson,
    'labelsIsoJson' => $labelsIsoJson,

    'recentAct'  => $recentAct,
    'targets'    => $targets,
    'risks'      => $risks,
    'suppl'      => $suppl,
    'evid'       => $evid,
];
