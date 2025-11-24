<?php
// app/dashboard/dashboard_wire.php
declare(strict_types=1);

/**
 * Dashboard "wire" — a public/dashboard.php ELŐTT fut az .htaccess auto-prepend miatt.
 * GET: passthrough (nem zavarja a renderelést)
 * POST: CSRF check, action->modul diszpécselés, majd PRG redirect (kivéve exportok)
 *
 * FIXEK:
 * - BASE_PATH-et nem definiál, a bootstrap dolga; de ad fallbacket, ha hiányzik.
 * - i18n-t itt nem húzzuk be (ütközhet a context t() függvényével).
 * - CSRF: kezeli a 'dash' / 'CSRF_DASH' kulcsokat és az X-CSRF-DASH fejlécet.
 * - Read-only API (trend_fetch, breakdown_fetch) GET-tel CSRF nélkül mehet (passthrough).
 * - Export akcióknál NINCS redirect, a handler streamel (CSV/PDF/HTML).
 */

$wireLog = __DIR__ . DIRECTORY_SEPARATOR . 'dashboard_wire.log';
$log = static function(string $msg) use ($wireLog): void {
    @file_put_contents($wireLog, date('Y-m-d H:i:s') . ' wire: ' . $msg . "\n", FILE_APPEND);
};

/** Maszkoló helper – érzékeny tokenekhez a logban */
$mask = static function(string $s): string {
    $l = strlen($s);
    if ($l <= 8) return str_repeat('*', $l);
    return substr($s, 0, 4) . str_repeat('*', max(0, $l - 8)) . substr($s, -4);
};

/* 1) Csak a dashboard.php-hoz kapcsolódjunk (read-only API GET kéréseket nem akadályozzuk) */
$script = (string)($_SERVER['SCRIPT_FILENAME'] ?? '');
if (basename($script) !== 'dashboard.php') {
    // Más script (pl. dashboard_api.php) esetén a wire nem zavar, azonnal visszaadjuk a vezérlést.
    $log('skip: not dashboard.php');
    return;
}

/* 2) Bootstrap (DB, auth, csrf, stb.) */
require_once __DIR__ . '/../bootstrap.php';
if (!defined('BASE_PATH')) { // végszükség fallback
    define('BASE_PATH', dirname(__DIR__, 2));
}

/* 3) (Opcionális) context — tartalmazhat t() függvényt, ezért NEM húzzuk be itt az i18n-t */
$ctxFile = __DIR__ . '/context.php';
if (is_file($ctxFile)) {
    require_once $ctxFile;
}

/* 4) Kötelező segédek megléte */
if (!function_exists('require_login') || !function_exists('db')) {
    $log('missing core funcs (require_login/db) -> passthrough');
    return;
}

/* 5) Session + login */
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
require_login();

/* 6) READ-ONLY API KÉRÉSEK: GET-et engedjük, CSRF nélkül (trend_fetch, breakdown_fetch) */
$uri    = (string)($_SERVER['REQUEST_URI'] ?? '');
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

$readOnlyApi = (
    $method === 'GET'
    && (strpos($uri, '/dashboard_api.php') !== false)
    && isset($_GET['action'])
    && in_array((string)$_GET['action'], ['trend_fetch', 'breakdown_fetch'], true)
);
if ($readOnlyApi) {
    $log('read-only API GET passthrough: action=' . (string)$_GET['action']);
    return;
}

/* 7) Általános GET -> passthrough (nem írunk HTML-t, hagyjuk a dashboardot renderelni) */
if ($method !== 'POST') {
    $log('GET passthrough');
    return;
}
$log('POST start');

/* 8) CSRF – kompatibilis ellenőrzés (különböző kulcsok és szignók) + header token */
$csrfToken = (string)(
    $_POST['dash']
    ?? $_POST['CSRF_DASH']
    ?? $_POST['csrf']
    ?? ''
);
if ($csrfToken === '' && !empty($_SERVER['HTTP_X_CSRF_DASH'])) {
    $csrfToken = (string)$_SERVER['HTTP_X_CSRF_DASH'];
}

$csrfOk = true; // ha nincs CSRF rendszer, ne álljon meg
if (function_exists('csrf_validate')) {
    $csrfOk = false;

    // DIAG: maszkolt log
    $log(
        "POST CSRF in=" . $mask($csrfToken) .
        " sess[dash]=" . $mask((string)($_SESSION['dash'] ?? '')) .
        " sess[CSRF_DASH]=" . $mask((string)($_SESSION['CSRF_DASH'] ?? '')) .
        " sess[csrf][dash]=" . $mask((string)($_SESSION['_csrf']['dash'] ?? '')) .
        " method=" . (string)($_SERVER['REQUEST_METHOD'] ?? '')
    );

    // Elfogadott kulcsnevek a szignóhoz
    $keys = ['dash', 'CSRF_DASH'];

    foreach ($keys as $k) {
        // 1) Standard: (formKulcs, token)
        try {
            if (csrf_validate($k, $csrfToken)) { $csrfOk = true; break; }
        } catch (\Throwable $e) {
            // 2) Alternatíva: (token, formKulcs)
            try {
                if (csrf_validate($csrfToken, $k)) { $csrfOk = true; break; }
            } catch (\Throwable $e2) {
                // következő kulcs
            }
        }
    }
}

