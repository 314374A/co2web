  <section id="audit" class="card section tabpane" tabindex="0">
    <h3 style="margin-top:0"><?= t('audit.title') ?></h3>
    <form method="post" enctype="multipart/form-data" class="grid" style="gap:12px" novalidate>
  <input type="hidden" name="csrf" value="<?= h($ctx['CSRF_DASH']) ?>">
      <input type="hidden" name="action" value="upload_evidence">
      <div class="row">
        <div><label><?= t('audit.e.title') ?></label><input name="e_title" placeholder="Electricity bill 2025-06"></div>
        <div><label><?= t('audit.e.file') ?></label><input type="file" name="file" required></div>
        <div class="right" style="align-items:end"><button class="btn btn-primary"><?= t('btn.upload') ?></button></div>
      </div>
    </form>

    <h4><?= t('audit.e.list') ?></h4>
    <table class="table">
      <thead><tr>
        <th><?= t('audit.e.title') ?></th>
        <th><?= t('audit.e.sha') ?></th>
        <th><?= t('audit.e.date') ?></th>
        <th><?= t('audit.e.open') ?></th>
      </tr></thead>
      <tbody>
      <?php foreach($ctx['evid'] as $e): ?>
        <tr>
          <td><?= htmlspecialchars($e['title']) ?></td>
          <td class="muted" style="font-family:monospace"><?= $e['sha256'] ?></td>
          <td><?= htmlspecialchars($e['uploaded_at']) ?></td>
          <td><a class="chip" href="<?= htmlspecialchars($e['path']) ?>" target="_blank" rel="noopener"><?= t('audit.e.open') ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <h4 style="margin-top:12px"><?= t('audit.trail') ?></h4>
    <table class="table">
      <thead><tr>
        <th><?= t('audit.time') ?></th>
        <th><?= t('audit.user') ?></th>
        <th><?= t('audit.action') ?></th>
        <th><?= t('audit.entity') ?></th>
        <th><?= t('audit.details') ?></th>
      </tr></thead>
      <tbody>
      <?php $logs=$ctx['db']->fetchAll("SELECT * FROM audit_log ORDER BY created_at DESC, id DESC LIMIT 15");
      foreach($logs as $l): ?>
        <tr>
          <td><?= htmlspecialchars($l['created_at']) ?></td>
          <td>#<?= (int)$l['user_id'] ?></td>
          <td><?= htmlspecialchars($l['action']) ?></td>
          <td><?= htmlspecialchars($l['entity']).' #'.(int)$l['entity_id'] ?></td>
          <td class="muted"><?= htmlspecialchars(mb_strimwidth((string)$l['details'],0,120,'…','UTF-8')) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
