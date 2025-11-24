<?php
declare(strict_types=1);
if (!function_exists('t')) { function t(string $k){ return $k; } }

function module_handle(string $action, $db, int $userId, int $orgId, array $post, array $files): void {
  if ($action === 'add_activity') {

    $PERIOD_MIN = '2000-01-01';
    $PERIOD_MAX = date('Y-m-d');

    $dec = function(?string $s){ if($s===null||$s==='')return null; $s=str_replace(',','.',$s);
      return preg_match('/^\d+(\.\d+)?$/',$s)?(float)$s:null; };
    $dat = function(?string $d,string $min,string $max){ if(!$d)return null; $dt=DateTime::createFromFormat('Y-m-d',$d);
      if(!$dt||$dt->format('Y-m-d')!==$d) return null; if($d<$min)$d=$min; if($d>$max)$d=$max; return $d; };

    $scope    = $post['scope'] ?? null;
    $scope3   = $post['scope3_cat'] ?? null;
    $type     = $post['type'] ?? null;
    $quantity = $dec($post['quantity'] ?? null);
    $unit     = $post['unit'] ?? null;
    $period   = $dat($post['period'] ?? null, $PERIOD_MIN, $PERIOD_MAX);
    $source   = $post['source'] ?? null;

    if (!in_array($scope,['S1','S2','S3'],true)) throw new RuntimeException('Invalid scope');
    if ($scope !== 'S3') $scope3 = null;
    if (!$type) throw new RuntimeException('Invalid type');
    if ($quantity === null) throw new RuntimeException('Invalid quantity');
    if (!$unit) throw new RuntimeException('Invalid unit');
    if ($period === null) throw new RuntimeException('Invalid period');

    $db->insert('activity_data', [
      'org_id'=>$orgId,'user_id'=>$userId,'scope'=>$scope,'scope3_cat'=>$scope3,
      'type'=>$type,'quantity'=>$quantity,'unit'=>$unit,'period'=>$period,'source'=>$source
    ]);

    $id=(int)$db->lastInsertId();
    $db->insert('audit_log', [
      'user_id'=>$userId,'action'=>'create_activity','entity'=>'activity_data','entity_id'=>$id,
      'details'=>json_encode([
        'scope'=>$scope,'scope3_cat'=>$scope3,'type'=>$type,'quantity'=>$quantity,'unit'=>$unit,'period'=>$period,'source'=>$source
      ], JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)
    ]);

    $_SESSION['flash']['ok'] = t('flash.ok.activity');
    return;
  }

  if ($action === 'del_activity') {
    $id = (int)($post['id'] ?? 0);
    if ($id <= 0) throw new RuntimeException('Invalid id');
    // Optionally restrict by org/user ownership here if needed
    $db->execute("DELETE FROM activity_data WHERE id=?", [$id]);
    $db->insert('audit_log', ['user_id'=>$userId,'action'=>'delete_activity','entity'=>'activity_data','entity_id'=>$id,'details'=>'via_ajax_or_form']);
    // For normal POST flow, set flash
    if (!empty($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST') {
      $_SESSION['flash']['ok'] = t('flash.ok.deleted');
    }
    return;
  }
}
