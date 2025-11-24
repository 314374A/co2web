<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$userId = (int)($_SESSION['uid'] ?? 0);

// Csak bejelentkezve
if ($userId <= 0) {
    header('Location: ' . rtrim(SITE_URL, '/') . '/public/login.php');
    exit;
}

// Ha van r2fa cookie, töröljük a DB-ben a hozzátartozó trusted rekordot is
$raw = $_COOKIE[REMEMBER_2FA_COOKIE] ?? '';
if ($raw !== '') {
    $parts = explode('.', $raw, 2);
    if (count($parts) === 2) {
        [$payload, ] = $parts;
        $pv  = explode(':', $payload, 2);
        if (count($pv) === 2) {
            $sel = base64_decode($pv[0], true);
            if ($sel !== false) {
                $stmt = $pdo->prepare("DELETE FROM auth_trusted_devices WHERE user_id = :uid AND selector = :sel");
                $stmt->execute([':uid'=>$userId, ':sel'=>$sel]);
            }
        }
    }
}

// Cookie törlés
r2fa_cookie_clear();

// Vissza a profilra / loginra
header('Location: ' . rtrim(SITE_URL, '/') . '/public/login.php');
exit;
