<?php

declare(strict_types=1);

/**
 * Helper endpoint to register or inspect the Telegram Webhook.
 * Usage: https://yourdomain.com/.../public/setup-webhook.php?key=YOUR_SETUP_SECRET_KEY
 */

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Container;

header('Content-Type: application/json; charset=utf-8');

$container = new Container();
$config = $container->config();

$expectedKey = $config['app']['setup_secret_key'] ?? '';
$providedKey = $_GET['key'] ?? '';

if ($expectedKey === '' || !hash_equals($expectedKey, (string) $providedKey)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid setup key']);
    exit;
}

$action = $_GET['action'] ?? 'set';
$telegram = $container->telegram();

try {
    if ($action === 'info') {
        echo json_encode($telegram->getWebhookInfo(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $baseUrl = $config['app']['base_url'];
    if ($baseUrl === '') {
        throw new RuntimeException('APP_BASE_URL is not configured in .env');
    }

    $webhookUrl = $baseUrl . '/webhook.php';
    $secret = $config['telegram']['webhook_secret'] ?? '';

    $result = $telegram->setWebhook($webhookUrl, $secret);
    echo json_encode([
        'webhook_url' => $webhookUrl,
        'telegram_response' => $result,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
