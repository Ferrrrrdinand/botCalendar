<?php

declare(strict_types=1);

/**
 * Official Meta WhatsApp Cloud API Webhook Endpoint.
 * URL: https://bot.ngalamfixpro.com/wa-webhook.php
 */

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Container;

$container = new Container();
$config = $container->config();
$waConfig = $config['whatsapp'] ?? [];

// 1. Meta Webhook Verification (GET)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $mode = $_GET['hub_mode'] ?? $_GET['hub.mode'] ?? '';
    $token = $_GET['hub_verify_token'] ?? $_GET['hub.verify_token'] ?? '';
    $challenge = $_GET['hub_challenge'] ?? $_GET['hub.challenge'] ?? '';

    $expectedToken = (string) ($waConfig['verify_token'] ?? '');
    if ($mode === 'subscribe' && $expectedToken !== '' && hash_equals($expectedToken, (string) $token)) {
        http_response_code(200);
        header('Content-Type: text/plain; charset=utf-8');
        echo $challenge;
        exit;
    }

    http_response_code(403);
    echo 'Forbidden';
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$rawBody = file_get_contents('php://input');
if ($rawBody === false || $rawBody === '') {
    echo json_encode(['ok' => true]);
    exit;
}

// 2. Optional X-Hub-Signature-256 verification when WHATSAPP_APP_SECRET is set
$appSecret = (string) ($waConfig['app_secret'] ?? '');
if ($appSecret !== '') {
    $signature = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
    $expectedSig = 'sha256=' . hash_hmac('sha256', $rawBody, $appSecret);
    if (!hash_equals($expectedSig, $signature)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid signature']);
        exit;
    }
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

try {
    $secretary = $container->secretary();
    $whatsapp = $container->whatsapp();

    foreach (($payload['entry'] ?? []) as $entry) {
        foreach (($entry['changes'] ?? []) as $change) {
            $value = $change['value'] ?? [];
            $contacts = $value['contacts'] ?? [];
            $contactName = $contacts[0]['profile']['name'] ?? null;

            foreach (($value['messages'] ?? []) as $msg) {
                if (($msg['type'] ?? '') !== 'text') {
                    continue;
                }
                $fromPhone = (string) ($msg['from'] ?? '');
                $text = (string) ($msg['text']['body'] ?? '');
                if ($fromPhone === '' || trim($text) === '') {
                    continue;
                }

                $reply = $secretary->handleWhatsAppMessage($fromPhone, $contactName, $text);
                if ($whatsapp->isConfigured()) {
                    $whatsapp->sendTextMessage($fromPhone, $reply);
                }
            }
        }
    }

    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    error_log('[WA Webhook Error] ' . $e->getMessage());
    echo json_encode(['ok' => true]);
}
