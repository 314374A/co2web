<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

// oldal cím
$pageTitle = 'Set new password · Neues Passwort setzen · ' . SITE_NAME;

// Ha a SITE_URL https, akkor erőltetjük a https-t
if (stripos((string)SITE_URL, 'https://') === 0) {
    if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
        $redirect = 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        header('Location: ' . $redirect);
        exit;
    }
}

// token beolvasása
$token        = (string)($_GET['token'] ?? '');
$validRequest = false;
$userId       = null;

/** @var PDO $pdo */
global $pdo;

if ($token !== '') {
    $sql = "SELECT pr.*, u.id AS user_id
            FROM password_resets pr
            JOIN users u ON pr.user_id = u.id
            WHERE pr.token = :token
              AND pr.expires_at > NOW()
              AND pr.used_at IS NULL
            LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':token' => $token]);
    $row = $stmt->fetch();

    if ($row) {
        $validRequest = true;
        $userId       = (int)$row['user_id'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $validRequest) {

    $formName = 'reset_password';
    $csrf     = (string)($_POST['csrf'] ?? '');
    $formTs   = (int)($_POST['form_ts'] ?? 0); // most csak extra adat

    if (!verify_csrf($formName, $csrf)) {
        die('CSRF error / CSRF-Fehler');
    }

    $pass1 = (string)($_POST['password'] ?? '');
    $pass2 = (string)($_POST['password_confirm'] ?? '');

    if ($pass1 === '' || $pass2 === '') {
        $msg = 'Please enter the new password twice. / Bitte gib das neue Passwort zweimal ein.';
    } elseif ($pass1 !== $pass2) {
        $msg = 'The two passwords do not match. / Die beiden Passwörter stimmen nicht überein.';
    } elseif (strlen($pass1) < 10) {
        $msg = 'Password must be at least 10 characters long. / Das Passwort muss mindestens 10 Zeichen lang sein.';
    } else {
        $hash = password_hash($pass1, PASSWORD_DEFAULT);

        // jelszó frissítése
        $stmtUpd = $pdo->prepare(
            "UPDATE users SET password_hash = :hash WHERE id = :uid"
        );
        $stmtUpd->execute([
            ':hash' => $hash,
            ':uid'  => $userId,
        ]);

        // token lezárása
        $stmtToken = $pdo->prepare(
            "UPDATE password_resets SET used_at = NOW() WHERE token = :token"
        );
        $stmtToken->execute([':token' => $token]);

        $success = true;
    }
}

// CSRF token a formhoz
$formName  = 'reset_password';
$csrfToken = csrf_token($formName);
$formTs    = time();

require __DIR__ . '/_header.php';
?>
<link rel="stylesheet" href="css/style.css">

<div class="page-wrap">
  <h1>Set new password / Neues Passwort setzen</h1>

  <?php if (!$validRequest): ?>
    <p>
      This password reset link is invalid or has expired.
      / Dieser Link zum Zurücksetzen des Passworts ist ungültig oder abgelaufen.
    </p>
  <?php elseif (!empty($success)): ?>
    <p>
      Your new password has been saved. You can now sign in with your new password.
      / Dein neues Passwort wurde gespeichert. Du kannst dich jetzt mit dem neuen Passwort anmelden.
    </p>
  <?php else: ?>

    <?php if (!empty($msg)): ?>
      <div class="info" style="margin:12px 0;">
        <?= htmlspecialchars($msg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <form method="post" novalidate>
      <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
      <input type="hidden" name="form_ts" value="<?= (int)$formTs ?>">

      <label>New password / Neues Passwort
        <input type="password" name="password" required autocomplete="new-password">
      </label><br>

      <label>Repeat new password / Neues Passwort wiederholen
        <input type="password" name="password_confirm" required autocomplete="new-password">
      </label><br>

      <button type="submit">Save password / Passwort speichern</button>
    </form>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/_footer.php'; ?>
