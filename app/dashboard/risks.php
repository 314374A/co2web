<?php
declare(strict_types=1);
if (!function_exists('t')) { function t(string $k){ return $k; } }

function module_handle(string $action, $db, int $userId, int $orgId, array $post, array $files): void {
  if ($action !== 'add_risk') return;

  $dec = function(?string $s){ if($s===null||$s==='')return null; $s=str_replace(',','.',$s);
    return preg_match('/^\d+(\.\d+)?$/',$s)?(float)$s:null; };

  $kind   = $post['r_kind'] ?? null;
  $title  = $post['r_title'] ?? null;
  $impact = $post['r_impact'] ?? null;
  $capex  = $dec($post['r_capex'] ?? null);
  $opex   = $dec($post['r_opex'] ?? null);
  $mit    = $post['r_mit'] ?? null;

  if (!in_array($kind,['risk','opportunity'],true)) throw new RuntimeException('Invalid r_kind');
  if (!$title) throw new RuntimeException('Invalid r_title');

  $db->insert('risks_opps', [
    'kind'=>$kind,'title'=>$title,'impact'=>$impact,
    'capex_impact'=>$capex,'opex_impact'=>$opex,'mitigation'=>$mit
  ]);

  $_SESSION['flash']['ok'] = t('flash.ok.risk');
}
