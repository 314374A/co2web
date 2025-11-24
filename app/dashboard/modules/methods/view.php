<?php
// app/dashboard/modules/methods/view.php
declare(strict_types=1);

// kis segítség a kiíráshoz
if (!function_exists('h')) {
  function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}

// DB a kontextusból
/** @var array $ctx */
$db = $ctx['db'] ?? null;
$factors = [];
if ($db) {
  // NE konkrét oszlopokra kérdezzünk rá, mert eltérhetnek a nevek.
  // Ehelyett * és PHP oldali fallback.
  $factors = $db->fetchAll("SELECT * FROM emission_factors ORDER BY id DESC LIMIT 10");
}
?>

<section id="methods" class="card section tabpane" tabindex="0">
  <h3 style="margin-top:0"><?= h(t('methods.title')) ?></h3>
  <p class="muted"><?= h(t('methods.hint')) ?></p>

  <table class="table">
    <thead>
      <tr>
        <th><?= h(t('methods.name')) ?></th>
        <th><?= h(t('methods.region')) ?></th>
        <th><?= h(t('methods.year')) ?></th>
        <th><?= h(t('methods.method')) ?></th>
        <th><?= h(t('methods.input')) ?></th>
        <th><?= h(t('methods.kgper')) ?></th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($factors as $row): ?>
      <?php
        // RUGALMAS KULCSOK — több gyakori elnevezés támogatása
        $name    = $row['name']    ?? $row['factor']    ?? $row['label'] ?? '';
        $region  = $row['region']  ?? $row['country']   ?? $row['market'] ?? '';
        $year    = $row['year']    ?? $row['vintage']   ?? $row['data_year'] ?? null;
        $method  = $row['method']  ?? $row['source']    ?? $row['protocol'] ?? '';
        $unit_in = $row['unit_in'] ?? $row['input_unit']?? $row['unit'] ?? '';
        $kg      = $row['kgco2e_per_unit'] ?? $row['kgco2e'] ?? $row['co2e_per_unit'] ?? $row['value'] ?? 0;

        $yearStr = $year !== null && $year !== '' ? (string)$year : '';
        $kgNum   = is_numeric($kg) ? (float)$kg : 0.0;
      ?>
      <tr>
        <td><?= h($name) ?></td>
        <td><?= h($region) ?></td>
        <td><?= h($yearStr) ?></td>
        <td><?= h($method) ?></td>
        <td><?= h($unit_in) ?></td>
        <td><?= number_format($kgNum, 6) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
