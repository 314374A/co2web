<?php
// app/bootstrap.php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

/* ------------------------------------------------------------
   DEV LOG / ERROR REPORTING
------------------------------------------------------------ */
if (defined('TESTING_MODE') && TESTING_MODE === true) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}

/* ------------------------------------------------------------
   LOCALE / ENCODING / TIMEZONE (Windows-safe defaults)
------------------------------------------------------------ */
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}
if (!ini_get('date.timezone')) {
    // Próbáljuk a rendszer időzónát, különben Budapest
    $tz = ini_get('date.timezone');
    if (!$tz) {
        // Windows alatt a SYSTEM időzóna a legkisebb meglepetés
        // Ha nem sikerül, fallback Budapest
        try {
            @date_default_timezone_set(@date_default_timezone_get());
        } catch (\Throwable $e) {
            date_default_timezone_set('Europe/Budapest');
        }
    } else {
        date_default_timezone_set($tz);
    }
}

/* ------------------------------------------------------------
   SESSION & CSRF
------------------------------------------------------------ */
if (!defined('CSRF_TTL')) define('CSRF_TTL', 2 * 60 * 60); // 2h idle window

if (session_status() !== PHP_SESSION_ACTIVE) {
    $life = (int)CSRF_TTL;
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.gc_maxlifetime', (string)$life);
    session_start();
    $_SESSION['_last_activity'] ??= time();
}

$life = (int)CSRF_TTL;
if (isset($_SESSION['_last_activity']) && (time() - (int)$_SESSION['_last_activity'] > $life)) {
    session_unset();
    session_destroy();
    session_start();
}
$_SESSION['_last_activity'] = time();

/* ------------------------------------------------------------
   PATHS / AUTOLOAD
------------------------------------------------------------ */
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/config/config.php';
require_once BASE_PATH . '/vendor/autoload.php';
require_once BASE_PATH . '/app/lib_security.php';
require_once BASE_PATH . '/app/lib_validation.php';
require_once BASE_PATH . '/app/lib_cookie.php';

/* ------------------------------------------------------------
   OPTIONAL TOTP LIB
------------------------------------------------------------ */
$totpLib = BASE_PATH . '/app/lib_2fa.php';
if (is_file($totpLib)) {
    require_once $totpLib;
}

