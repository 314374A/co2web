<?php
header('Content-Type: application/json; charset=utf-8');
$q = trim($_GET['q'] ?? '');
if ($q === '' || strlen($q) < 2) { echo json_encode([]); exit; }

$fn = __DIR__ . '/data/cities.json';
if (!is_file($fn)) { echo json_encode([]); exit; }

$list = json_decode(file_get_contents($fn), true);
$qL = mb_strtolower($q, 'UTF-8');
$out = [];

foreach ($list as $c) {
  if (mb_stripos($c, $qL, 0, 'UTF-8') !== false) {
    $out[] = $c;
    if (count($out) >= 30) break; // max 30 találat
  }
}

echo json_encode($out);
