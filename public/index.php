<?php
// CO2 Web · Home (promo) with ESRS content · i18n EN/DE
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/i18n.php';

$pageTitle = 'Home · ' . SITE_NAME;
require __DIR__ . '/_header.php';

$PUBLIC_BASE = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
?>
<link rel="stylesheet" href="<?= $PUBLIC_BASE ?>/css/home.css">

<main class="home">
  <section class="hero container">
    <div class="hero__copy">
      <p class="eyebrow"><?= t('brand') ?></p>
      <h1 class="hero__title"><?= t('home.title_html') ?></h1>
      <p class="hero__lead"><?= t('home.lead') ?></p>
      <div class="hero__cta">
        <a class="btn btn--primary" href="<?= $PUBLIC_BASE ?>/register.php"><?= t('cta.start') ?></a>
        <a class="btn btn--ghost" href="<?= $PUBLIC_BASE ?>/login.php"><?= t('cta.login') ?></a>
      </div>
      <ul class="hero__bullets">
        <li><?= t('bul.1') ?></li>
        <li><?= t('bul.2') ?></li>
        <li><?= t('bul.3') ?></li>
      </ul>
    </div>

    <div class="hero__panel" aria-hidden="true">
      <div class="panel card">
        <div class="chip"><?= t('panel.badge') ?></div>
        <h3><?= t('panel.title') ?></h3>
        <p class="muted"><?= t('panel.line') ?></p>
        <div class="badges">
          <span class="badge"><?= t('badge.remote') ?></span>
          <span class="badge"><?= t('badge.saas') ?></span>
          <span class="badge"><?= t('badge.api') ?></span>
        </div>
      </div>
      <div class="glow"></div>
    </div>
  </section>

  <section class="trust container">
    <p class="trust__eyebrow"><?= t('trust.eyebrow') ?></p>
    <ul class="trust__list">
      <?php foreach (explode(',', t('trust.list')) as $item): ?>
        <li><?= trim($item) ?></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="features container">
    <header class="section__head">
      <h2><?= t('features.h') ?></h2>
      <p><?= t('features.p') ?></p>
    </header>
    <div class="grid">
      <article class="card"><h3><?= t('f.1.h') ?></h3><p><?= t('f.1.p') ?></p></article>
      <article class="card"><h3><?= t('f.2.h') ?></h3><p><?= t('f.2.p') ?></p></article>
      <article class="card"><h3><?= t('f.3.h') ?></h3><p><?= t('f.3.p') ?></p></article>
      <article class="card"><h3><?= t('f.4.h') ?></h3><p><?= t('f.4.p') ?></p></article>
      <article class="card"><h3><?= t('f.5.h') ?></h3><p><?= t('f.5.p') ?></p></article>
      <article class="card"><h3><?= t('f.6.h') ?></h3><p><?= t('f.6.p') ?></p></article>
    </div>
  </section>

  <!-- The 8 required content elements -->
  <section class="essentials container" id="essentials">
    <header class="section__head">
      <h2><?= t('ess.h') ?></h2>
      <p class="muted"><?= t('ess.note') ?></p>
    </header>
    <div class="grid">
      <article class="card"><h3>1) <?= t('ess.1.h') ?></h3><p><?= t('ess.1.p') ?></p></article>
      <article class="card"><h3>2) <?= t('ess.2.h') ?></h3><p><?= t('ess.2.p') ?></p></article>
      <article class="card"><h3>3) <?= t('ess.3.h') ?></h3><p><?= t('ess.3.p') ?></p></article>
      <article class="card"><h3>4) <?= t('ess.4.h') ?></h3><p><?= t('ess.4.p') ?></p></article>
      <article class="card"><h3>5) <?= t('ess.5.h') ?></h3><p><?= t('ess.5.p') ?></p></article>
      <article class="card"><h3>6) <?= t('ess.6.h') ?></h3><p><?= t('ess.6.p') ?></p></article>
      <article class="card"><h3>7) <?= t('ess.7.h') ?></h3><p><?= t('ess.7.p') ?></p></article>
      <article class="card"><h3>8) <?= t('ess.8.h') ?></h3><p><?= t('ess.8.p') ?></p></article>
    </div>
  </section>

  <section class="how container">
    <header class="section__head">
      <h2><?= t('how.h') ?></h2>
      <p><?= t('how.p') ?></p>
    </header>
    <ol class="steps">
      <li class="card"><span class="n">1</span><h3><?= t('how.1.h') ?></h3><p><?= t('how.1.p') ?></p></li>
      <li class="card"><span class="n">2</span><h3><?= t('how.2.h') ?></h3><p><?= t('how.2.p') ?></p></li>
      <li class="card"><span class="n">3</span><h3><?= t('how.3.h') ?></h3><p><?= t('how.3.p') ?></p></li>
    </ol>
  </section>

  <section class="quote container">
    <figure class="card card--quote">
      <blockquote><?= t('quote.text') ?></blockquote>
      <figcaption><?= t('quote.by') ?></figcaption>
    </figure>
  </section>

  <section class="cta container">
    <div class="cta__box card">
      <h2><?= t('cta.bottom.h') ?></h2>
      <p><?= t('cta.bottom.p') ?></p>
      <div class="hero__cta">
        <a class="btn btn--primary" href="<?= $PUBLIC_BASE ?>/register.php"><?= t('cta.bottom.start') ?></a>
        <a class="btn btn--ghost" href="<?= $PUBLIC_BASE ?>/login.php"><?= t('cta.bottom.login') ?></a>
      </div>
    </div>
  </section>
</main>

<?php require __DIR__ . '/_footer.php'; ?>
