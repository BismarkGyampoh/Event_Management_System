<?php
require_once __DIR__ . '/config/database.php';

header('Content-Type: application/json');
try {
    $database = getDbConnection()->query('SELECT 1')->fetchColumn();
    http_response_code($database === 1 || $database === '1' ? 200 : 503);
    echo json_encode([
        'status' => $database === 1 || $database === '1' ? 'ok' : 'degraded',
        'database' => $database === 1 || $database === '1' ? 'connected' : 'unavailable',
    ]);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['status' => 'degraded', 'database' => 'unavailable']);
}
