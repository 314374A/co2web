<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../app/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');

try {
    $db = db();
    $class   = is_object($db) ? get_class($db) : gettype($db);
    $methods = is_object($db) ? get_class_methods($db) : [];
    // csak a DB-vel kapcsolatos, gyanús metódusokat emeljük ki
    $likely  = array_values(array_filter($methods, fn($m) =>
        preg_match('/(exec|execute|query|run|q|raw|non|stmt|statement|sql|command|delete)/i', $m)
    ));
    echo json_encode([
        'ok'       => true,
        'db_class' => $class,
        'methods'  => $methods,
        'likely'   => $likely,
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
