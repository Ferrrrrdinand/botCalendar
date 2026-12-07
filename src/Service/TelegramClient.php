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
