  <section id="suppliers" class="card section tabpane" tabindex="0">
    <h3 style="margin-top:0"><?= t('suppliers.title') ?></h3>
    <form method="post" class="grid" style="gap:12px" novalidate>
  <input type="hidden" name="csrf" value="<?= h($ctx['CSRF_DASH']) ?>">
      <input type="hidden" name="action" value="add_supplier">
      <div class="row">
        <div><label><?= t('suppliers.name') ?></label><input name="s_name" required></div>
        <div><label><?= t('suppliers.email') ?></label><input type="email" name="s_email"></div>
        <div class="right" style="align-items:end"><button class="btn btn-primary"><?= t('btn.invite') ?></button></div>
      </div>
    </form>
    <table class="table" style="margin-top:12px">
      <thead><tr>
        <th><?= t('suppliers.name') ?></th>
        <th><?= t('suppliers.email') ?></th>
        <th><?= t('suppliers.status') ?></th>
      </tr></thead>
      <tbody>
      <?php foreach($ctx['suppl'] as $s): ?>
        <tr>
          <td><?= htmlspecialchars($s['name']) ?></td>
          <td><?= htmlspecialchars($s['email']??'') ?></td>
          <td><span class="chip"><?= t('suppliers.' . $s['status']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
