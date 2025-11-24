<?php
declare(strict_types=1);
if (!function_exists('t')) { function t(string $k){ return $k; } }

function module_handle(string $action, $db, int $userId, int $orgId, array $post, array $files): void {
  if ($action !== 'upload_evidence') return;

  if (!isset($files['file']) || !is_uploaded_file($files['file']['tmp_name'])) {
    throw new RuntimeException('Upload failed');
  }

  // a public/uploads mappába tegyük
  $pub = realpath(dirname(__DIR__) . '/../public') ?: (dirname(__DIR__) . '/../public');
  $upDir = $pub . DIRECTORY_SEPARATOR . 'uploads';
  if (!is_dir($upDir)) { @mkdir($upDir, 0775, true); }

  $fnRaw = $files['file']['name'] ?? '';
  $fn    = time().'_'.preg_replace('/[^a-z0-9._-]+/i','_', $fnRaw);
  $path  = $upDir . DIRECTORY_SEPARATOR . $fn;

  if (!move_uploaded_file($files['file']['tmp_name'], $path)) {
    throw new RuntimeException('Upload failed');
  }

  $sha   = hash_file('sha256',$path);
  $title = ($post['e_title'] ?? '') ?: $fn;

  $db->insert('evidence_store', [
    'title'=>$title,'path'=>'uploads/'.$fn,'sha256'=>$sha,'uploaded_by'=>$userId
  ]);
  $db->insert('audit_log', [
    'user_id'=>$userId,'action'=>'upload_evidence','entity'=>'evidence','entity_id'=>$db->lastInsertId(),
    'details'=>$fn
  ]);

  $_SESSION['flash']['ok'] = t('flash.ok.evidence');
}
