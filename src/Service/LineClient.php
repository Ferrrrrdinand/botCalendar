<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;

/**
 * Official LINE Messaging API client using native PHP cURL.
 */
final class LineClient
{
    private const API_BASE = 'https://api.line.me/v2/bot';

    public function __construct(
        private string $channelAccessToken,
        private string $channelSecret = ''
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->channelAccessToken !== '';
    }

    public function verifySignature(string $rawBody, string $signatureHeader): bool
    {
        if ($this->channelSecret === '') {
            return true;
        }
        if ($signatureHeader === '') {
            return false;
        }
        $expected = base64_encode(hash_hmac('sha256', $rawBody, $this->channelSecret, true));
        return hash_equals($expected, $signatureHeader);
    }

    /**
     * @return array<string, mixed>
     */
    public function replyText(string $replyToken, string $text, bool $withQuickReply = true): array
    {
        $message = [
            'type' => 'text',
            'text' => self::htmlToPlainText($text),
        ];
        if ($withQuickReply) {
            $message['quickReply'] = self::defaultQuickReply();
        }

        return $this->post('/message/reply', [
            'replyToken' => $replyToken,
            'messages' => [$message],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function pushText(string $lineUserId, string $text): array
    {
        return $this->post('/message/push', [
            'to' => $lineUserId,
            'messages' => [[
                'type' => 'text',
                'text' => self::htmlToPlainText($text),
                'quickReply' => self::defaultQuickReply(),
            ]],
        ]);
    }

    /**
     * @return ?array<string, mixed>
     */
    public function getProfile(string $lineUserId): ?array
    {
        if (!$this->isConfigured() || $lineUserId === '') {
            return null;
        }

        $ch = curl_init(self::API_BASE . '/profile/' . rawurlencode($lineUserId));
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->channelAccessToken],
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
        ]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res === false || $code >= 400) {
            return null;
        }
        $decoded = json_decode($res, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultQuickReply(): array
    {
        $items = [
            ['label' => '📅 Hari Ini', 'text' => '/today'],
            ['label' => '📆 Besok', 'text' => '/tomorrow'],
            ['label' => '🗓️ Minggu Ini', 'text' => '/week'],
            ['label' => '📝 Tugas', 'text' => '/tasks'],
            ['label' => '🎓 Kuliah', 'text' => '/kuliah'],
            ['label' => '📊 Ringkasan', 'text' => '/summary'],
            ['label' => '❓ Menu', 'text' => '/help'],
        ];

        $buttons = [];
        foreach ($items as $item) {
            $buttons[] = [
                'type' => 'action',
                'action' => [
                    'type' => 'message',
                    'label' => $item['label'],
                    'text' => $item['text'],
                ],
            ];
        }

        return ['items' => $buttons];
    }

    /**
     * Convert Telegram HTML formatting into clean LINE plain text (max 5000 chars).
     */
    public static function htmlToPlainText(string $html): string
    {
        $text = (string) preg_replace_callback(
            '/<a\s+href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/isu',
            static fn(array $m): string => strip_tags($m[2]) . ' (' . $m[1] . ')',
            $html
        );
        $text = (string) preg_replace('/<\s*br\s*\/?>/i', "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", $text));

        if (mb_strlen($text) > 4950) {
            $text = mb_substr($text, 0, 4947) . '...';
        }

        return $text !== '' ? $text : 'OK';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('LINE Messaging API credentials are not configured.');
        }

        $ch = curl_init(self::API_BASE . $path);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->channelAccessToken,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('LINE API request failed: ' . $error);
        }

        $decoded = json_decode($response, true) ?: [];
        if ($httpCode >= 400) {
            $msg = $decoded['message'] ?? $response;
            throw new RuntimeException("LINE API error (HTTP {$httpCode}): {$msg}");
        }

        return $decoded;
    }
}
