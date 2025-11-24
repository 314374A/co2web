<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use PHPMailer\PHPMailer\PHPMailer;

const DEV_SHOW_2FA_CODE = false;

// -- kis segítő: 2FA e-mail küldés
function send_twofa_mail(string $to, string $code): void {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = defined('SMTP_PORT') ? SMTP_PORT : 587;
    $mail->CharSet    = 'UTF-8';
    $mail->setFrom(SMTP_FROM, SMTP_NAME);
    $mail->addAddress($to);
    $mail->isHTML(true);
    $mail->Subject = 'Your 2FA code';
    $mail->Body    = '<p>Your 2FA code:</p><p style="font-size:24px"><b>' . htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</b></p>';
    $mail->AltBody = "Your 2FA code: $code";
    $mail->send();
}

// -- cache tiltás
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// -- INIT: GET első megnyitás
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !isset($_GET['resend'])) {
    $email = $_SESSION['2fa_email'] ?? null;
    if (!$email) {
        $_SESSION['twofa_error'] = 'Session expired. Please log in again.';
        header('Location: login.php');
        exit;
    }
    if (empty($_SESSION['twofa_code'])) {
        $code = (string)random_int(100000, 999999);
        $_SESSION['twofa_code'] = $code;
        $_SESSION['twofa_next_resend'] = time() + 60;
        $_SESSION['twofa_resend_cooldown'] = 60;
        try {
            send_twofa_mail($email, $code);
        } catch (Throwable $e) {
            error_log('[2FA INIT SEND] ' . $e->getMessage());
            if (!DEV_SHOW_2FA_CODE) {
                $_SESSION['twofa_error'] = 'Could not send the 2FA code. Please try again later.';
            }
        }
    }
}

// -- RESEND: POST ?resend=1 (AJAX)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_GET['resend'])) {
    header('Content-Type: application/json; charset=utf-8');
    $email = $_SESSION['2fa_email'] ?? null;
    if (!$email) {
        echo json_encode(['ok' => false, 'error' => 'No session']);
        exit;
    }
    $now  = time();
    $next = (int)($_SESSION['twofa_next_resend'] ?? 0);
    if ($now < $next) {
        echo json_encode(['ok' => false, 'error' => 'Cooldown', 'cooldown' => $next - $now]);
        exit;
    }
    $code = (string)random_int(100000, 999999);
    $_SESSION['twofa_code'] = $code;
    $_SESSION['twofa_next_resend'] = $now + 60;
    $_SESSION['twofa_resend_cooldown'] = 60;
    try {
        send_twofa_mail($email, $code);
        echo json_encode(['ok' => true, 'cooldown' => 60]);
    } catch (Throwable $e) {
        error_log('[2FA RESEND] ' . $e->getMessage());
        echo json_encode(['ok' => false, 'error' => 'Mailer error']);
    }
    exit;
}

// -- VERIFY: POST form beküldés
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !isset($_GET['resend'])) {
    $code = preg_replace('/\D+/', '', (string)($_POST['code'] ?? ''));
    if (strlen($code) !== 6) {
        $_SESSION['twofa_error'] = 'Invalid code format.';
        header('Location: 2fa_verify.php');
        exit;
    }
    if (!isset($_SESSION['twofa_code']) || $code !== $_SESSION['twofa_code']) {
        $_SESSION['twofa_error'] = 'Incorrect code.';
        header('Location: 2fa_verify.php');
        exit;
    }

    // SIKER: véglegesítsd a login-t
    $uid = (int)($_SESSION['auth_user_id'] ?? 0);
    if ($uid) {
        $_SESSION['uid'] = $uid;
        $_SESSION['2fa_passed'] = true;

        // ✅ Emlékezzen erre az eszközre – csak ha be van pipálva
        if (!empty($_POST['remember_device'])) {
            // r2fa_cookie_set: app/lib_cookie.php-ban definiálva, bootstrap tölti be
            r2fa_cookie_set($uid, $pdo);
        }
    }

    // takarítás
    unset(
        $_SESSION['auth_user_id'],
        $_SESSION['2fa_email'],
        $_SESSION['twofa_code'],
        $_SESSION['twofa_next_resend'],
        $_SESSION['twofa_resend_cooldown'],
        $_SESSION['twofa_error']
    );

    // redirect a védett oldalra
    header('Location: dashboard.php'); // vagy index.php
    exit;
}

// -- nézet
$twofaErr = $_SESSION['twofa_error'] ?? '';
unset($_SESSION['twofa_error']);

