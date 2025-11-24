<?php
declare(strict_types=1);

/* --- ideiglenes: szerver oldali PHP log ebbe a mappába --- */
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/php_error.log');

/* --- BRUTÁL BIZTOS LOG: mindig a rendszer temp dir-be írunk --- */
if (!function_exists('pdebug')) {
  function pdebug(string $msg): void {
    $file = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'period_debug.log';
    @file_put_contents($file, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
  }
  pdebug('LOGGER READY -> ' . (rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'period_debug.log'));
}

/** I18n stub (ha nincs betöltve) */
if (!function_exists('t')) { function t(string $k){ return $k; } }

/** Biztonságos audit helper (nem dobhatja el a fő folyamatot) */
if (!function_exists('audit_safe')) {
  function audit_safe($db, array $row): void {
    try { $db->insert('audit_log', $row); }
    catch (Throwable $e) { @error_log('[AUDIT] '.$e->getMessage()); pdebug('AUDIT SKIPPED: '.$e->getMessage()); }
  }
}

/**
 * Modul handler – POST feldolgozás ehhez a nézethez.
 * A hívó környezet adja a $db, $userId, $orgId változókat.
 */
if (!function_exists('module_handle')) {
function module_handle(string $action, $db, int $userId, int $orgId, array $post, array $files): void
{
    pdebug('REQUEST METHOD='.( $_SERVER['REQUEST_METHOD'] ?? '' ).' ACTION='.$action);

    // CSRF (ha elérhető a helper)
    if (function_exists('csrf_validate')) {
        $csrf = $post['csrf'] ?? '';
        if (!csrf_validate('dash', $csrf)) {
            pdebug('CSRF FAILED');
            throw new RuntimeException('CSRF failed');
        }
    }

    // ---------- ADD ----------
    if ($action === 'add_activity') {
        pdebug('[POST] '.json_encode($post, JSON_UNESCAPED_SLASHES));

        // --- kötelezők
        $scope   = trim((string)($post['scope']    ?? ''));
        $type    = trim((string)($post['type']     ?? ''));
        $qtyRaw  = trim((string)($post['quantity'] ?? ''));
        $unit    = trim((string)($post['unit']     ?? ''));
        $source  = trim((string)($post['source']   ?? ''));

        if ($scope === '' || $type === '' || $unit === '') {
            pdebug('VALIDATION ERROR: missing fields (scope/type/unit)');
            throw new RuntimeException('Missing required fields');
        }

        // mennyiség
        $qty = (float) str_replace(',', '.', preg_replace('~[^\d\.,\-]~', '', $qtyRaw));
        if (!is_finite($qty) || $qty < 0) {
            pdebug('VALIDATION ERROR: invalid quantity qtyRaw='.$qtyRaw.' qtyParsed='.$qty);
            throw new RuntimeException('Invalid quantity');
        } // <<< blokk lezárva

        pdebug("FIELDS scope={$scope} type={$type} unit={$unit} qtyRaw={$qtyRaw} qty={$qty}");

        // --- PERIOD (m/d/Y vagy ISO → ISO)
        $psVis  = trim((string)($post['period_start']     ?? ''));
        $peVis  = trim((string)($post['period_end']       ?? ''));
        $psIso  = trim((string)($post['period_start_iso'] ?? ''));
        $peIso  = trim((string)($post['period_end_iso']   ?? ''));

        pdebug("PERIOD IN visStart={$psVis} visEnd={$peVis} isoStart={$psIso} isoEnd={$peIso}");

        $toIso = static function(string $s): string {
            $s = trim($s);
            if ($s === '') return '';
            if (preg_match('~^\d{4}-\d{2}-\d{2}$~', $s)) return $s;          // már ISO
            $dt = DateTime::createFromFormat('m/d/Y', $s);                   // flatpickr post value (m/d/Y)
            return $dt ? $dt->format('Y-m-d') : '';
        };

        // hidden ISO elsőbbség, különben a látható értéket konvertáljuk
        $startIso = $psIso !== '' ? $psIso : $toIso($psVis);
        $endIso   = $peIso !== '' ? $peIso : $toIso($peVis);

        // ha csak az egyik van -> egynapos intervallum
        if ($startIso === '' && $endIso !== '') $startIso = $endIso;
        if ($endIso   === '' && $startIso !== '') $endIso   = $startIso;

        pdebug("PERIOD OUT startIso={$startIso} endIso={$endIso}");

        if ($startIso === '' || $endIso === '') {
            pdebug('VALIDATION ERROR: Invalid period (empty ISO)');
            throw new RuntimeException('Invalid period');
        }
        if (strcmp($startIso, $endIso) > 0) {
            pdebug("PERIOD SWAP startIso>{$endIso} endIso>{$startIso}");
            [$startIso, $endIso] = [$endIso, $startIso];
        }

        // --- mentés (org_id + created_by + user_id (ha van))
        $row = [
            'org_id'       => $orgId ?: 1,             // mindig küldjük
            'created_by'   => $userId ?: null,         // audit célra jó
            'scope'        => $scope,
            'type'         => $type,
            'quantity'     => $qty,
            'unit'         => $unit,
            'source'       => $source,
            'period_start' => $startIso,
            'period_end'   => $endIso,
        ];
        if ($userId > 0) {
            $row['user_id'] = $userId;                // ha van bejelentkezett user, küldjük
        }

        pdebug('DB INSERT TRY period_start='.$row['period_start'].' period_end='.$row['period_end']);

        // ← ÚJ: ide gyűjtjük a frissen beszúrt ID-t
        $newId = 0;

        try {
            $db->insert('activity_data', $row);

            // friss ID
            if (method_exists($db, 'lastInsertId')) {
                $newId = (int) ($db->lastInsertId() ?: 0);
            }
            if (!$newId && method_exists($db, 'fetchColumn')) {
                $newId = (int) $db->fetchColumn('SELECT LAST_INSERT_ID()');
            }
            pdebug('DB INSERT OK (period_start/period_end). newId='.$newId);

        } catch (Throwable $e) {
            $msg = $e->getMessage();
            pdebug('DB INSERT ERROR: '.$msg);

            // Ha a hiba az, hogy a user_id-nek nincs default (NOT NULL & nincs érték),
            // próbáljuk újra egy biztonságos értékkel.
            $needUserIdRetry =
                (stripos($msg, "user_id") !== false) &&
                (stripos($msg, "doesn't have a default value") !== false);

            if ($needUserIdRetry) {
                $rowRetry = $row;
                $rowRetry['user_id'] = ($userId > 0) ? $userId : 1; // végső fallback
                pdebug('DB RETRY with user_id='.(int)$rowRetry['user_id']);
                try {
                    $db->insert('activity_data', $rowRetry);

                    if (method_exists($db, 'lastInsertId')) {
                        $newId = (int) ($db->lastInsertId() ?: 0);
                    }
                    if (!$newId && method_exists($db, 'fetchColumn')) {
                        $newId = (int) $db->fetchColumn('SELECT LAST_INSERT_ID()');
                    }
                    pdebug('DB INSERT OK on RETRY (user_id fallback). newId='.$newId);

                } catch (Throwable $e2) {
                    pdebug('DB RETRY FAILED: '.$e2->getMessage());
                    // utolsó esély: régi sémás fallback (csak "period"), user/org marad
                    $row2 = $rowRetry;
                    unset($row2['period_start'], $row2['period_end']);
                    $row2['period'] = $startIso;
                    $db->insert('activity_data', $row2);

                    if (method_exists($db, 'lastInsertId')) {
                        $newId = (int) ($db->lastInsertId() ?: 0);
                    }
                    if (!$newId && method_exists($db, 'fetchColumn')) {
                        $newId = (int) $db->fetchColumn('SELECT LAST_INSERT_ID()');
                    }
                    pdebug('DB INSERT FALLBACK OK (period only, retry path). newId='.$newId);
                }

            } else {
                // Nem user_id-default hiba -> régi sémás fallback (csak 'period')
                pdebug('DB INSERT FALLBACK TRIGGERED (period only) – reason: '.$msg);
                $row2 = $row;
                unset($row2['period_start'], $row2['period_end']);
                $row2['period'] = $startIso;
                $db->insert('activity_data', $row2);

                if (method_exists($db, 'lastInsertId')) {
                    $newId = (int) ($db->lastInsertId() ?: 0);
                }
                if (!$newId && method_exists($db, 'fetchColumn')) {
                    $newId = (int) $db->fetchColumn('SELECT LAST_INSERT_ID()');
                }
                pdebug('DB INSERT FALLBACK OK (period only). newId='.$newId);
            }
        }

        // --------- AUDIT (nem dőlhet el az egész emiatt) ----------
        audit_safe($db, [
            'user_id'   => $userId,
            'action'    => 'add_activity',
            'entity'    => 'activity_data',
            'entity_id' => $newId ?: null,  // <-- MOST MÁR AZ ÚJ ID MEGY
            'details'   => json_encode(
                ['scope'=>$scope,'type'=>$type,'period'=>[$startIso,$endIso]],
                JSON_UNESCAPED_SLASHES
            ),
        ]);

        $_SESSION['flash']['ok'] = t('flash.ok.saved');
        pdebug('FLOW END -> OK');
        return;
    }

    // ---------- DELETE ----------
    if ($action === 'del_activity') {
        $id = (int)($post['id'] ?? 0);
        pdebug('DELETE REQ id='.$id);
        if ($id <= 0) {
            pdebug('DELETE ERROR invalid id');
            throw new RuntimeException('Invalid id');
        }

        $db->execute("DELETE FROM activity_data WHERE id=?", [$id]);
        pdebug('DELETE OK id='.$id);

        audit_safe($db, [
            'user_id'=>$userId, 'action'=>'delete_activity', 'entity'=>'activity_data',
            'entity_id'=>$id, 'details'=>'soft=0'
        ]);

        $_SESSION['flash']['ok'] = t('flash.ok.deleted');
        return;
    }
}}
?>

<section id="inventory" class="card section tabpane is-active">
  <h3 style="margin-top:0"><?= t('tab.inventory') ?></h3>

  <form method="post" class="grid" style="gap:12px" novalidate>
    <input type="hidden" name="csrf" value="<?= h($ctx['CSRF_DASH']) ?>">
    <input type="hidden" name="action" value="add_activity">

    <div class="row">
      <div>
        <label><?= t('form.scope') ?></label>
        <select id="scopeSelect" name="scope" required>
          <option value="S1">Scope 1</option>
          <option value="S2">Scope 2</option>
          <option value="S3">Scope 3</option>
        </select>
      </div>

      <div id="scope3Box" style="display:none">
        <label><?= t('form.scope3_cat') ?></label>
        <select name="scope3_cat">
          <option value="">-- <?= t('form.choose') ?> --</option>
          <option value="upstream transport">Upstream transport</option>
          <option value="business travel">Business travel</option>
          <option value="waste disposal">Waste disposal</option>
          <option value="use of sold products">Use of sold products</option>
          <option value="purchased goods">Purchased goods</option>
          <option value="investments">Investments</option>
        </select>
      </div>

      <div>
        <label><?= t('form.type') ?></label>
        <select name="type" required>
          <option value="">-- <?= t('form.choose') ?> --</option>
          <option value="electricity">Electricity</option>
          <option value="fuel">Fuel</option>
          <option value="travel">Travel</option>
          <option value="spend">Spend</option>
        </select>
      </div>
    </div>

    <div class="row">
      <div>
        <label><?= t('form.quantity') ?></label>
        <input type="number" name="quantity" step="0.000001" min="0" inputmode="decimal" pattern="[0-9]+([.,][0-9]+)?" required>
      </div>

      <div>
        <label><?= t('form.unit') ?></label>
        <select name="unit" required>
          <option value="">-- <?= t('form.choose') ?> --</option>
          <option value="kWh">kWh</option>
          <option value="m³">m³</option>
          <option value="l">l</option>
          <option value="km">km</option>
          <option value="EUR">EUR</option>
        </select>
      </div>

      <!-- Period start–end -->
      <div>
        <label><?= t('form.period') ?></label>
        <div class="form-row" style="display:flex; gap:8px; align-items:center; min-width:420px;">
          <input id="periodStart" name="period_start" type="text" placeholder="Start date" autocomplete="off">
          <span class="muted">to</span>
          <input id="periodEnd"   name="period_end"   type="text" placeholder="End date"   autocomplete="off">
          <!-- hidden ISO-k: a JS tölti (m/d/Y -> Y-m-d) -->
          <input type="hidden" id="periodStartIso" name="period_start_iso">
          <input type="hidden" id="periodEndIso"   name="period_end_iso">
        </div>
      </div>
    </div>

    <div class="row">
      <div>
        <label><?= t('form.source') ?></label>
        <input name="source" placeholder="invoice # / ERP export">
      </div>
      <div></div>
      <div class="right"><button class="btn btn-primary" type="submit"><?= t('btn.save') ?></button></div>
    </div>
  </form>

  <h4><?= t('inventory.recent') ?></h4>
  <table class="table">
    <thead><tr>
      <th><?= t('table.id') ?></th>
      <th><?= t('form.scope') ?></th>
      <th><?= t('table.type') ?></th>
      <th><?= t('table.qty') ?></th>
      <th><?= t('table.period') ?></th>
      <th class="right">Actions</th>
    </tr></thead>
    <tbody>
    <?php foreach($ctx['recentAct'] as $r): ?>
      <tr data-activity-id="<?= (int)$r['id'] ?>">
        <td>#<?= (int)$r['id'] ?></td>
        <td><?= h($r['scope']) ?></td>
        <td><?= h($r['type']) ?></td>
        <td class="num"><?= fmt_qty((float)($r['quantity'] ?? 0), $r['unit'] ?? null).' '.h($r['unit']) ?></td>
        <td>
          <?php
            // Bombabiztos kiírás
            $ps  = $r['period_start'] ?? null;
            $pe  = $r['period_end']   ?? null;
            $per = ($ps && $pe) ? "{$ps} → {$pe}" : ($r['period'] ?? '');
            echo h($per);
          ?>
        </td>
        <td class="actions">
          <button
            type="button"
            class="del-btn js-del-activity"
            data-id="<?= (int)$r['id'] ?>"
            title="<?= h(t('btn.delete') ?? 'Delete') ?>"
            aria-label="<?= h(t('btn.delete') ?? 'Delete') ?>"
          >🗑</button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <details style="margin-top:8px"><summary class="muted"><?= t('csv.summary') ?></summary>
    <p class="muted"><?= t('csv.hint') ?></p>
  </details>
</section>
