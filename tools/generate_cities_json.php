<?php
// INPUT: D:\co2web\data\cities5000.txt  (vagy cities1000.txt)
// OUTPUT: D:\co2web\data\cities.json

$inDir = __DIR__ . '/../data';
$out   = __DIR__ . '/../data/cities.json';

// (nem kötelező) ha letöltöd a countryInfo.txt-t is ide, akkor szebb lesz a country neve
$countryMap = [];
$countryInfo = $inDir . '/countryInfo.txt';
if (is_file($countryInfo)) {
  $fh = fopen($countryInfo, 'r');
  while (($l = fgets($fh)) !== false) {
    if ($l[0] === '#') continue;
    $p = explode("\t", trim($l));
    if (count($p) >= 5) $countryMap[$p[0]] = $p[4]; // ISO -> Country name
  }
  fclose($fh);
}

// Keresd meg a cities*.txt fájl(oka)t a data mappában
$files = glob($inDir . '/cities*.txt');
if (!$files) { echo "Nincs cities*.txt a data mappában.\n"; exit(1); }

$cities = [];
foreach ($files as $file) {
  $fh = fopen($file, 'r');
  if (!$fh) { echo "Nem tudom megnyitni: $file\n"; continue; }
  while (($line = fgets($fh)) !== false) {
    $parts = explode("\t", trim($line));
    if (count($parts) < 12) continue;
    // geonames: 0=name, 1=asciiname, 8=country code
    $name    = $parts[1] ?: $parts[0];  // város neve (ascii, vagy normál)
    $cc      = $parts[8];               // ország kód (pl. HU)
    $country = $countryMap[$cc] ?? $cc; // ország neve, ha tudjuk, különben kód
    $label = trim($name . ', ' . $country, " ,"); // "Budapest, Hungary"
    $cities[$label] = true; // egyedisítés
  }
  fclose($fh);
}

// tömbbé alakít, rendez, JSON-ba kiír
$list = array_keys($cities);
sort($list, SORT_FLAG_CASE | SORT_STRING);

file_put_contents($out, json_encode($list, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "Kész: " . count($list) . " város -> " . $out . "\n";
