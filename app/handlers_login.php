
<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/lib_validation.php'; // is_valid_email(), clean()

// Csak POST
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
  header('Location: ' . rtrim(SITE_URL, '/') . '/public/login.php');
  exit;
}

$route = 'login';
$ip    = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

/* ---------- CSRF ---------- */
if (!verify_csrf($route, $_POST['csrf'] ?? null)) {
  $_SESSION['login_error'] = 'Invalid CSRF token.';
  header('Location: ' . rtrim(SITE_URL, '/') . '/public/login.php');
  exit;
}

/* ---------- Botvédelem ---------- */
$antiOk = true;
if (!(defined('TESTING_MODE') && TESTING_MODE === true)) {
  $antiOk = anti_bot_ok($_POST ?? []);
}
if (!$antiOk) {
  $_SESSION['login_error'] = 'Submission rejected.';
  header('Location: ' . rtrim(SITE_URL, '/') . '/public/login.php');
  exit;
}

/* ---------- Rate limit ---------- */
if (too_many_attempts($pdo, $route, $ip, 900, 5)) {
  $_SESSION['login_error'] = 'Too many attempts. Please try again later.';
  header('Location: ' . rtrim(SITE_URL, '/') . '/public/login.php');
  exit;
}

/* ---------- Inputok ---------- */
$identifier = clean((string)($_POST['identifier'] ?? '')); // email vagy username
$pass       = (string)($_POST['password'] ?? '');

if ($identifier === '' || $pass === '') {
  record_attempt($pdo, $route, $ip, false);
  $_SESSION['login_error'] = 'Please fill in all fields.';
  header('Location: ' . rtrim(SITE_URL, '/') . '/public/login.php');
  exit;
}

/* ---------- User lekérés email VAGY username alapján ---------- */
try {
  if (strpos($identifier, '@') !== false && is_valid_email($identifier)) {
    $q = $pdo->prepare('
      SELECT id, email, username, password_hash, email_verified, twofa_method, twofa_enabled
      FROM users WHERE email = ? LIMIT 1
    ');
    $q->execute([$identifier]);
  } else {
    $q = $pdo->prepare('
      SELECT id, email, username, password_hash, email_verified, twofa_method, twofa_enabled
      FROM users WHERE username = ? LIMIT 1
    ');
    $q->execute([$identifier]);
  }
  $u = $q->fetch();

  // --- JELSZÓ ELLENŐRZÉS ---
  if (!$u || !password_verify($pass, (string)$u['password_hash'])) {
    record_attempt($pdo, $route, $ip, false);
    $_SESSION['login_error'] = 'Invalid credentials.';
    header('Location: ' . rtrim(SITE_URL, '/') . '/public/login.php');
    exit;
  }

  // kötelező a verifikált e-mail
  if ((int)$u['email_verified'] !== 1) {
    record_attempt($pdo, $route, $ip, false);
    $_SESSION['login_error'] = 'Please verify your email first, then try to sign in.';
    header('Location: ' . rtrim(SITE_URL, '/') . '/public/login.php');
    exit;
  }

  // >>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>
  //  REMEMBER DEVICE ELLENŐRZÉS – JELSZÓ OK UTÁN, 2FA ELŐTT
  //  Ha van érvényes r2fa cookie ezen az eszközön, átugorjuk a 2FA-t.
  // >>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>
  $userId = (int)$u['id'];

  if (defined('REMEMBER_2FA_ENABLED') && REMEMBER_2FA_ENABLED === true) {
    // a lib_cookie.php-ban van ez a függvény – bootstrap behúzza azt a fájlt
    if (r2fa_cookie_check_and_touch($userId, $pdo)) {
      // Skip 2FA – megbízható eszköz
      $_SESSION['uid']         = $userId;     // nálad az „azonnali belépés” is ezt használja
      $_SESSION['2fa_passed']  = true;        // opcionális jelző (védett oldalakhoz jól jön)
      record_attempt($pdo, $route, $ip, true);
      header('Location: ' . rtrim(SITE_URL, '/') . '/public/index.php');
      exit;
    }
  }
  // <<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<<

  /* ---------- 2FA szükséges? ---------- */
  $needs2fa = ((string)$u['twofa_method'] === 'email' && (int)$u['twofa_enabled'] === 1);

  if ($needs2fa) {
    // A jelenlegi 2FA oldalad SESSION-alapú: ott generáljuk és küldjük ki a kódot.
    $_SESSION['auth_user_id'] = $userId;
    $_SESSION['2fa_email']    = (string)$u['email'];

    // régi 2FA state takarítása
    unset(
      $_SESSION['twofa_code'],
      $_SESSION['twofa_next_resend'],
      $_SESSION['twofa_resend_cooldown'],
      $_SESSION['twofa_error'],
      $_SESSION['login_pending']
    );

    record_attempt($pdo, $route, $ip, true);
    header('Location: ' . rtrim(SITE_URL, '/') . '/public/2fa_verify.php');
    exit;
  }

  /* ---------- 2FA nélkül azonnali belépés ---------- */
  $_SESSION['uid'] = $userId;
  record_attempt($pdo, $route, $ip, true);
  header('Location: ' . rtrim(SITE_URL, '/') . '/public/index.php');
  exit;

} catch (Throwable $e) {
  error_log($e->getMessage());
  record_attempt($pdo, $route, $ip, false);
  $_SESSION['login_error'] = 'Server error.';
  header('Location: ' . rtrim(SITE_URL, '/') . '/public/login.php');
  exit;
}
