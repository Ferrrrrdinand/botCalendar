<?php

declare(strict_types=1);

/**
 * Lightweight read-only Hosting Health Agent (for shared hosting without cPanel API Tokens).
 */

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Container;

header('Content-Type: application/json; charset=utf-8');

$container = new Container();
$expectedKey = (string) ($container->config()['app']['setup_secret_key'] ?? '');
$providedKey = (string) ($_GET['key'] ?? $_SERVER['HTTP_X_AGENT_KEY'] ?? '');

if ($expectedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Forbidden']);
    exit;
}

$free = @disk_free_space(__DIR__);
$total = @disk_total_space(__DIR__);

echo json_encode([
    'ok' => true,
    'php_version' => PHP_VERSION,
    'server_time' => date('Y-m-d H:i:s'),
    'disk_free_gb' => $free !== false ? round($free / 1073741824, 2) : null,
    'disk_total_gb' => $total !== false ? round($total / 1073741824, 2) : null,
    'hostname' => gethostname() ?: 'unknown',
]);
