<?php
/**
 * Run from project root:  php tools/import_de_data.php [--wipe]
 *
 * Imports both CSVs from co2web/data:
 *  - de_emission_factors_master.csv  -> ef_sources / ef_datasets / emission_factors
 *  - de_price_factors_2024_2025.csv -> price_factors
 *
 * Idempotens: ON DUPLICATE KEY UPDATE.
 * --wipe : törli a korábbi, script által létrehozott DE (dataset_title='DE CSV Import') rekordokat, majd újratölti.
 */

declare(strict_types=1);

// ====== basic config (állítsd be, ha kell) ======
$DB_HOST = '127.0.0.1';
$DB_NAME = 'co2db';
$DB_USER = 'root';
$DB_PASS = '';
$CSV_DIR = __DIR__ . '/../data';
$EMISSIONS_CSV = $CSV_DIR . '/de_emission_factors_master.csv';
$PRICES_CSV    = $CSV_DIR . '/de_price_factors_2024_2025.csv';

// ====== connect ======
$pdo = new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4", $DB_USER, $DB_PASS, [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$isWipe = in_array('--wipe', $argv, true);

// ====== helpers ======
function csvRows(string $path): Generator {
  if (!is_readable($path)) throw new RuntimeException("CSV not readable: $path");
  $f = fopen($path, 'r');
  if (!$f) throw new RuntimeException("Cannot open CSV: $path");
  $header = null;
  while (($row = fgetcsv($f)) !== false) {
    if ($header === null) { $header = array_map('trim', $row); continue; }
    if (count(array_filter($row, fn($v)=>$v!==null && $v!==''))===0) continue; // skip empty
    $assoc = [];
    foreach ($header as $i=>$k) $assoc[$k] = isset($row[$i]) ? trim((string)$row[$i]) : null;
    yield $assoc;
  }
  fclose($f);
}

function normDec(?string $s): ?string { // 1 234,56 -> 1234.56
  if ($s===null || $s==='') return null;
  $s = str_replace([' ', "\u{00A0}"], '', $s);
  $s = str_replace(',', '.', $s);
  return $s;
}

function unitToKg(string $unit, string $value): array {
  // visszaad [unit, value(float)] – ha g*-os egység, -> kg (oszt 1000)
  $v = (float)normDec($value);
  $u = trim($unit);
  if (preg_match('/^g\s*CO2e?\/(.*)$/i', $u, $m)) {
    $u = 'kgCO2e/' . $m[1];
    $v = $v / 1000.0;
  }
  if (preg_match('/^g\s*CO2\/(.*)$/i', $u, $m)) {
    $u = 'kgCO2/' . $m[1];
    $v = $v / 1000.0;
  }
  return [$u, $v];
}

