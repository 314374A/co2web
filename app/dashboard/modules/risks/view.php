  <section id="risks" class="card section tabpane" tabindex="0">
    <h3 style="margin-top:0"><?= t('risks.title') ?></h3>
    <form method="post" class="grid" style="gap:12px" novalidate>
  <input type="hidden" name="csrf" value="<?= h($ctx['CSRF_DASH']) ?>">
      <input type="hidden" name="action" value="add_risk">
      <div class="row">
        <div><label><?= t('risks.kind') ?></label>
          <select name="r_kind">
            <option value="risk"><?= t('risks.kind.risk') ?></option>
            <option value="opportunity"><?= t('risks.kind.opp') ?></option>
          </select>
        </div>
        <div><label><?= t('risks.caption') ?></label><input name="r_title" required></div>
        <div><label><?= t('risks.capex') ?></label><input type="number" step="0.01" name="r_capex" min="0" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?"></div>
      </div>
      <div class="row">
        <div><label><?= t('risks.opex') ?></label><input type="number" step="0.01" name="r_opex" min="0" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?"></div>
        <div><label><?= t('risks.impact') ?></label><input name="r_impact"></div>
        <div><label><?= t('risks.mit') ?></label><input name="r_mit"></div>
      </div>
      <div class="right"><button class="btn btn-primary"><?= t('btn.add') ?></button></div>
    </form>

    <table class="table" style="margin-top:12px">
      <thead><tr>
        <th><?= t('risks.kind') ?></th>
        <th><?= t('risks.caption') ?></th>
        <th>CAPEX</th>
        <th>OPEX</th>
        <th><?= t('risks.mit') ?></th>
      </tr></thead>
      <tbody>
      <?php foreach($ctx['risks'] as $r): ?>
        <tr>
          <td><?= htmlspecialchars($r['kind']) ?></td>
          <td><?= htmlspecialchars($r['title']) ?></td>
          <td><?= $r['capex_impact']!==null?number_format((float)$r['capex_impact'],2):'-' ?></td>
          <td><?= $r['opex_impact']!==null?number_format((float)$r['opex_impact'],2):'-' ?></td>
          <td><?= htmlspecialchars($r['mitigation']??'') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
