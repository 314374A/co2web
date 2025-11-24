<?php
// public/_header.php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once BASE_PATH . '/app/lib_cookie.php';
require_once __DIR__ . '/../app/i18n.php';

// belépett-e?
$loggedIn = function_exists('is_logged_in') ? is_logged_in() : (isset($_SESSION['user']['id']) && (int)$_SESSION['user']['id'] > 0);

// "active" helper
$here = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$isActive = function (string $file) use ($here): string {
  return (substr($here, -strlen($file)) === $file) ? 'active' : '';
};

// bázis útvonal / gyökér
$PUBLIC_BASE = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\'); // pl. /co2web/public
$ROOT_BASE   = preg_replace('#/public$#', '', $PUBLIC_BASE);         // pl. /co2web
$TREND_JS    = $ROOT_BASE . '/app/dashboard/assets/trend_unified.js';

// CSRF a logout-hoz
$csrfLogout = csrf_token('logout');

// oldal cím
$pageTitle = $pageTitle ?? SITE_NAME;

// aktuális nyelv
$currLang = $_SESSION['lang'] ?? 'en';
$htmlLang = ($currLang === 'de') ? 'de' : 'en';
?>
<!doctype html>
<html lang="<?= htmlspecialchars($htmlLang, ENT_QUOTES) ?>">
<head>
  <meta charset="utf-8">
  <title><?= htmlspecialchars($pageTitle) ?></title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <!-- saját CSS -->
  <link rel="stylesheet" href="<?= $PUBLIC_BASE ?>/css/style.css">
  <link rel="stylesheet" href="<?= $PUBLIC_BASE ?>/css/lang.css">

  <!-- Dashboard API base + trend JS útvonal JS-globálban -->
  <script>
    window.DASH_DATA_API = '<?= $PUBLIC_BASE ?>/dashboard_api.php';
    window.DASH_API      = window.DASH_DATA_API;
    window.TREND_JS_URL  = <?= json_encode($TREND_JS, JSON_UNESCAPED_SLASHES) ?>;
  </script>
</head>
<body>
<header class="topbar">
  <div class="wrap nav">
    <div class="brand">
      <a class="logo" href="<?= $PUBLIC_BASE ?>/index.php"><?= htmlspecialchars(SITE_NAME) ?></a>
    </div>

    <nav class="main-nav">
      <ul class="menu">
        <li><a class="<?= $isActive('index.php') ?>" href="<?= $PUBLIC_BASE ?>/index.php">Home</a></li>

        <?php if ($loggedIn): ?>
          <li><a class="<?= $isActive('dashboard.php') ?>" href="<?= $PUBLIC_BASE ?>/dashboard.php">Dashboard</a></li>
          <li><a class="<?= $isActive('settings.php') ?>" href="<?= $PUBLIC_BASE ?>/settings.php">Settings</a></li>
        <?php else: ?>
          <li><a class="<?= $isActive('login.php') ?>" href="<?= $PUBLIC_BASE ?>/login.php">Login</a></li>
          <li><a class="<?= $isActive('register_form.php') ?>" href="<?= $PUBLIC_BASE ?>/register_form.php">Register</a></li>
        <?php endif; ?>
      </ul>

      <div class="langdd" data-lang>
        <button class="langdd__btn" type="button"
                aria-haspopup="menu" aria-expanded="false" aria-controls="lang-menu">
          <?= t('nav.lang') ?>
          <span class="caret" aria-hidden="true"></span>
        </button>

        <ul id="lang-menu" class="langdd__menu" role="menu">
          <li role="none">
            <a role="menuitem" href="<?= lang_url('en') ?>"
               <?= $currLang==='en' ? 'class="is-active" aria-current="true"' : '' ?>>
               <?= t('lang.en') ?>
            </a>
          </li>
          <li role="none">
            <a role="menuitem" href="<?= lang_url('de') ?>"
               <?= $currLang==='de' ? 'class="is-active" aria-current="true"' : '' ?>>
               <?= t('lang.de') ?>
            </a>
          </li>
        </ul>
      </div>

      <noscript>
        <div class="lang-noscript">
          <?= t('nav.lang') ?>:
          <a href="<?= lang_url('en') ?>"><?= t('lang.en') ?></a> ·
          <a href="<?= lang_url('de') ?>"><?= t('lang.de') ?></a>
        </div>
      </noscript>
    </nav>

    <div class="spacer"></div>

    <?php if ($loggedIn): ?>
      <form action="<?= $PUBLIC_BASE ?>/logout.php" method="post" class="logout-form">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfLogout, ENT_QUOTES) ?>">
        <button class="btn-link" type="submit">Logout</button>
      </form>
    <?php endif; ?>
  </div>
</header>

<main class="wrap">
