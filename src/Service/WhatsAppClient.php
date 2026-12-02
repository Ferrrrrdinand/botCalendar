<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;

/**
 * Official Meta WhatsApp Cloud API client using native PHP cURL.
 */
final class WhatsAppClient
{
    private const GRAPH_BASE = 'https://graph.facebook.com/v21.0';

    public function __construct(
        private string $accessToken,
        private string $phoneNumberId
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->accessToken !== '' && $this->phoneNumberId !== '';
    }

    /**
     * @return array<string, mixed>
     */
    public function sendTextMessage(string $toPhone, string $text): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('WhatsApp Cloud API credentials are not configured.');
        }

        $url = self::GRAPH_BASE . '/' . rawurlencode($this->phoneNumberId) . '/messages';
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => preg_replace('/[^0-9]/', '', $toPhone),
            'type' => 'text',
            'text' => [
                'preview_url' => true,
                'body' => self::htmlToWhatsAppMarkdown($text),
            ],
        ];

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->accessToken,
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
            throw new RuntimeException('WhatsApp API request failed: ' . $error);
        }

        $decoded = json_decode($response, true) ?: [];
        if ($httpCode >= 400) {
            $msg = $decoded['error']['message'] ?? $response;
            throw new RuntimeException("WhatsApp API error (HTTP {$httpCode}): {$msg}");
        }

        return $decoded;
    }

    /**
     * Convert Telegram HTML formatting into clean WhatsApp formatting.
     */
    public static function htmlToWhatsAppMarkdown(string $html): string
    {
        // Convert <a href="URL">label</a> -> label (URL)
        $text = (string) preg_replace_callback(
            '/<a\s+href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/isu',
            static fn(array $m): string => html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                . "\n" . html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $html
        );

        $text = (string) preg_replace('/<b>(.*?)<\/b>/isu', '*$1*', $text);
        $text = (string) preg_replace('/<i>(.*?)<\/i>/isu', '_$1_', $text);
        $text = strip_tags($text);
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
