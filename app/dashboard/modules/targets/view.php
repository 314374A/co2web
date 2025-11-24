  <section id="targets" class="card section tabpane" tabindex="0">
    <h3 style="margin-top:0"><?= t('targets.title') ?></h3>
    <form method="post" class="grid" style="gap:12px" novalidate>
  <input type="hidden" name="csrf" value="<?= h($ctx['CSRF_DASH']) ?>">
      <input type="hidden" name="action" value="add_target">
      <div class="row">
        <div><label><?= t('targets.name') ?></label><input name="t_name" placeholder="2030: -50% vs 2020" required></div>
        <div><label><?= t('targets.base') ?></label><input type="number" name="t_base" required min="<?= $ctx['YEAR_MIN'] ?>" max="<?= date('Y') ?>"></div>
        <div><label><?= t('targets.year') ?></label><input type="number" name="t_year" required min="<?= $ctx['YEAR_MIN'] ?>" max="<?= $ctx['YEAR_MAX'] ?>"></div>
      </div>
      <div class="row">
        <div><label><?= t('targets.type') ?></label>
          <select name="t_type">
            <option value="absolute"><?= t('targets.type.absolute') ?></option>
            <option value="intensity"><?= t('targets.type.intensity') ?></option>
          </select>
        </div>
        <div><label><?= t('targets.value') ?></label><input type="number" step="0.0001" name="t_value" min="0" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?" required></div>
        <div><label><?= t('targets.owner') ?></label><input name="t_owner" placeholder="Name / role"></div>
      </div>
      <div class="right"><button class="btn btn-primary"><?= t('btn.add') ?></button></div>
    </form>

    <table class="table" style="margin-top:12px">
      <thead><tr>
        <th><?= t('targets.name') ?></th>
        <th><?= t('targets.base') ?></th>
        <th><?= t('targets.year') ?></th>
        <th><?= t('targets.type') ?></th>
        <th><?= t('targets.value') ?></th>
        <th><?= t('targets.status') ?></th>
      </tr></thead>
      <tbody>
      <?php foreach($ctx['targets'] as $t): ?>
        <tr>
          <td><?= htmlspecialchars($t['name']) ?></td>
          <td><?= (int)$t['base_year'] ?></td>
          <td><?= (int)$t['target_year'] ?></td>
          <td><?= htmlspecialchars($t['target_type']) ?></td>
          <td><?= number_format((float)$t['target_value'],2) ?></td>
          <td><span class="chip"><?= htmlspecialchars($t['status'] ?? '') ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
