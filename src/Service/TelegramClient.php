<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;

/**
 * Lightweight Telegram Bot API client using native PHP cURL (shared-hosting friendly).
 */
final class TelegramClient
{
    private string $baseUrl;

    public function __construct(private string $botToken)
    {
        $this->baseUrl = 'https://api.telegram.org/bot' . $this->botToken;
    }

    /**
     * @param array<string, mixed>|null $replyMarkup
     * @return array<string, mixed>
     */
    public function sendMessage(int $chatId, string $text, string $parseMode = 'HTML', ?array $replyMarkup = null): array
    {
        $payload = [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => $parseMode,
            'disable_web_page_preview' => true,
        ];

        if ($replyMarkup !== null) {
            $payload['reply_markup'] = $replyMarkup;
        }

        return $this->request('sendMessage', $payload);
    }

    /**
     * Send a local file (e.g. SQL database backup) as a Telegram document.
     *
     * @return array<string, mixed>
     */
    public function sendDocument(int $chatId, string $filePath, string $caption = ''): array
    {
        if ($this->botToken === '') {
            throw new RuntimeException('TELEGRAM_BOT_TOKEN is not configured.');
        }

        $ch = curl_init($this->baseUrl . '/sendDocument');
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        $post = [
            'chat_id' => $chatId,
            'document' => new \CURLFile($filePath),
        ];
        if ($caption !== '') {
            $post['caption'] = $caption;
            $post['parse_mode'] = 'HTML';
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => $post,
            CURLOPT_TIMEOUT => 30,
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('Telegram sendDocument failed: ' . $error);
        }

        return json_decode($response, true) ?: [];
    }

    /**
     * @return array<string, mixed>
     */
    public function answerCallbackQuery(string $callbackQueryId, string $text = ''): array
    {
        return $this->request('answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text' => $text,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function setWebhook(string $url, string $secretToken = ''): array
    {
        $payload = [
            'url' => $url,
            'allowed_updates' => ['message', 'callback_query', 'my_chat_member'],
        ];
        if ($secretToken !== '') {
            $payload['secret_token'] = $secretToken;
        }
        return $this->request('setWebhook', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function getWebhookInfo(): array
    {
        return $this->request('getWebhookInfo', []);
    }

    /**
     * @return array<string, mixed>
     */
    public function getChatMember(int $chatId, int $userId): array
    {
        return $this->request('getChatMember', ['chat_id' => $chatId, 'user_id' => $userId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getChatAdministrators(int $chatId): array
    {
        return $this->request('getChatAdministrators', ['chat_id' => $chatId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function banChatMember(int $chatId, int $userId): array
    {
        return $this->request('banChatMember', ['chat_id' => $chatId, 'user_id' => $userId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function unbanChatMember(int $chatId, int $userId, bool $onlyIfBanned = false): array
    {
        return $this->request('unbanChatMember', [
            'chat_id' => $chatId,
            'user_id' => $userId,
            'only_if_banned' => $onlyIfBanned,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function restrictChatMember(int $chatId, int $userId, bool $canSendMessages): array
    {
        return $this->request('restrictChatMember', [
            'chat_id' => $chatId,
            'user_id' => $userId,
            'permissions' => [
                'can_send_messages' => $canSendMessages,
                'can_send_audios' => $canSendMessages,
                'can_send_documents' => $canSendMessages,
                'can_send_photos' => $canSendMessages,
                'can_send_videos' => $canSendMessages,
                'can_send_other_messages' => $canSendMessages,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function createChatInviteLink(int $chatId, ?string $name = null): array
    {
        $payload = ['chat_id' => $chatId];
        if ($name !== null) {
            $payload['name'] = $name;
        }
        return $this->request('createChatInviteLink', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function pinChatMessage(int $chatId, int $messageId): array
    {
        return $this->request('pinChatMessage', ['chat_id' => $chatId, 'message_id' => $messageId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getFile(string $fileId): array
    {
        return $this->request('getFile', ['file_id' => $fileId]);
    }

    public function downloadFileContent(string $filePath): string
    {
        if ($this->botToken === '') {
            throw new RuntimeException('TELEGRAM_BOT_TOKEN is not configured.');
        }

        $url = 'https://api.telegram.org/file/bot' . $this->botToken . '/' . ltrim($filePath, '/');
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $data = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($data === false || $code >= 400) {
            throw new RuntimeException('Failed to download Telegram file: ' . $err);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function request(string $method, array $payload): array
    {
        if ($this->botToken === '') {
            throw new RuntimeException('TELEGRAM_BOT_TOKEN is not configured.');
        }

        $ch = curl_init($this->baseUrl . '/' . $method);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('Telegram API request failed: ' . $error);
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Invalid JSON response from Telegram API.');
        }

        return $decoded;
    }
}
