<main class="container">
  <?php if($m=flash('ok')): ?><p class="ok"><?= htmlspecialchars($m) ?></p><?php endif; ?>
  <?php if($m=flash('err')): ?><p class="err"><?= htmlspecialchars($m) ?></p><?php endif; ?>

  <section class="hero card" style="display:flex;gap:24px;align-items:flex-start">
    <div style="flex:1">
      <h1><?= t('dash.title') ?> <br> <span class="muted"><?= t('dash.subtitle') ?></span></h1>
      <p><?= t('dash.features') ?></p>
      <div class="chips">
        <span class="chip">Clear inputs</span>
        <span class="chip">Versioning</span>
        <span class="chip">Audit trail</span>
        <span class="chip">Multi-site</span>
        <span class="chip">Open API</span>
      </div>
      <div style="margin-top:12px">
        <a class="btn btn-primary" href="#inventory"><?= t('btn.start') ?></a>
        <button class="btn btn-ghost" onclick="document.getElementById('exportForm').submit()"><?= t('btn.export_esrs') ?></button>
      </div>
      <form id="exportForm" method="post" style="display:none">
  <input type="hidden" name="csrf" value="<?= h($ctx['CSRF_DASH']) ?>">
        <input type="hidden" name="action" value="export_html">
      </form>
    </div>

    <div class="card" style="min-width:320px">
      <div class="muted"><?= t('totals') ?></div>
      <div class="grid cards" style="grid-template-columns:repeat(2,1fr);gap:12px;margin-top:8px">
        <div class="card"><div class="muted"><?= t('scope1') ?></div><div style="font-size:24px;font-weight:700"><?= number_format($ctx['sumS1'],2) . ' ' . t('unit.kg') ?></div></div>
        <div class="card"><div class="muted"><?= t('scope2') ?></div><div style="font-size:24px;font-weight:700"><?= number_format($ctx['sumS2'],2) . ' ' . t('unit.kg') ?></div></div>
        <div class="card"><div class="muted"><?= t('scope3') ?></div><div style="font-size:24px;font-weight:700"><?= number_format($ctx['sumS3'],2) . ' ' . t('unit.kg') ?></div></div>
        <div class="card"><div class="muted"><?= t('total') ?></div><div style="font-size:24px;font-weight:700"><?= number_format($ctx['sumAll'],2) . ' ' . t('unit.kg') ?></div></div>
      </div>
    </div>
  </section>
