<?php
// public/login.php — VIEW (csak a bejelentkezési űrlapot rajzolja)
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

// ha már be vagy jelentkezve, ide nincs dolgod → dashboard
if (!empty($_SESSION['user']['id'])) {
    safe_redirect('dashboard.php');
}

// Oldalcím (ha az _header.php használja)
$pageTitle = 'Sign in · ' . SITE_NAME;

// Hibaüzenet, ha a handler visszadobott
$loginErr = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);

// CSRF + időbélyeg a formhoz
$form   = 'login';
$csrf   = csrf_token($form);
$formTs = time();

require __DIR__ . '/_header.php';
?>
<link rel="stylesheet" href="css/style.css">
<div class="page-wrap">
  <h1>Sign in</h1>

  <?php if ($loginErr): ?>
    <div class="err" style="margin:12px 0;">
      <?= htmlspecialchars((string)$loginErr, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <?php $SITE = rtrim((string)SITE_URL, '/'); ?>
  <form method="post" action="<?= $SITE ?>/app/handlers_login.php" novalidate>
    <!-- security -->
    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <input type="hidden" name="form_ts" value="<?= (int)$formTs ?>">

    <!-- honeypot (off-screen; ne legyen display:none az anti-bot miatt) -->
    <div style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden">
      <label for="website">Leave empty</label>
      <input type="text" name="website" id="website" autocomplete="off" tabindex="-1">
    </div>

    <label>Email or username
      <input name="identifier" required placeholder="you@example.com or yourname" autocomplete="username" autofocus>
    </label>

    <label>Password
      <input name="password" type="password" required autocomplete="current-password" placeholder="Your password">
    </label>

    <button type="submit">Sign in</button>
  </form>

  <p style="margin-top:12px">
    No account yet? <a href="<?= $SITE ?>/public/register_form.php">Create one</a><br>
    Forgot your password? <a href="<?= $SITE ?>/public/forgot_password.php">Reset it</a>
  </p>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
