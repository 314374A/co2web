<?php
declare(strict_types=1);

// Minimal AJAX endpoint for dashboard actions (CSRF protected, returns JSON)
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/context.php'; // gives $db and helpers

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'POST') {
  echo json_encode(['ok' => false, 'err' => 'method']);
  exit;
}

$token = (string)($_POST['csrf'] ?? '');
if (!csrf_validate('dash', $token)) {
  echo json_encode(['ok' => false, 'err' => 'csrf']);
  exit;
}

$action = (string)($_POST['action'] ?? '');
try {
  if ($action === 'del_activity') {
    require_once __DIR__ . '/inventory.php';
    if (!function_exists('module_handle')) throw new RuntimeException('module missing');
    // module_handle will throw on errors; wrap to convert to JSON
    module_handle('del_activity', $db, (int)($_SESSION['user']['id'] ?? 0), 1, $_POST, $_FILES);
    echo json_encode(['ok' => true]);
    exit;
  }
  echo json_encode(['ok' => false, 'err' => 'unknown action']);
  exit;
} catch (Throwable $e) {
  error_log('[ajax] ' . $e->getMessage());
  echo json_encode(['ok' => false, 'err' => $e->getMessage()]);
  exit;
}

