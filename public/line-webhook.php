<?php

declare(strict_types=1);

/**
 * Official LINE Messaging API Webhook Endpoint.
 * URL: https://bot.toolsparthp.site/line-webhook.php
 */

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Container;

header('Content-Type: application/json; charset=utf-8');

$container = new Container();
$line = $container->line();

$rawBody = file_get_contents('php://input');
if ($rawBody === false || $rawBody === '') {
    echo json_encode(['ok' => true]);
    exit;
}

$signature = (string) ($_SERVER['HTTP_X_LINE_SIGNATURE'] ?? '');
if (!$line->verifySignature($rawBody, $signature)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid LINE signature']);
    exit;
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

try {
    $secretary = $container->secretary();

    foreach (($payload['events'] ?? []) as $event) {
        if (!is_array($event)) {
            continue;
        }
        $type = (string) ($event['type'] ?? '');
        $replyToken = (string) ($event['replyToken'] ?? '');
        $lineUserId = (string) ($event['source']['userId'] ?? '');

        if ($lineUserId === '' || $replyToken === '') {
            continue;
        }

        if ($type === 'follow') {
            $profile = $line->getProfile($lineUserId);
            $name = is_array($profile) ? ($profile['displayName'] ?? null) : null;
            $reply = $secretary->handleLineMessage($lineUserId, $name, '/start');
            if ($line->isConfigured()) {
                $line->replyText($replyToken, $reply);
            }
            continue;
        }

        if ($type === 'message' && ($event['message']['type'] ?? '') === 'text') {
            $text = (string) ($event['message']['text'] ?? '');
            if (trim($text) === '') {
                continue;
            }
            $profile = $line->getProfile($lineUserId);
            $name = is_array($profile) ? ($profile['displayName'] ?? null) : null;
            $reply = $secretary->handleLineMessage($lineUserId, $name, $text);
            if ($line->isConfigured()) {
                $line->replyText($replyToken, $reply);
            }
        }
    }

    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    error_log('[LINE Webhook Error] ' . $e->getMessage());
    echo json_encode(['ok' => true]);
}
