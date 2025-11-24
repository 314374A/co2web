<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$uid = $_SESSION['uid'] ?? null;
if (!$uid) {
  header('Location: ' . SITE_URL . '/public/login.php');
  exit;
}

$csrf = csrf_token('enable2fa');
$err = '';
$ok  = '';

/* Ha már be van kapcsolva, mutassuk az állapotot */
$st = $pdo->prepare('SELECT totp_enabled FROM users WHERE id=?');
$st->execute([(int)$uid]);
$enabled = (int)$st->fetchColumn() === 1;

/* Secret előállítás (base32) */
function randomBase32(int $bytes = 20): string {
  $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  $bin = random_bytes($bytes);
  $bits = '';
  $out  = '';
  for ($i=0; $i<strlen($bin); $i++) {
    $bits .= str_pad(decbin(ord($bin[$i])), 8, '0', STR_PAD_LEFT);
    while (strlen($bits) >= 5) {
      $chunk = substr($bits, 0, 5);
      $bits = substr($bits, 5);
      $out .= $alphabet[bindec($chunk)];
    }
  }
  if (strlen($bits) > 0) {
    $out .= $alphabet[bindec(str_pad($bits, 5, '0', STR_PAD_RIGHT))];
  }
  return $out;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  if (!verify_csrf('enable2fa', $_POST['csrf'] ?? null)) {
    http_response_code(400); exit('Invalid CSRF');
  }

  /* Kikapcsolás */
  if (isset($_POST['disable'])) {
    $pdo->prepare('UPDATE users SET totp_enabled=0, totp_secret=NULL WHERE id=?')->execute([(int)$uid]);
    $ok = 'Two-factor authentication disabled.';
    $enabled = false;
  }

  /* Bekapcsolás (kód ellenőrzéssel) */
  if (isset($_POST['enable']) && isset($_POST['secret_b32'])) {
    $secretB32 = preg_replace('/[^A-Z2-7]/', '', strtoupper($_POST['secret_b32']));
    $code = trim($_POST['code'] ?? '');
    if (!preg_match('/^\d{6}$/', $code)) {
      $err = 'Enter the 6-digit code from your app.';
    } else {
      try {
        if (!totp_verify($secretB32, $code, 30, 1)) {
          $err = 'Wrong code. Make sure your phone time is correct.';
        } else {
          $enc = encrypt_secret($secretB32); // OpenSSL-es titkosítás
          $pdo->prepare('UPDATE users SET totp_secret=?, totp_enabled=1 WHERE id=?')
              ->execute([$enc, (int)$uid]);
          $ok = 'Two-factor authentication is now enabled.';
          $enabled = true;
        }
      } catch (\Throwable $e) {
        $err = 'Failed to enable 2FA.';
      }
    }
  }
}

/* Ha épp most szeretnénk bekapcsolni, generáljunk új secretet + QR-t */
$secretB32 = randomBase32();
$issuer    = rawurlencode(SITE_NAME);
$account   = rawurlencode('user-'.$uid); // ide teheted az emailt is
$otpauth   = "otpauth://totp/{$issuer}:{$account}?secret={$secretB32}&issuer={$issuer}&digits=6&period=30";
$qr        = 'https://api.qrserver.com/v1/create-qr-code/?size=210x210&data=' . urlencode($otpauth);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Enable 2FA</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <style>
    body{font-family:system-ui,Arial,sans-serif;max-width:720px;margin:40px auto;padding:0 16px}
    label{display:block;margin:12px 0 6px;font-weight:600}
    input,button{width:100%;padding:12px;border:1px solid #c9c9c9;border-radius:10px;box-sizing:border-box}
    button{margin-top:12px;background:#0a7cff;color:#fff;font-weight:700;border:0;cursor:pointer}
    .err{color:#b00020;margin-top:10px;font-weight:600}
    .ok{color:#0a8a00;margin-top:10px;font-weight:600}
    .row{display:grid;grid-template-columns:210px 1fr;gap:16px;align-items:start}
  </style>
</head>
<body>
  <h1>Two-factor authentication</h1>

  <?php if($ok):  ?><div class="ok"><?= htmlspecialchars($ok) ?></div><?php endif; ?>
  <?php if($err): ?><div class="err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

  <?php if($enabled): ?>
    <p>2FA is currently <b>enabled</b> on your account.</p>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
      <button name="disable" value="1" style="background:#b00020">Disable 2FA</button>
    </form>
  <?php else: ?>
    <p>Scan this QR code with Google Authenticator (or enter the secret manually), then type the 6-digit code.</p>

    <div class="row">
      <img src="<?= htmlspecialchars($qr) ?>" alt="QR" width="210" height="210">
      <div>
        <label>Secret (Base32)
          <input value="<?= htmlspecialchars($secretB32) ?>" readonly>
        </label>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
          <input type="hidden" name="secret_b32" value="<?= htmlspecialchars($secretB32, ENT_QUOTES) ?>">

          <label>6-digit code from app
            <input name="code" inputmode="numeric" pattern="\d{6}" required placeholder="123456">
          </label>
          <button name="enable" value="1">Enable 2FA</button>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <p style="margin-top:20px">
    <a href="<?= SITE_URL ?>/public/index.php">Back to home</a>
  </p>
</body>
</html>