// ====== wipe (csak a script datasetét) ======
if ($isWipe) {
  $pdo->beginTransaction();
  // csak a mi datasetünk: title = 'DE CSV Import'
  $pdo->exec("
    DELETE f FROM emission_factors f
    JOIN ef_datasets d ON d.id=f.dataset_id
    WHERE d.title='DE CSV Import';
  ");
  $pdo->exec("DELETE FROM ef_datasets WHERE title='DE CSV Import';");
  // ár táblában DE sorok, amiket ez a script tett be (forrás = 'CSV Import' jelöléssel)
  $pdo->exec("DELETE FROM price_factors WHERE source='CSV Import' AND geography='DE';");
  $pdo->commit();
  echo "Wipe: kész.\n";
}

// ====== ensure source + dataset ======
$pdo->beginTransaction();

// ef_sources
$srcName = 'UBA + ProBas + Operators (CSV)';
$insSrc = $pdo->prepare("
  INSERT INTO ef_sources (name,publisher,jurisdiction,url,version_label,published_at,last_updated,checksum_sha256,notes,created_at)
  VALUES (:name,'CSV Import','DE','',:ver, NULL, NULL, NULL, 'Batch import', NOW())
  ON DUPLICATE KEY UPDATE publisher=VALUES(publisher), version_label=VALUES(version_label)
");
$insSrc->execute([':name'=>$srcName, ':ver'=>'import-'.date('Ymd')]);

$srcId = (int)$pdo->lastInsertId();
if ($srcId===0) {
  $srcId = (int)$pdo->query("SELECT id FROM ef_sources WHERE name=".$pdo->quote($srcName))->fetchColumn();
}

// ef_datasets
$dsTitle = 'DE CSV Import';
$insDs = $pdo->prepare("
  INSERT INTO ef_datasets (source_id,title,sheet_name,version_label,coverage_year,geography,url,checksum_sha256,created_at)
  VALUES (:sid,:title,NULL,:ver,NULL,'DE',NULL,NULL,NOW())
  ON DUPLICATE KEY UPDATE version_label=VALUES(version_label)
");
$insDs->execute([':sid'=>$srcId, ':title'=>$dsTitle, ':ver'=>'import-'.date('Ymd')]);
$dsId = (int)$pdo->lastInsertId();
if ($dsId===0) {
  $dsId = (int)$pdo->query("SELECT id FROM ef_datasets WHERE source_id=$srcId AND title=".$pdo->quote($dsTitle))->fetchColumn();
}
$pdo->commit();

// ====== 2.1 Emission factors CSV -> emission_factors ======
$insEF = $pdo->prepare("
  INSERT INTO emission_factors
    (dataset_id, category, activity, scope_hint, geography, year, unit, value, co2, ch4, n2o, gwp_basis, with_upstream, methodology, source_ref, created_at)
  VALUES
    (:ds, :cat, :act, NULL, :geo, :yr, :unit, :val, NULL, NULL, NULL, NULL, 0, :meth, :src, NOW())
  ON DUPLICATE KEY UPDATE
    value=VALUES(value),
    methodology=VALUES(methodology),
    source_ref=VALUES(source_ref)
");

$countEF = 0;
foreach (csvRows($EMISSIONS_CSV) as $r) {
  // kötelező mezők
  $year  = (int)($r['year'] ?? 0);
  $geo   = $r['geography'] ?? 'DE';
  $cat   = $r['category']  ?? '';
  $act   = $r['activity']  ?? '';
  $unit  = $r['unit']      ?? '';
  $val   = $r['value']     ?? '';
  $meth  = $r['methodology'] ?? null;
  $notes = $r['notes'] ?? ($r['source_ref'] ?? null);

  if (!$year || !$cat || !$act || !$unit || $val==='') continue;

  // egység normalizálás: g -> kg
  [$unitNorm, $valNum] = unitToKg($unit, $val);

  $insEF->execute([
    ':ds'=>$dsId, ':cat'=>$cat, ':act'=>$act, ':geo'=>$geo, ':yr'=>$year,
    ':unit'=>$unitNorm, ':val'=>$valNum, ':meth'=>$meth, ':src'=>$notes
  ]);
  $countEF++;
}
echo "Emission factors import: $countEF sor.\n";

// ====== 2.2 Price CSV -> price_factors ======
$insPF = $pdo->prepare("
  INSERT INTO price_factors
    (geography,category,item,unit,value,currency,valid_from,valid_to,source,notes,created_at)
  VALUES
    (:geo,:cat,:item,:unit,:val,:cur,:from,:to,'CSV Import',:notes,NOW())
  ON DUPLICATE KEY UPDATE
    value=VALUES(value),
    notes=VALUES(notes)
");

// elfogadott fejnevek (rugalmas: sorrendtől független)
$map = [
  'geography'=>'geography', 'country'=>'geography',
  'category'=>'category', 'type'=>'category',
  'item'=>'item', 'name'=>'item',
  'unit'=>'unit',
  'value'=>'value', 'amount'=>'value',
  'currency'=>'currency',
  'valid_from'=>'valid_from', 'start_date'=>'valid_from',
  'valid_to'=>'valid_to', 'end_date'=>'valid_to',
  'source'=>'src', 'notes'=>'notes'
];

$countPF = 0;
foreach (csvRows($PRICES_CSV) as $r0) {
  // átnevezés
  $r = [];
  foreach ($r0 as $k=>$v) {
    $lk = strtolower(trim($k));
    if (isset($map[$lk])) $r[$map[$lk]] = $v;
  }
  $geo  = $r['geography'] ?? 'DE';
  $cat  = $r['category']  ?? null;
  $item = $r['item']      ?? null;
  $unit = $r['unit']      ?? null;
  $val  = $r['value']     ?? null;

  if (!$cat || !$item || !$unit || $val==='') continue;

  // ha g/… érték kerülne ide, *nem* alakítjuk át – itt „value” lehet pénz vagy fizikai egység (CSV dönt)
  $insPF->execute([
    ':geo'=>$geo, ':cat'=>$cat, ':item'=>$item, ':unit'=>$unit,
    ':val'=>normDec($val), ':cur'=>$r['currency'] ?? null,
    ':from'=>$r['valid_from'] ?? null, ':to'=>$r['valid_to'] ?? null,
    ':notes'=>$r['notes'] ?? null,
  ]);
  $countPF++;
}
echo "Price factors import: $countPF sor.\n";

echo "Kész. Használd: php tools/import_de_data.php --wipe   (újratöltéshez)\n";
