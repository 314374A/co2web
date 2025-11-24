<?php
// public/2fa_setup.php
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';
if (!function_exists('require_login')) { echo '❌'; exit; }
require_login();

$pdo = db()->pdo();
$uid = (int)($_SESSION['user']['id'] ?? 0);

// 2FA lib (a projektedben: app/lib_2fa.php)
if (!function_exists('totp_generate_secret')) {
  // minimál fallback (32 hex random, kompatibilis saját libeddel)
  function totp_generate_secret(): string { return bin2hex(random_bytes(10)); }
  function totp_build_uri(string $secret, string $label): string {
    $issuer = rawurlencode('CO2 Web');
    $labelE = rawurlencode($label);
    return "otpauth://totp/{$labelE}?secret={$secret}&issuer={$issuer}&digits=6&period=30";
  }
  function totp_verify(string $secret, string $code): bool {
    // ha van saját libed, cseréld erre; fallback-ként mindig false (inkább kérje újra)
    return false;
  }
}

// ha még nincs secret, generálunk
$st = $pdo->prepare('SELECT two_factor_secret, two_factor_enabled, email FROM users WHERE id=?');
$st->execute([$uid]);
$me = $st->fetch() ?: [];
$secret = (string)($me['two_factor_secret'] ?? '');

if ($secret === '') {
  $secret = totp_generate_secret();
  $pdo->prepare('UPDATE users SET two_factor_secret=?, two_factor_enabled=0 WHERE id=?')->execute([$secret,$uid]);
}

$label = ($me['email'] ?? ('user'.$uid)).'@CO2-Web';
$otpauth = totp_build_uri($secret, $label);
?>
<h2>Two-Factor Authentication (TOTP)</h2>
<p>Scan this QR in Google Authenticator / Authy, then enter the 6-digit code.</p>
<p><img src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=<?= urlencode($otpauth) ?>" alt="QR"></p>

<form method="post">
  <input name="code" placeholder="123456" pattern="\d{6}" required>
  <label><input type="checkbox" name="remember" value="1"> Remember this device</label>
  <button type="submit">Enable 2FA</button>
</form>
<?php
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
  $code = trim((string)($_POST['code'] ?? ''));
  if ($code === '') { echo '❌ Code required'; exit; }

  // ha van saját lib, használd azt
  $ok = function_exists('totp_verify') ? totp_verify($secret, $code) : false;
  if (!$ok) { echo '❌ Invalid code'; exit; }

  $pdo->prepare('UPDATE users SET two_factor_enabled=1 WHERE id=?')->execute([$uid]);

  // remember device cookie (project lib: r2fa_cookie_set)
  if (!empty($_POST['remember']) && function_exists('r2fa_cookie_set')) {
    r2fa_cookie_set($uid, $pdo);
  }

  echo '✅ 2FA enabled.';
}