/* ------------------------------------------------------------
   PDO + DB helper
------------------------------------------------------------ */
try {
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    // Biztonság kedvéért egységesítsük a MySQL session környezetet
    $pdo->exec("SET NAMES utf8mb4");
    // Dátumoknál a legkevesebb meglepetés: SYSTEM, mert DATE típusnál úgyis zónátlan napot tárolunk
    $pdo->exec("SET time_zone = 'SYSTEM'");
    // Szigorúbb hibák, de engedjük a gyakori sémát
    $pdo->exec("SET sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
} catch (Throwable $e) {
    http_response_code(500);
    echo '<pre>DB connection error: ' . htmlspecialchars($e->getMessage()) . "\n";
    echo 'DSN: ' . htmlspecialchars($dsn ?? '') . '</pre>';
    exit;
}

/* =======================================================================
   LIGHTWEIGHT DB WRAPPER
======================================================================= */
class DBX {
    private PDO $pdo;
    public function __construct(PDO $pdo) { $this->pdo = $pdo; }

    public function fetchColumn(string $sql, array $params = []): mixed {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    public function fetchAll(string $sql, array $params = []): array {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function insert(string $table, array $data): bool {
        $cols   = array_keys($data);
        $place  = array_map(fn($c)=>":$c", $cols);
        $sql    = "INSERT INTO `$table` (".implode(',', $cols).") VALUES (".implode(',', $place).")";
        $stmt   = $this->pdo->prepare($sql);
        return $stmt->execute($data);
    }

    /** Általános nem-select futtatás (DELETE/UPDATE/DDL, stb.) */
    public function execute(string $sql, array $params = []): bool {
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /** Kényelmi update */
    public function update(string $table, array $data, string $where, array $params = []): bool {
        $sets = [];
        foreach ($data as $k => $v) $sets[] = "`$k` = :set_$k";
        $sql = "UPDATE `$table` SET ".implode(', ', $sets)." WHERE $where";
        $stmt = $this->pdo->prepare($sql);
        foreach ($data as $k=>$v) $stmt->bindValue(":set_$k", $v);
        foreach ($params as $k=>$v) $stmt->bindValue(is_int($k)?$k+1:$k, $v);
        return $stmt->execute();
    }

    /** Kényelmi delete */
    public function delete(string $table, string $where, array $params = []): bool {
        $sql = "DELETE FROM `$table` WHERE $where";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    public function lastInsertId(): string|false {
        return $this->pdo->lastInsertId();
    }

    public function pdo(): PDO { return $this->pdo; }
}

/* Global DBX accessor */
$DBX = new DBX($pdo);
if (!function_exists('db')) {
    function db(): DBX {
        global $DBX;
        return $DBX;
    }
}

/* ------------------------------------------------------------
   URL / REDIRECT helpers
------------------------------------------------------------ */
if (!function_exists('base_url')) {
    function base_url(string $path = ''): string {
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
        if ($base === '' || $base === '.') $base = '/';
        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('safe_redirect')) {
    function safe_redirect(string $localPath, array $query = []): void {
        $url = base_url($localPath);
        if ($query) {
            $qs = http_build_query($query);
            $url .= (str_contains($url, '?') ? '&' : '?') . $qs;
        }
        header('Location: ' . $url);
        exit;
    }
}

/* ------------------------------------------------------------
   AUTH + CSRF
------------------------------------------------------------ */
if (!function_exists('is_logged_in')) {
    function is_logged_in(): bool {
        if (!empty($_SESSION['user']['id'])) return true;
        if (!empty($_SESSION['uid'])) {
            $_SESSION['user']['id'] = (int)$_SESSION['uid'];
            return true;
        }
        return false;
    }
}

if (!function_exists('require_login')) {
    function require_login(): void {
        if (!is_logged_in()) {
            $next = $_SERVER['REQUEST_URI'] ?? base_url('dashboard.php');
            safe_redirect('login.php', ['next' => $next]);
        }
    }
}

/* ---- CSRF helpers ---- */
if (!function_exists('csrf_token')) {
    function csrf_token(string $form): string {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $_SESSION['_csrf']    ??= [];
        $_SESSION['_csrf_ts'] ??= [];
        if (empty($_SESSION['_csrf'][$form])) {
            $_SESSION['_csrf'][$form]    = bin2hex(random_bytes(32));
            $_SESSION['_csrf_ts'][$form] = time();
        }
        return $_SESSION['_csrf'][$form];
    }
}

if (!function_exists('csrf_validate')) {
    function csrf_validate(string $form, ?string $token, int $ttl = CSRF_TTL): bool {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $sess = $_SESSION['_csrf'][$form]    ?? null;
        $ts   = $_SESSION['_csrf_ts'][$form] ?? null;
        if (!$sess || !$ts || !$token) return false;
        if (!hash_equals($sess, (string)$token)) return false;
        if ($ttl > 0 && (time() - (int)$ts) > $ttl) return false;
        $_SESSION['_csrf_ts'][$form] = time(); // sliding
        return true;
    }
}

if (!function_exists('verify_csrf')) {
    function verify_csrf(string $form, ?string $token): bool {
        return function_exists('csrf_validate')
            ? csrf_validate($form, $token)
            : false;
    }
}

/* ------------------------------------------------------------
   EMAIL 2FA HELPER – változatlan
------------------------------------------------------------ */
if (!defined('LIB_EMAIL2FA_LOADED')) {
    define('LIB_EMAIL2FA_LOADED', true);
    // ... (a teljes 2FA blokkod változatlanul maradhat)
}
