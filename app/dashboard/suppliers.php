<?php
declare(strict_types=1);
if (!function_exists('t')) { function t(string $k){ return $k; } }

function module_handle(string $action, $db, int $userId, int $orgId, array $post, array $files): void {
  if ($action !== 'add_supplier') return;

  $name  = trim((string)($post['s_name'] ?? ''));
  $email = trim((string)($post['s_email'] ?? ''));

  if ($name === '') throw new RuntimeException('Invalid supplier name');

  $db->insert('suppliers', ['name'=>$name,'email'=>$email,'status'=>'invited']);
  $db->insert('audit_log', [
    'user_id'=>$userId,'action'=>'add_supplier','entity'=>'suppliers','entity_id'=>$db->lastInsertId(),
    'details'=>json_encode(['name'=>$name,'email'=>$email], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)
  ]);

  $_SESSION['flash']['ok'] = t('flash.ok.supplier');
}
