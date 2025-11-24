<?php
declare(strict_types=1);

// ------------------------------------------------------------------
// LOGGING SETUP
// ------------------------------------------------------------------
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/php_error.log');

if (!function_exists('pdebug')) {
  function pdebug(string $msg): void {
    $file = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/period_debug.log';
    @file_put_contents($file, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
  }
}

// I18n stub
if (!function_exists('t')) { function t(string $k){ return $k; } }

// Safe audit
if (!function_exists('audit_safe')) {
  function audit_safe($db, array $row): void {
    try { $db->insert('audit_log', $row); }
    catch (Throwable $e) { pdebug('AUDIT SKIPPED: '.$e->getMessage()); }
  }
}

// ------------------------------------------------------------------
// MODULE HANDLE
// ------------------------------------------------------------------
if (!function_exists('module_handle')) {
function module_handle(string $action, $db, int $userId, int $orgId, array $post, array $files): void
{
    pdebug('REQUEST METHOD='.( $_SERVER['REQUEST_METHOD'] ?? '' ).' ACTION='.$action);

    // CSRF ellenőrzés
    if (function_exists('csrf_validate')) {
        $csrf = $post['csrf'] ?? ($post['dash'] ?? '');
        if (!csrf_validate('dash', $csrf)) {
            pdebug('CSRF FAILED');
            throw new RuntimeException('Invalid CSRF token');
        }
    }

    // ------------------------------------------------------------------
    // ADD ACTIVITY
    // ------------------------------------------------------------------
    if ($action === 'add_activity') {
        pdebug('[POST] '.json_encode($post, JSON_UNESCAPED_SLASHES));

        $scope   = trim((string)($post['scope']    ?? ''));
        $type    = trim((string)($post['type']     ?? ''));
        $qtyRaw  = trim((string)($post['quantity'] ?? ''));
        $unit    = trim((string)($post['unit']     ?? ''));
        $source  = trim((string)($post['source']   ?? ''));

        if ($scope === '' || $type === '' || $unit === '') {
            throw new RuntimeException('Missing required fields (scope/type/unit)');
        }

        $qty = (float) str_replace(',', '.', preg_replace('~[^\d\.,\-]~', '', $qtyRaw));
        if (!is_finite($qty) || $qty < 0) {
            throw new RuntimeException('Invalid quantity');
        }

        // --- Period ---
        $ps = trim((string)($post['period_start_iso'] ?? $post['period_start'] ?? ''));
        $pe = trim((string)($post['period_end_iso']   ?? $post['period_end']   ?? ''));
        if ($ps === '' && $pe !== '') $ps = $pe;
        if ($pe === '' && $ps !== '') $pe = $ps;

        if ($ps === '' || $pe === '') {
            throw new RuntimeException('Invalid period');
        }
        if (strcmp($ps, $pe) > 0) {
            [$ps, $pe] = [$pe, $ps];
        }

        $row = [
            'org_id'       => $orgId ?: 1,
            'created_by'   => $userId ?: null,
            'scope'        => $scope,
            'type'         => $type,
            'quantity'     => $qty,
            'unit'         => $unit,
            'source'       => $source,
            'period_start' => $ps,
            'period_end'   => $pe,
        ];
        if ($userId > 0) $row['user_id'] = $userId;

        // Mentés
        try {
            $db->insert('activity_data', $row);
            $newId = (int) ($db->lastInsertId() ?: 0);
            pdebug("INSERT OK id=$newId");

            // Simple emissions calc (demo)
            $factors = ['kwh'=>0.233, 'l'=>2.31, 'm3'=>2.0, 'm³'=>2.0, 'km'=>0.12];
            $f = $factors[strtolower($unit)] ?? null;
            if ($f !== null && $newId > 0) {
                $db->insert('emissions_calc', [
                    'activity_id'=>$newId,
                    'kgco2e'=>round($qty*$f,6),
                    'method'=>'simple_factor',
                    'factor_id'=>null,
                    'factor_val'=>$f,
                    'unit'=>$unit
                ]);
                pdebug("EMISSIONS CALC OK id=$newId");
            }

            // Audit
            audit_safe($db, [
                'user_id'=>$userId, 'action'=>'add_activity',
                'entity'=>'activity_data', 'entity_id'=>$newId,
                'details'=>json_encode(['scope'=>$scope,'type'=>$type,'period'=>[$ps,$pe]], JSON_UNESCAPED_SLASHES)
            ]);

            $_SESSION['flash']['ok'] = 'Activity saved successfully';
            return;

        } catch (Throwable $e) {
            pdebug('DB ERROR: '.$e->getMessage());
            throw new RuntimeException('Database insert failed: '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // DELETE ACTIVITY
    // ------------------------------------------------------------------
    if (in_array($action, ['del_activity','delete_activity'], true)) {
        $id = (int)($post['id'] ?? 0);
        if ($id <= 0) throw new RuntimeException('Invalid ID');

        $db->execute("DELETE FROM activity_data WHERE id=?", [$id]);
        audit_safe($db, [
            'user_id'=>$userId, 'action'=>'delete_activity', 'entity'=>'activity_data',
            'entity_id'=>$id, 'details'=>'soft=0'
        ]);

        $_SESSION['flash']['ok'] = 'Activity deleted';
        return;
    }

    throw new RuntimeException('Unknown action: '.$action);
}}
