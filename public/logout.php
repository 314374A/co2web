<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php'; // betölti a configot, stb.

// Indítsd el, ha még nincs session
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// NE töröld az r2fa (remember device) sütit – ettől marad "megbízható" az eszköz

// Session-adatok törlése
$_SESSION = [];

// (Opcionális) a PHP saját session-sütijének törlése is mehet:
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'] ?? false, $p['httponly'] ?? true);
}

// Session lezárása
session_destroy();

// Vissza a login oldalra
header('Location: ' . rtrim(SITE_URL, '/') . '/public/login.php');
exit;
