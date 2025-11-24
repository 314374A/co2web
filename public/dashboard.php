<?php
declare(strict_types=1);

// -------------------------------------------------------------
// Bootstrap
// -------------------------------------------------------------
require_once __DIR__ . '/../app/bootstrap.php';

// -------------------------------------------------------------
// I18n guard
// -------------------------------------------------------------
$i18nFile = __DIR__ . '/../app/i18n.php';
if (!function_exists('t') && is_file($i18nFile)) {
    require_once $i18nFile;
}

// -------------------------------------------------------------
// Korai POST – kizárólag add_activity (PRG)
// -------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'add_activity') {

    $handler = __DIR__ . '/../app/dashboard/modules/inventory/handle.php';
    if (!is_file($handler)) {
        http_response_code(500);
        echo 'Missing handler: app/dashboard/modules/inventory/handle.php';
        exit;
    }

    require_once $handler;
    if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }

    $uid = (int)($_SESSION['user']['id'] ?? $_SESSION['user_id'] ?? 0);
    $oid = (int)($_SESSION['org_id'] ?? 0);

    try {
        module_handle('add_activity', db(), $uid, $oid, $_POST, $_FILES);
        $_SESSION['flash']['ok'] = 'Activity saved successfully.';
        header('Location: ' . strtok((string)($_SERVER['REQUEST_URI'] ?? '/co2web/public/dashboard.php'), '#'));
        exit;
    } catch (Throwable $e) {
        $_SESSION['flash']['error'] = $e->getMessage();
        @file_put_contents(
            rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/period_debug.log',
            '[' . date('Y-m-d H:i:s') . '] EX: ' . $e->getMessage() . "\n",
            FILE_APPEND
        );
        header('Location: ' . strtok((string)($_SERVER['REQUEST_URI'] ?? '/co2web/public/dashboard.php'), '#'));
        exit;
    }
}

// -------------------------------------------------------------
// Kötelező helpek
// -------------------------------------------------------------
foreach (['require_login','csrf_token','csrf_validate','db'] as $fn) {
    if (!function_exists($fn)) {
        http_response_code(500);
        echo "Missing core function: {$fn}()";
        exit;
    }
}

require_login();

// -------------------------------------------------------------
// Közös kontextus
// -------------------------------------------------------------
require_once __DIR__ . '/../app/dashboard/context.php';

// -------------------------------------------------------------
// Fejléc + CSRF meta
// -------------------------------------------------------------
if (!defined('SITE_NAME')) define('SITE_NAME', 'CO₂ Web');
$pageTitle = 'Dashboard · ' . SITE_NAME;
require __DIR__ . '/_header.php';

if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
$CSRF = $_SESSION['dash'] ?? ($_SESSION['CSRF_DASH'] ?? '');
?>
<meta name="csrf-dash" content="<?= htmlspecialchars((string)$CSRF, ENT_QUOTES) ?>">

<?php
// -------------------------------------------------------------
// Globális JS konfig (ROBUSZTUS útvonal-feloldással)
// -------------------------------------------------------------
// /co2web/public
$PUBLIC_BASE = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), "/\\");
// /co2web
$ROOT_BASE   = preg_replace('#/public$#','',$PUBLIC_BASE);

// API és assetek (NINCS verzió query a fájlnéven)
$apiPath  = $PUBLIC_BASE . '/dashboard_api.php';
$TREND_JS = $ROOT_BASE   . '/app/dashboard/assets/trend_unified.js';
?>
<script>
  // Front-end globálok
  window.DASH_API      = <?= json_encode($apiPath, JSON_UNESCAPED_SLASHES) ?>;
  window.DASH_DATA_API = window.DASH_API;
  window.DASH_CSRF     = <?= json_encode($ctx['CSRF_DASH'] ?? '') ?>;
  window.DASH_TYPES    = { day:'day', week:'week', month:'month', year:'month' };
</script>

<?php
// -------------------------------------------------------------
// STYLE modulok (libek + saját JS/CSS)
// -------------------------------------------------------------
require __DIR__ . '/../app/dashboard/modules/style/view.php';

// -------------------------------------------------------------
// Tartalom modulok
// -------------------------------------------------------------
require __DIR__ . '/../app/dashboard/modules/hero/view.php';
require __DIR__ . '/../app/dashboard/modules/trend_unified/view.php';

$bdView = __DIR__ . '/../app/dashboard/modules/breakdown/view.php';
if (is_file($bdView)) require $bdView;

require __DIR__ . '/../app/dashboard/modules/tabs/view.php';
require __DIR__ . '/../app/dashboard/modules/inventory/view.php';
require __DIR__ . '/../app/dashboard/modules/kpi/view.php';
require __DIR__ . '/../app/dashboard/modules/targets/view.php';
require __DIR__ . '/../app/dashboard/modules/risks/view.php';
require __DIR__ . '/../app/dashboard/modules/suppliers/view.php';
require __DIR__ . '/../app/dashboard/modules/methods/view.php';
require __DIR__ . '/../app/dashboard/modules/audit/view.php';
require __DIR__ . '/../app/dashboard/modules/report/view.php';
?>

<!-- Anchor-stop (megfogja a href="#...") -->
<script>
(function () {
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href^="#"]') : null;
    if (a) { e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation(); }
  }, true);
  window.addEventListener('hashchange', function (e) { e.preventDefault(); e.stopImmediatePropagation(); }, true);
})();
</script>

<!-- Trend modul JS — EGYSZER, HELYES gyökér-útvonalról -->
<script src="<?= htmlspecialchars($TREND_JS, ENT_QUOTES) ?>" defer></script>

<?php require __DIR__ . '/_footer.php'; ?>