require __DIR__ . '/_header.php';
?>
<link rel="stylesheet" href="css/style.css">
<div class="page-wrap narrow">
  <h1 class="twofa-title">Enter 2FA code</h1>
  <p class="twofa-lead">
    We sent a 6-digit code to
    <b><?= htmlspecialchars((string)($_SESSION['2fa_email'] ?? 'your email'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></b>.
    Enter it below.
    <?php if (DEV_SHOW_2FA_CODE && !empty($_SESSION['twofa_code'])): ?>
      <br><small class="hint">DEV: current 2FA code is
        <b><?= htmlspecialchars((string)$_SESSION['twofa_code'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></b></small>
    <?php endif; ?>
  </p>

  <form method="post" action="2fa_verify.php" id="twofaForm" novalidate>
    <div class="twofa-row">
      <label for="code">6-digit code</label>
      <input class="twofa-input" id="code" name="code" inputmode="numeric"
             autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6"
             placeholder="______" required>
      <button class="twofa-btn" type="submit" id="btnVerify">Verify</button>
    </div>

    <!-- ✅ Remember device pipa -->
    <div class="twofa-row" style="margin-top:10px">
      <label style="display:flex; gap:8px; align-items:center;">
        <input type="checkbox" name="remember_device" value="1">
        <span>Remember this device (<?= (int)REMEMBER_2FA_TTL_DAYS ?> day<?= (int)REMEMBER_2FA_TTL_DAYS === 1 ? '' : 's' ?>)</span>
      </label>
    </div>

    <div id="twofaErr" class="twofa-err" <?= $twofaErr ? '' : 'hidden' ?>>
      <?= htmlspecialchars((string)$twofaErr, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
    </div>

    <p style="margin-top:12px">
      <a class="twofa-link" href="login.php">&larr; Back to login</a>
    </p>

    <p style="margin-top:14px">
      <button class="twofa-btn" type="button" id="btnResend">Resend code</button>
      <span id="resendHint" class="hint" style="margin-left:8px"></span>
    </p>
  </form>
</div>

<script>
// --- fix: mindig pontos URL-re küldjük a kérést (nem a gyökérre!) ---
const RESEND_URL = new URL('2fa_verify.php?resend=1', window.location.href).toString();

const code = document.getElementById('code');
const err  = document.getElementById('twofaErr');
const form = document.getElementById('twofaForm');

function sanitize(v){ return String(v||'').replace(/\D+/g,'').slice(0,6); }

code.addEventListener('input', () => {
  const clean = sanitize(code.value);
  if (code.value !== clean) code.value = clean;
  if (code.value.length === 6) document.getElementById('btnVerify')?.focus();
});

code.addEventListener('paste', (e) => {
  e.preventDefault();
  const text = (e.clipboardData || window.clipboardData).getData('text');
  code.value = sanitize(text);
});

form.addEventListener('submit', (e) => {
  err.hidden = true;
  err.textContent = '';
  code.value = sanitize(code.value);
  if (code.value.length !== 6) {
    e.preventDefault();
    err.textContent = 'Please enter the 6-digit code (numbers only).';
    err.hidden = false;
    code.focus();
  }
});

// --- Resend + visszaszámláló ---
const btnResend  = document.getElementById('btnResend');
const resendHint = document.getElementById('resendHint');
let cooldown = (<?= (int)($_SESSION['twofa_resend_cooldown'] ?? 0) ?>) || 0;

(function tick(){
  if (cooldown > 0) {
    btnResend.disabled = true;
    resendHint.textContent = `You can resend in ${cooldown--}s`;
    setTimeout(tick, 1000);
  } else {
    btnResend.disabled = false;
    resendHint.textContent = '';
  }
})();

btnResend.addEventListener('click', async () => {
  btnResend.disabled = true;
  resendHint.textContent = 'Sending…';
  try {
    const res  = await fetch(RESEND_URL, { method:'POST', credentials:'same-origin' });
    const data = await res.json();
    if (!res.ok || !data || !data.ok) throw new Error((data && data.error) || 'Failed');

    cooldown = data.cooldown ?? 60;
    (function tick(){
      if (cooldown > 0) {
        btnResend.disabled = true;
        resendHint.textContent = `You can resend in ${cooldown--}s`;
        setTimeout(tick, 1000);
      } else {
        btnResend.disabled = false;
        resendHint.textContent = '';
      }
    })();

    resendHint.textContent = 'Code resent. Check your email.';
  } catch(e) {
    resendHint.textContent = 'Could not resend: ' + (e && e.message ? e.message : 'Try again later.');
    btnResend.disabled = false;
  }
});
</script>
<?php require __DIR__ . '/_footer.php'; ?>
