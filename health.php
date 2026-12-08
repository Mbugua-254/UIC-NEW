<?php
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    db()->query('SELECT 1');
    echo 'ok';
} catch (Throwable $exception) {
    error_log('Render health check failed: ' . $exception->getMessage());
    http_response_code(503);
    echo 'database unavailable';
}
