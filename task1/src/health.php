<?php
require __DIR__ . '/db.php';
header('Content-Type: application/json');

try {
    db()->query('SELECT 1');
    echo json_encode(['status' => 'ok', 'database' => 'up']);
} catch (Throwable $e) {
    http_response_code(503);   // "Service Unavailable"
    echo json_encode(['status' => 'error', 'database' => 'down']);
}
