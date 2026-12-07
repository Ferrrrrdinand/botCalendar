<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Builds Telegram Reply Keyboards (persistent bottom menu) and Inline Keyboards (full clickable buttons).
 */
final class TelegramKeyboard
{
    /**
     * Persistent bottom menu buttons so users don't need to type "/" commands.
     *
     * @return array<string, mixed>
     */
    public static function mainMenuReplyKeyboard(bool $isOwner = false): array
    {
        $lastRow = [
            ['text' => '🔍 Cari'],
            ['text' => '☁️ Sync Google'],
        ];
        if ($isOwner) {
            $lastRow[] = ['text' => '🖥️ Server'];
        }
        $lastRow[] = ['text' => '❓ Menu'];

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
                    ['text' => '➕ Tambah Tugas'],
                ],
                [
                    ['text' => '📊 Ringkasan'],
                    ['text' => '📒 Catatan'],
                    ['text' => '💰 Keuangan'],
                ],
                $lastRow,
            ],
            'resize_keyboard' => true,
            'is_persistent' => true,
        ];
    }

    /**
     * Full inline quick-action buttons shown on /start and Menu/Bantuan messages.
     *
     * @return array<string, mixed>
     */
    public static function helpInlineKeyboard(bool $isOwner = false): array
    {
        $lastRow = [
            ['text' => '🔗 Hubungkan Google', 'callback_data' => '/connect'],
            ['text' => '☁️ Sync Kalender', 'callback_data' => '/sync'],
        ];
        if ($isOwner) {
            $lastRow[] = ['text' => '🖥️ Panel Server', 'callback_data' => '/server'];
        }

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
                    ['text' => '⚠️ Cek Bentrok', 'callback_data' => '/conflict'],
                ],
                [
                    ['text' => '➕ Tambah Jadwal', 'callback_data' => '/add'],
                    ['text' => '➕ Tambah Tugas', 'callback_data' => '➕ Tambah Tugas'],
                ],
                [
                    ['text' => '📊 Ringkasan', 'callback_data' => '/summary'],
                    ['text' => '📒 Catatan', 'callback_data' => '/notes'],
                    ['text' => '💰 Keuangan', 'callback_data' => '/keuangan'],
                ],
                $lastRow,
            ],
        ];
    }

    /**
     * Admin-only Hosting & Server Management inline buttons.
     *
     * @return array<string, mixed>
     */
    public static function serverPanelInlineKeyboard(): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '🏢 Semua Hosting', 'callback_data' => '/server_hosts'],
                    ['text' => '🌐 Cek Semua Web', 'callback_data' => '/server_webs'],
                ],
                [
                    ['text' => '📊 Status Lokal', 'callback_data' => '/server_status'],
                    ['text' => '🗄️ Cek Database', 'callback_data' => '/server_db'],
                ],
                [
                    ['text' => '🔄 Update Bot (Git Pull)', 'callback_data' => '/server_pull'],
                    ['text' => '📋 Activity Log', 'callback_data' => '/server_activity'],
                    ['text' => '📜 Error Log', 'callback_data' => '/server_logs'],
                ],
                [
                    ['text' => '⚡ Jalankan Cron', 'callback_data' => '/server_cron'],
                    ['text' => '🧹 Bersihkan DB', 'callback_data' => '/server_clean'],
                ],
                [
                    ['text' => '📦 Backup DB', 'callback_data' => '/server_backup'],
                    ['text' => '📢 Update Semua Chat', 'callback_data' => '/server_broadcast'],
                    ['text' => '👥 Daftar User', 'callback_data' => '/server_users'],
                ],
                [
                    ['text' => '🎓 Sync ILMU2', 'callback_data' => '/ilmu_sync'],
                    ['text' => '❓ Menu Utama', 'callback_data' => '/help'],
                ],
            ],
        ];
    }

    /**
     * Inline buttons for Class Schedule view (Today / Tomorrow / All / Scan KRS).
     *
     * @return array<string, mixed>
     */
    public static function classesInlineKeyboard(): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '🎓 Hari Ini', 'callback_data' => '/kuliah_today'],
                    ['text' => '📆 Besok', 'callback_data' => '/kuliah'],
                    ['text' => '🗓️ Semua Kuliah', 'callback_data' => '/kuliah_all'],
                ],
                [
                    ['text' => '🎓 Sync ILMU2', 'callback_data' => '/ilmu_sync'],
                    ['text' => '❓ Menu Utama', 'callback_data' => '/help'],
                ],
            ],
        ];
    }

    /**
     * Inline navigation + quick-delete buttons for schedule lists.
     *
     * @param list<array<string, mixed>> $items
     * @return array<string, mixed>
     */
    public static function scheduleListInlineKeyboard(array $items = []): array
    {
        $rows = [];
        foreach (array_slice($items, 0, 4) as $item) {
            $title = (string) ($item['title'] ?? '');
            if ($title === '') {
                continue;
            }
            $cb = self::fitCallback('/delete ', $title);
            $rows[] = [
                ['text' => '🗑️ Hapus: ' . mb_substr($title, 0, 26), 'callback_data' => $cb],
            ];
        }

        $rows[] = [
            ['text' => '📅 Hari Ini', 'callback_data' => '/today'],
            ['text' => '📆 Besok', 'callback_data' => '/tomorrow'],
            ['text' => '🗓️ Minggu Ini', 'callback_data' => '/week'],
        ];
        $rows[] = [
            ['text' => '➕ Tambah Jadwal', 'callback_data' => '/add'],
            ['text' => '☁️ Sync Google', 'callback_data' => '/sync'],
            ['text' => '❓ Menu', 'callback_data' => '/help'],
        ];

        return ['inline_keyboard' => $rows];
    }

    /**
     * Inline buttons after a schedule/task/class is created.
     *
     * @return array<string, mixed>
     */
    public static function afterCreateInlineKeyboard(): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '📅 Hari Ini', 'callback_data' => '/today'],
                    ['text' => '📆 Besok', 'callback_data' => '/tomorrow'],
                    ['text' => '⚠️ Cek Bentrok', 'callback_data' => '/conflict'],
                ],
                [
                    ['text' => '➕ Tambah Lagi', 'callback_data' => '/add'],
                    ['text' => '❓ Menu Utama', 'callback_data' => '/help'],
                ],
            ],
        ];
    }

    /**
     * Inline date picker buttons for multi-turn ContextManager.
     *
     * @return array<string, mixed>
     */
    public static function quickDateInlineKeyboard(): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '📅 Hari Ini', 'callback_data' => 'hari ini'],
                    ['text' => '📆 Besok', 'callback_data' => 'besok'],
                    ['text' => '🗓️ Lusa', 'callback_data' => 'lusa'],
                ],
                [
                    ['text' => '📅 Senin Depan', 'callback_data' => 'senin depan'],
                    ['text' => '📅 Akhir Pekan', 'callback_data' => 'akhir pekan'],
                    ['text' => '❌ Batal', 'callback_data' => 'batal'],
                ],
            ],
        ];
    }

    /**
     * Inline time picker buttons for multi-turn ContextManager.
     *
     * @return array<string, mixed>
     */
    public static function quickTimeInlineKeyboard(): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '🕗 08:00', 'callback_data' => 'jam 08:00'],
                    ['text' => '🕙 10:00', 'callback_data' => 'jam 10:00'],
                    ['text' => '🕐 13:00', 'callback_data' => 'jam 13:00'],
                ],
                [
                    ['text' => '🕒 15:00', 'callback_data' => 'jam 15:00'],
                    ['text' => '🕖 19:00', 'callback_data' => 'jam 19:00'],
                    ['text' => '🌅 Seharian', 'callback_data' => 'satu hari penuh'],
                ],
                [
                    ['text' => '❌ Batal', 'callback_data' => 'batal'],
                ],
            ],
        ];
    }

    /**
     * Inline cancel button when waiting for title or search keyword.
     *
     * @return array<string, mixed>
     */
    public static function cancelInlineKeyboard(): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '❌ Batal', 'callback_data' => 'batal'],
                    ['text' => '❓ Menu Utama', 'callback_data' => '/help'],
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
                    ['text' => '❓ Menu Utama', 'callback_data' => '/help'],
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
            $cb = self::fitCallback('/done ', $title);
            $rows[] = [
                ['text' => '✅ Selesai: ' . mb_substr($title, 0, 28), 'callback_data' => $cb],
            ];
        }

        $rows[] = [
            ['text' => '➕ Tambah Tugas', 'callback_data' => '➕ Tambah Tugas'],
            ['text' => '❓ Menu Utama', 'callback_data' => '/help'],
        ];

        return ['inline_keyboard' => $rows];
    }

    /**
     * @param list<array<string, mixed>> $notes
     * @return array<string, mixed>
     */
    public static function notesInlineKeyboard(array $notes): array
    {
        $rows = [];
        foreach (array_slice($notes, 0, 4) as $n) {
            $id = (int) ($n['id'] ?? 0);
            $preview = mb_substr((string) ($n['content'] ?? ''), 0, 22);
            if ($id > 0) {
                $rows[] = [
                    ['text' => "🗑️ Hapus: {$preview}...", 'callback_data' => "/delnote {$id}"],
                ];
            }
        }
        $rows[] = [
            ['text' => '📊 Ringkasan', 'callback_data' => '/summary'],
            ['text' => '❓ Menu Utama', 'callback_data' => '/help'],
        ];
        return ['inline_keyboard' => $rows];
    }

    /**
     * @return array<string, mixed>
     */
    public static function financeInlineKeyboard(): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '➕ Tambah Pemasukan', 'callback_data' => '/fin_add_income'],
                    ['text' => '➖ Tambah Pengeluaran', 'callback_data' => '/fin_add_expense'],
                ],
                [
                    ['text' => '🗑️ Hapus Transaksi Terakhir', 'callback_data' => '/deltrans'],
                ],
                [
                    ['text' => '📊 Ringkasan', 'callback_data' => '/summary'],
                    ['text' => '❓ Menu Utama', 'callback_data' => '/help'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function financeAmountKeyboard(string $type): array
    {
        if ($type === 'income') {
            return [
                'inline_keyboard' => [
                    [
                        ['text' => '💵 50rb', 'callback_data' => '50rb'],
                        ['text' => '💵 100rb', 'callback_data' => '100rb'],
                        ['text' => '💵 500rb', 'callback_data' => '500rb'],
                        ['text' => '💵 1jt', 'callback_data' => '1jt'],
                    ],
                    [
                        ['text' => '❌ Batal', 'callback_data' => 'batal'],
                    ],
                ],
            ];
        }

        return [
            'inline_keyboard' => [
                [
                    ['text' => '💸 10rb', 'callback_data' => '10rb'],
                    ['text' => '💸 25rb', 'callback_data' => '25rb'],
                    ['text' => '💸 50rb', 'callback_data' => '50rb'],
                    ['text' => '💸 100rb', 'callback_data' => '100rb'],
                ],
                [
                    ['text' => '❌ Batal', 'callback_data' => 'batal'],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function financeCategoryKeyboard(string $type): array
    {
        if ($type === 'income') {
            return [
                'inline_keyboard' => [
                    [
                        ['text' => '💼 Proyek', 'callback_data' => 'Proyek'],
                        ['text' => '💰 Gaji / Saku', 'callback_data' => 'Gaji / Saku'],
                        ['text' => '🎁 Bonus', 'callback_data' => 'Bonus'],
                    ],
                    [
                        ['text' => '❌ Batal', 'callback_data' => 'batal'],
                    ],
                ],
            ];
        }

        return [
            'inline_keyboard' => [
                [
                    ['text' => '🍜 Makan', 'callback_data' => 'Makan'],
                    ['text' => '☕ Minum / Kopi', 'callback_data' => 'Kopi'],
                    ['text' => '⛽ Bensin', 'callback_data' => 'Bensin'],
                ],
                [
                    ['text' => '🛒 Belanja', 'callback_data' => 'Belanja'],
                    ['text' => '🏠 Kos / Tagihan', 'callback_data' => 'Tagihan'],
                    ['text' => '❌ Batal', 'callback_data' => 'batal'],
                ],
            ],
        ];
    }

    /**
     * Inline buttons for Group Admin tools inside a Telegram group.
     *
     * @return array<string, mixed>
     */
    public static function groupAdminInlineKeyboard(): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '🔗 Buat Link Undangan', 'callback_data' => '/invite'],
                    ['text' => '👮 Daftar Admin', 'callback_data' => '/admins'],
                ],
                [
                    ['text' => '❓ Menu Utama', 'callback_data' => '/help'],
                ],
            ],
        ];
    }

    private static function fitCallback(string $prefix, string $title): string
    {
        $t = mb_substr($title, 0, 45);
        $cb = $prefix . $t;
        while (strlen($cb) > 64 && mb_strlen($t) > 1) {
            $t = mb_substr($t, 0, -1);
            $cb = $prefix . $t;
        }
        return $cb;
    }
}
