<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

require_once __DIR__ . '/../app/bootstrap.php';

// kis helper az i18n-hez – NEM adunk 2. paramétert a t()-nek!
function tr(string $key, string $fallback): string {
    if (function_exists('t')) {
        return t($key);   // lang/en.php vagy lang/de.php alapján
    }
    return $fallback;     // ha valamiért nincs t(), akkor fallback
}

// page title for header
$pageTitle = tr('forgot.title', 'Forgot password') . ' · ' . SITE_NAME;

// Ha a SITE_URL https, akkor erőltetjük a https-t
if (stripos((string)SITE_URL, 'https://') === 0) {
    if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
        $redirect = 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        header('Location: ' . $redirect);
        exit;
    }
}

$cooldownSeconds = 0; // ezt fogjuk használni a visszaszámlálóhoz

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF ellenőrzés – ugyanaz a minta, mint a login/register handlerben
    $formName = 'forgot_password';
    $csrf     = (string)($_POST['csrf'] ?? '');
    $formTs   = (int)($_POST['form_ts'] ?? 0); // opcionális anti-bot

    if (!verify_csrf($formName, $csrf)) {
        die('CSRF error / CSRF-Fehler');
    }

    // rate limit paraméterek
    $IP_LIMIT_PER_HOUR   = 60; // ennyi reset kérés / óra / IP
    $EMAIL_COOLDOWN_SEC  = 60; // ugyanarra az e-mailre 60 mp-enként

    $ip    = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $email = trim((string)($_POST['email'] ?? ''));

    /** @var PDO $pdo */
    global $pdo;

    if ($email === '') {
        $msg = tr('forgot.msg_email_required', 'Please enter your e-mail address.');
    } else {

        // 1) IP alapú limit (óránkénti maximum)
        $sqlIpRate = "SELECT COUNT(*) AS cnt
                      FROM password_reset_rate
                      WHERE ip = :ip
                        AND created_at > (NOW() - INTERVAL 1 HOUR)";
        $stmtIpRate = $pdo->prepare($sqlIpRate);
        $stmtIpRate->execute([':ip' => $ip]);
        $ipRow = $stmtIpRate->fetch();
        $ipCnt = $ipRow ? (int)$ipRow['cnt'] : 0;

        if ($ipCnt >= $IP_LIMIT_PER_HOUR) {
            // túl sok kérés erről az IP-ről – semleges üzenet
            $msg = tr(
                'forgot.msg_sent',
                'If an account exists for this e-mail address, we have sent a password reset link.'
            );
            $cooldownSeconds = $EMAIL_COOLDOWN_SEC;
        } else {

            // 2) e-mail alapú cooldown (60 mp)
            $sqlEmailCooldown = "SELECT COUNT(*) AS cnt
                                 FROM password_reset_rate
                                 WHERE email = :email
                                   AND created_at > (NOW() - INTERVAL 60 SECOND)";
            $stmtEmailCooldown = $pdo->prepare($sqlEmailCooldown);
            $stmtEmailCooldown->execute([':email' => $email]);
            $emailRow = $stmtEmailCooldown->fetch();
            $emailCnt = $emailRow ? (int)$emailRow['cnt'] : 0;

            if ($emailCnt >= 1) {
                // ugyanarra az e-mailre az elmúlt 60 mp-ben már kértek resetet
                $msg = tr(
                    'forgot.msg_sent',
                    'If an account exists for this e-mail address, we have sent a password reset link.'
                );
                $cooldownSeconds = $EMAIL_COOLDOWN_SEC;
            } else {

                // 3) próbálkozás logolása (IP + email)
                $stmtInsertRate = $pdo->prepare(
                    "INSERT INTO password_reset_rate (ip, email) VALUES (:ip, :email)"
                );
                $stmtInsertRate->execute([
                    ':ip'    => $ip,
                    ':email' => $email,
                ]);

                // 4) user keresése
                $sqlUser = "SELECT id FROM users WHERE email = :email LIMIT 1";
                $stmtUser = $pdo->prepare($sqlUser);
                $stmtUser->execute([':email' => $email]);
                $user = $stmtUser->fetch();

                if ($user) {
                    $userId = (int)$user['id'];

                    // régi tokenek törlése
                    $stmtDel = $pdo->prepare(
                        "DELETE FROM password_resets WHERE user_id = :uid"
                    );
                    $stmtDel->execute([':uid' => $userId]);

                    // új token
                    $token     = bin2hex(random_bytes(32));
                    $expiresAt = (new DateTimeImmutable('+1 hour'))->format('Y-m-d H:i:s');

                    $stmtIns = $pdo->prepare(
                        "INSERT INTO password_resets (user_id, token, expires_at) 
                         VALUES (:uid, :token, :exp)"
                    );
                    $stmtIns->execute([
                        ':uid'   => $userId,
                        ':token' => $token,
                        ':exp'   => $expiresAt,
                    ]);

                    // reset link
                    $SITE = rtrim((string)SITE_URL, '/');
                    $link = $SITE . '/public/reset_password.php?token=' . urlencode($token);

                    $subject  = 'Password reset / Passwort zurücksetzen';
                    $safeLink = htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                    // HTML törzs – kattintható gombbal + linkkel
                    $bodyHTML = '
<p>Hello,</p>

<p>Someone (hopefully you) has requested a password reset for this e-mail address.</p>

<p>
  <a href="' . $safeLink . '"
     style="background:#4a89dc;color:#ffffff;padding:10px 16px;text-decoration:none;
            border-radius:4px;display:inline-block;font-weight:bold;">
     Click here to reset your password
  </a>
</p>

<p>If the button does not work, copy and paste this link into your browser:</p>
<p><a href="' . $safeLink . '">' . $safeLink . '</a></p>

<p>If it was not you, you can safely ignore this e-mail.</p>

<hr>

<p>Jemand (hoffentlich du) hat eine Zurücksetzung des Passworts für diese E-Mail-Adresse angefordert.</p>

<p>
  <a href="' . $safeLink . '"
     style="background:#4a89dc;color:#ffffff;padding:10px 16px;text-decoration:none;
            border-radius:4px;display:inline-block;font-weight:bold;">
     Passwort jetzt zurücksetzen
  </a>
</p>

<p>Falls der Button nicht funktioniert, kopiere bitte diesen Link in deinen Browser:</p>
<p><a href="' . $safeLink . '">' . $safeLink . '</a></p>

<p>Wenn du diese Anfrage nicht gestellt hast, kannst du diese E-Mail einfach ignorieren.</p>
';

                    // Plain text fallback
                    $bodyTxt = "Hello,\n\n"
                             . "Someone (hopefully you) has requested a password reset for this e-mail address.\n"
                             . "If it was you, use the link below to set a new password:\n\n"
                             . $link . "\n\n"
                             . "If it was not you, you can safely ignore this e-mail.\n\n"
                             . "-----------------------------\n\n"
                             . "Jemand (hoffentlich du) hat eine Zurücksetzung des Passworts für diese E-Mail-Adresse angefordert.\n"
                             . "Wenn du das warst, nutze den folgenden Link, um ein neues Passwort zu setzen:\n\n"
                             . $link . "\n\n"
                             . "Wenn du diese Anfrage nicht gestellt hast, kannst du diese E-Mail einfach ignorieren.\n";

                    // E-mail küldés
                    try {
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
                        $mail->addAddress($email);
                        $mail->Subject = $subject;
                        $mail->isHTML(true);
                        $mail->Body    = $bodyHTML;
                        $mail->AltBody = $bodyTxt;

                        $mail->send();
                    } catch (MailerException $e) {
                        if (defined('TESTING_MODE') && TESTING_MODE === true) {
                            $msg = 'Mail error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                        }
                    }
                }

                // ha idáig eljutottunk, akkor is ugyanaz a semleges üzenet megy
                if (empty($msg)) {
                    $msg = tr(
                        'forgot.msg_sent',
                        'If an account exists for this e-mail address, we have sent a password reset link.'
                    );
                }

                // cooldown beállítása a frontendre (1 perc)
                $cooldownSeconds = $EMAIL_COOLDOWN_SEC;
            }
        }
    }
}
// Submit gomb felirat – ha már volt kérés (cooldown fut), akkor "E-mail újraküldése"
$submitKey = $cooldownSeconds > 0
    ? 'forgot.submit_resend'
    : 'forgot.submit';

