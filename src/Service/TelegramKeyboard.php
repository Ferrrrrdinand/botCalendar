<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Builds Telegram Reply Keyboards (persistent bottom menu) and Inline Keyboards (clickable buttons).
 */
final class TelegramKeyboard
{
    /**
     * Persistent bottom menu buttons so users don't need to type "/" commands.
     *
     * @return array<string, mixed>
     */
    public static function mainMenuReplyKeyboard(): array
    {
        return [
            'keyboard' => [
                [
                    ['text' => '📅 Hari Ini'],
                    ['text' => '📆 Besok'],
                    ['text' => '🗓️ Minggu Ini'],
                ],
                [
                    ['text' => '📝 Tugas'],
                    ['text' => '🎓 Kuliah'],
                    ['text' => '⚠️ Cek Bentrok'],
                ],
                [
                    ['text' => '➕ Tambah Jadwal'],
                    ['text' => '☁️ Sync Google'],
                    ['text' => '❓ Bantuan'],
                ],
            ],
            'resize_keyboard' => true,
            'is_persistent' => true,
        ];
    }

    /**
     * Inline quick-action buttons shown on /start and Help messages.
     *
     * @return array<string, mixed>
     */
    public static function helpInlineKeyboard(): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '📅 Hari Ini', 'callback_data' => '/today'],
                    ['text' => '📆 Besok', 'callback_data' => '/tomorrow'],
                    ['text' => '🗓️ Minggu Ini', 'callback_data' => '/week'],
                ],
                [
                    ['text' => '📝 Daftar Tugas', 'callback_data' => '/tasks'],
                    ['text' => '🎓 Jadwal Kuliah', 'callback_data' => '/kuliah'],
                ],
                [
                    ['text' => '🔗 Hubungkan Google', 'callback_data' => '/connect'],
                    ['text' => '☁️ Sync Kalender', 'callback_data' => '/sync'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function connectGoogleInlineKeyboard(string $authUrl): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '👉 Login Google Calendar', 'url' => $authUrl],
                ],
                [
                    ['text' => '☁️ Sync Setelah Login', 'callback_data' => '/sync'],
                ],
            ],
        ];
    }

    /**
     * @param list<array<string, mixed>> $tasks
     * @return array<string, mixed>
     */
    public static function tasksInlineKeyboard(array $tasks): array
    {
        $rows = [];
        foreach (array_slice($tasks, 0, 5) as $task) {
            $title = (string) ($task['title'] ?? '');
            if ($title === '') {
                continue;
            }
            // Telegram callback_data limit is 64 bytes
            $cmd = '/done ' . mb_substr($title, 0, 45);
            while (strlen($cmd) > 64) {
                $title = mb_substr($title, 0, -1);
                $cmd = '/done ' . $title;
            }
            $rows[] = [
                ['text' => '✅ Selesai: ' . mb_substr((string) $task['title'], 0, 28), 'callback_data' => $cmd],
            ];
        }

        if ($rows === []) {
            return self::mainMenuReplyKeyboard();
        }

        return ['inline_keyboard' => $rows];
    }
}
