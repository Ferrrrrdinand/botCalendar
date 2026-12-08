<?php

declare(strict_types=1);

/**
 * Telegram Webhook Endpoint.
 * URL: https://yourdomain.com/.../public/webhook.php
 */

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Container;

header('Content-Type: application/json; charset=utf-8');

$container = new Container();
$config = $container->config();

// Verify Telegram secret token header if configured
$expectedSecret = $config['telegram']['webhook_secret'] ?? '';
if ($expectedSecret !== '') {
    $receivedSecret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
    if (!hash_equals($expectedSecret, $receivedSecret)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Forbidden']);
        exit;
    }
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false || $rawBody === '') {
    echo json_encode(['ok' => true, 'message' => 'Empty payload']);
    exit;
}

$update = json_decode($rawBody, true);
if (!is_array($update)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

try {
    $telegram = $container->telegram();
    $secretary = $container->secretary();
    $pdo = $container->pdo();

    // Track every private & group chat automatically
    $recordChat = static function (\PDO $pdo, array $chat, bool $active = true): void {
        $cid = (int) ($chat['id'] ?? 0);
        if ($cid === 0) {
            return;
        }
        $type = (string) ($chat['type'] ?? ($cid < 0 ? 'group' : 'private'));
        $title = (string) ($chat['title'] ?? $chat['first_name'] ?? $chat['username'] ?? '');
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO known_chats (chat_id, chat_type, title, is_active)
                 VALUES (:cid, :ctype, :title, :active)
                 ON DUPLICATE KEY UPDATE chat_type = VALUES(chat_type), title = VALUES(title), is_active = VALUES(is_active)'
            );
            $stmt->execute([
                'cid' => $cid,
                'ctype' => $type,
                'title' => $title !== '' ? $title : null,
                'active' => $active ? 1 : 0,
            ]);
        } catch (Throwable) {
        }
    };

    if (isset($update['my_chat_member']['chat'])) {
        $status = (string) ($update['my_chat_member']['new_chat_member']['status'] ?? 'member');
        $isActive = !in_array($status, ['left', 'kicked'], true);
        $recordChat($pdo, $update['my_chat_member']['chat'], $isActive);
    }

    if (isset($update['callback_query'])) {
        $cq = $update['callback_query'];
        if (isset($cq['message']['chat'])) {
            $recordChat($pdo, $cq['message']['chat'], true);
        }
        $telegram->answerCallbackQuery((string) $cq['id']);
        $chatId = (int) ($cq['message']['chat']['id'] ?? 0);
        $userId = (int) ($cq['from']['id'] ?? 0);
        $data = (string) ($cq['data'] ?? '');
        if ($chatId !== 0 && $userId > 0 && $data !== '') {
            $res = $secretary->handleTelegramMessage(
                $userId,
                $chatId,
                $data,
                $cq['from']['username'] ?? null,
                $cq['from']['first_name'] ?? null,
                $cq['from']['last_name'] ?? null
            );
            $telegram->sendMessage($chatId, $res['text'], 'HTML', $res['reply_markup']);
        }
    } elseif (isset($update['message']['text'])) {
        $msg = $update['message'];
        $recordChat($pdo, $msg['chat'] ?? [], true);
        $chatId = (int) $msg['chat']['id'];
        $from = $msg['from'] ?? [];
        $telegramUserId = (int) ($from['id'] ?? $chatId);
        $text = (string) $msg['text'];

        if (isset($msg['reply_to_message'])) {
            $secretary->setReplyContext(
                (int) ($msg['reply_to_message']['message_id'] ?? 0),
                (int) ($msg['reply_to_message']['from']['id'] ?? 0),
                (string) ($msg['reply_to_message']['from']['first_name'] ?? $msg['reply_to_message']['from']['username'] ?? 'Member')
            );
        }

        $res = $secretary->handleTelegramMessage(
            $telegramUserId,
            $chatId,
            $text,
            $from['username'] ?? null,
            $from['first_name'] ?? null,
            $from['last_name'] ?? null
        );

        $telegram->sendMessage($chatId, $res['text'], 'HTML', $res['reply_markup']);
    } elseif (isset($update['message']['photo']) && is_array($update['message']['photo'])) {
        $msg = $update['message'];
        $recordChat($pdo, $msg['chat'] ?? [], true);
        $chatId = (int) $msg['chat']['id'];
        $from = $msg['from'] ?? [];
        $telegramUserId = (int) ($from['id'] ?? $chatId);
        $photos = $msg['photo'];
        $bestPhoto = end($photos);
        $fileId = (string) ($bestPhoto['file_id'] ?? '');

        if ($fileId !== '') {
            $fileInfo = $telegram->getFile($fileId);
            $filePath = (string) ($fileInfo['result']['file_path'] ?? '');
            if ($filePath !== '') {
                $ext = pathinfo($filePath, PATHINFO_EXTENSION) ?: 'jpg';
                $imageBytes = $telegram->downloadFileContent($filePath);
                $reply = $secretary->handleClassSchedulePhoto(
                    $telegramUserId,
                    $chatId,
                    $imageBytes,
                    $ext,
                    $msg['caption'] ?? null,
                    $from['username'] ?? null,
                    $from['first_name'] ?? null,
                    $from['last_name'] ?? null
                );
                $telegram->sendMessage($chatId, $reply, 'HTML', \App\Service\TelegramKeyboard::mainMenuReplyKeyboard());
            }
        }
    }

    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    error_log('[Webhook Error] ' . $e->getMessage());
    if (!empty($config['app']['debug'])) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    } else {
        // Return 200 to prevent Telegram from retrying malformed updates endlessly
        echo json_encode(['ok' => true]);
    }
}
