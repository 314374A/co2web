<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';

if (empty($_SESSION['uid'])) { header('Location: login.php'); exit; }

$user = null;
try {
  $q = $pdo->prepare('SELECT username,email,twofa_enabled FROM users WHERE id=? LIMIT 1');
  $q->execute([ (int)$_SESSION['uid'] ]);
  $user = $q->fetch();
} catch (Throwable $e) { /* log */ }

$pageTitle = 'Settings · ' . SITE_NAME;
require __DIR__ . '/_header.php';
?>
<div class="page-wrap narrow">
  <h1>Account settings</h1>
  <?php if (!$user): ?>
    <p>Could not load user data.</p>
  <?php else: ?>
    <dl>
      <dt>Username</dt><dd><?= htmlspecialchars($user['username'] ?? '') ?></dd>
      <dt>Email</dt><dd><?= htmlspecialchars($user['email'] ?? '') ?></dd>
      <dt>2FA enabled</dt><dd><?= ((int)($user['twofa_enabled'] ?? 0) === 1) ? 'Yes' : 'No' ?></dd>
    </dl>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
