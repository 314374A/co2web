<?php
declare(strict_types=1);
if (!function_exists('t')) { function t(string $k){ return $k; } }

function module_handle(string $action, $db, int $userId, int $orgId, array $post, array $files): void {
  if ($action !== 'add_target') return;

  $YEAR_MIN = 1900; $YEAR_MAX = (int)date('Y')+50;
  $year = function(?string $y,int $min,int $max){ if($y===null||$y==='')return null;
    if(!preg_match('/^\d{4}$/',$y))return null; $yi=(int)$y; return max($min,min($max,$yi)); };
  $dec  = function(?string $s){ if($s===null||$s==='')return null; $s=str_replace(',','.',$s);
    return preg_match('/^\d+(\.\d+)?$/',$s)?(float)$s:null; };

  $name  = $post['t_name'] ?? null;
  $base  = $year($post['t_base'] ?? null, $YEAR_MIN, (int)date('Y'));
  $tyear = $year($post['t_year'] ?? null, $YEAR_MIN, $YEAR_MAX);
  $type  = $post['t_type'] ?? null;
  $value = $dec($post['t_value'] ?? null);
  $owner = $post['t_owner'] ?? null;

  if (!$name || $base===null || $tyear===null || !$type || $value===null)
    throw new RuntimeException('Invalid target payload');

  $db->insert('targets', [
    'name'=>$name,'base_year'=>$base,'target_year'=>$tyear,
    'target_type'=>$type,'target_value'=>$value,'owner'=>$owner
  ]);

  $_SESSION['flash']['ok'] = t('flash.ok.target');
}