if (!$csrfOk) {
    $_SESSION['flash']['err'] = 'Invalid CSRF token. Please refresh the page and try again.';
    $log('CSRF FAIL');
    $back = strtok((string)($_SERVER['REQUEST_URI'] ?? '/co2web/public/dashboard.php'), '#') ?: '/co2web/public/dashboard.php';
    header('Location: ' . $back);
    exit;
}

/* 9) Környezet (DB & user/org) */
$dbx    = db();
$pdo    = $dbx->pdo();
$userId = (int)($_SESSION['user']['id'] ?? 0);
$orgId  = (int)($_SESSION['org_id'] ?? 0);

/* 10) AJAX törlés (JSON válasz) – közvetlen rövidzár */
if ((string)($_POST['action'] ?? '') === 'delete_activity') {
    $json_out = static function(array $p, int $status = 200): void {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8', true, $status);
        echo json_encode($p, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };

    try {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) $json_out(['ok' => false, 'err' => 'bad_id'], 400);

        // ownership check (ha nincs org_id oszlop, fallback org-szűrés nélkül)
        try {
            $own = (int)$dbx->fetchColumn("SELECT COUNT(*) FROM activity_data WHERE id=? AND org_id=?", [$id, $orgId]);
        } catch (\Throwable $ignore) {
            $own = (int)$dbx->fetchColumn("SELECT COUNT(*) FROM activity_data WHERE id=?", [$id]);
        }
        if ($own === 0) $json_out(['ok' => false, 'err' => 'not_found'], 404);

        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM emissions_calc WHERE activity_id=?")->execute([$id]);
            $pdo->prepare("DELETE FROM activity_data WHERE id=?")->execute([$id]);

            if (method_exists($dbx, 'insert')) {
                $dbx->insert('audit_log', [
                    'user_id'   => $userId,
                    'action'    => 'delete_activity',
                    'entity'    => 'activity_data',
                    'entity_id' => $id,
                    'details'   => json_encode(['id' => $id], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                ]);
            }

            $pdo->commit();
            $json_out(['ok' => true]);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $json_out(['ok' => false, 'err' => 'server', 'msg' => $e->getMessage()], 500);
        }
    } catch (\Throwable $e) {
        $json_out(['ok' => false, 'err' => 'server', 'msg' => $e->getMessage()], 500);
    }
}

/* 11) Action -> modul handler útvonalak (POST) */
$action = (string)($_POST['action'] ?? '');
$map = [
    // inventory (űrlap mentése)
    'add_activity'     => BASE_PATH . '/app/dashboard/modules/inventory/handle.php',
    'inventory_create' => BASE_PATH . '/app/dashboard/modules/inventory/handle.php',
    'inventory_update' => BASE_PATH . '/app/dashboard/modules/inventory/handle.php',
    'inventory_delete' => BASE_PATH . '/app/dashboard/modules/inventory/handle.php',

    // targets
    'targets_upsert'   => BASE_PATH . '/app/dashboard/modules/targets/handle.php',

    // risks
    'risks_upsert'     => BASE_PATH . '/app/dashboard/modules/risks/handle.php',

    // suppliers
    'suppliers_upsert' => BASE_PATH . '/app/dashboard/modules/suppliers/handle.php',

    // audit (evidence upload)
    'audit_upsert'     => BASE_PATH . '/app/dashboard/modules/audit/handle.php',

    // ESRS export – központi handler
    'export_html'      => BASE_PATH . '/app/dashboard/report.php',
    'export_esrs_pdf'  => BASE_PATH . '/app/dashboard/report.php',
    'export_esrs_csv'  => BASE_PATH . '/app/dashboard/report.php',
];

$target = $map[$action] ?? '';
if ($target === '' || !is_file($target)) {
    $log("unknown action '{$action}', passthrough");
    return; // hagyjuk a dashboard.php-t renderelni
}

/* 12) Handler betöltése + tényleges meghívás */
$log("call handler for '{$action}' -> {$target}");
require $target;

// >>> I T T  A  L É N Y E G <<<
// Ha a handler fájl csak definiálta a module_handle()-t, itt futtatjuk le:
if (function_exists('module_handle')) {
    try {
        $log("invoke module_handle() for action={$action}");
        module_handle($action, $dbx, $userId, $orgId, $_POST, $_FILES);
        $log("module_handle() OK -> proceed redirect");
    } catch (\Throwable $e) {
        $log("module_handle() ERROR: " . $e->getMessage());
        $_SESSION['flash']['err'] = $e->getMessage();
    }
}

/* 13) Export kivételek – a handler már küldte a választ (PDF/CSV/HTML) */
$noRedirect = ['export_html','export_esrs_pdf','export_esrs_csv'];
if (in_array($action, $noRedirect, true)) {
    $log("{$action} -> no redirect (stream sent)");
    exit;
}

/* 14) Minden más akció: PRG redirect vissza a dashboardra */
if (!headers_sent()) {
    $back = strtok((string)($_SERVER['REQUEST_URI'] ?? ''), '#');
    if (!$back || !preg_match('~/public/.*dashboard\.php$~', $back)) {
        $back = '/co2web/public/dashboard.php';
    }
    header('Location: ' . $back);
}
$log('POST done -> redirect');
exit;
