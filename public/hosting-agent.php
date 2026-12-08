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

$databases = [];
$totalDbMb = 0.0;
try {
    $pdo = $container->pdo();
    $rows = $pdo->query(
        "SELECT table_schema AS db_name,
                ROUND(COALESCE(SUM(data_length + index_length), 0) / 1048576, 2) AS size_mb,
                COUNT(*) AS table_count
         FROM information_schema.TABLES
         WHERE table_schema NOT IN ('information_schema', 'mysql', 'performance_schema', 'sys')
         GROUP BY table_schema
         ORDER BY size_mb DESC"
    )->fetchAll();

    foreach ($rows as $row) {
        $sizeMb = round((float) ($row['size_mb'] ?? 0), 2);
        $totalDbMb += $sizeMb;
        $databases[] = [
            'name' => (string) ($row['db_name'] ?? ''),
            'size_mb' => $sizeMb,
            'tables' => (int) ($row['table_count'] ?? 0),
        ];
    }
} catch (Throwable) {
    $databases = [];
}

$appCommit = null;
$gitHead = dirname(__DIR__) . '/.git/HEAD';
if (is_file($gitHead)) {
    $head = trim((string) @file_get_contents($gitHead));
    if (str_starts_with($head, 'ref: ')) {
        $refFile = dirname(__DIR__) . '/.git/' . trim(substr($head, 5));
        if (is_file($refFile)) {
            $appCommit = substr(trim((string) @file_get_contents($refFile)), 0, 7);
        }
    } elseif ($head !== '') {
        $appCommit = substr($head, 0, 7);
    }
}

echo json_encode([
    'ok' => true,
    'php_version' => PHP_VERSION,
    'server_time' => date('Y-m-d H:i:s'),
    'disk_free_gb' => $free !== false ? round($free / 1073741824, 2) : null,
    'disk_total_gb' => $total !== false ? round($total / 1073741824, 2) : null,
    'hostname' => gethostname() ?: 'unknown',
    'app_commit' => $appCommit,
    'db_quota_mb' => 2048,
    'total_db_mb' => round($totalDbMb, 2),
    'databases' => $databases,
]);