$submitFallback = $cooldownSeconds > 0
    ? 'Resend e-mail / E-Mail erneut senden'
    : 'Reset password / Passwort zurücksetzen';

// CSRF token a formhoz
$formName  = 'forgot_password';
$csrfToken = csrf_token($formName);
$formTs    = time();

require __DIR__ . '/_header.php';
?>
<link rel="stylesheet" href="css/style.css">

<div class="page-wrap">
  <h1><?= htmlspecialchars(tr('forgot.heading', 'Forgot password / Passwort zurücksetzen'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>

  <?php if (!empty($msg)): ?>
    <div class="info" style="margin:12px 0;">
      <?= htmlspecialchars($msg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <?php if ($cooldownSeconds > 0): ?>
    <?php
      $cdPrefix = tr('forgot.cooldown_prefix', 'You can request a new reset e-mail in');
      $cdSuffix = tr('forgot.cooldown_suffix', 'seconds.');
    ?>
    <div id="cooldown-box" data-seconds="<?= (int)$cooldownSeconds ?>" style="margin:12px 0;">
      <button type="button"
              id="cooldown-button"
              disabled
              style="width:100%;
                     padding:12px 16px;
                     border:none;
                     border-radius:6px;
                     background:#e53935;
                     color:#ffffff;
                     font-weight:600;
                     cursor:not-allowed;">
        <?= htmlspecialchars($cdPrefix, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
        <span id="cooldown-seconds"><?= (int)$cooldownSeconds ?></span>
        <?= htmlspecialchars($cdSuffix, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
      </button>
    </div>
  <?php endif; ?>

  <form method="post" novalidate id="forgot-form">
    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <input type="hidden" name="form_ts" value="<?= (int)$formTs ?>">

    <label>
      <?= htmlspecialchars(tr('forgot.email_label', 'E-mail / E-Mail'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
      <input type="email"
             name="email"
             required
             placeholder="you@example.com"
             autocomplete="email">
    </label>

    <?php
      // melyik felirat menjen a gombra
      if ($cooldownSeconds > 0) {
          $btnKey     = 'forgot.submit_resend';
          $btnDefault = 'Resend e-mail';
      } else {
          $btnKey     = 'forgot.submit';
          $btnDefault = 'Reset password / Passwort zurücksetzen';
      }
    ?>
    <button type="submit">
      <?= htmlspecialchars(tr($btnKey, $btnDefault), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
    </button>

  </form>
</div>

<script>
(function () {
  var box = document.getElementById('cooldown-box');
  if (!box) return;

  var seconds = parseInt(box.getAttribute('data-seconds') || '0', 10);
  if (!seconds || seconds <= 0) return;

  var form      = document.getElementById('forgot-form');
  var emailIn   = form ? form.querySelector('input[name="email"]') : null;
  var submitBtn = form ? form.querySelector('button[type="submit"]') : null;
  var span      = document.getElementById('cooldown-seconds');

  function setDisabled(disabled) {
    if (emailIn)   emailIn.disabled   = disabled;
    if (submitBtn) submitBtn.disabled = disabled;
  }

  setDisabled(true);

  function tick() {
    if (seconds <= 0) {
      setDisabled(false);
      box.style.display = 'none';
      return;
    }
    if (span) span.textContent = seconds;
    seconds--;
    setTimeout(tick, 1000);
  }

  tick();
})();
</script>

<?php require __DIR__ . '/_footer.php'; ?>
