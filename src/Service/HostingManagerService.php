<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\ContextRepository;
use App\Repository\ReminderRepository;
use App\Repository\ScheduleRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Admin-only Server & Hosting Management service controlled from Telegram.
 */
final class HostingManagerService
{
    private DateTimeZone $timezone;

    public function __construct(
        private PDO $pdo,
        private TelegramClient $telegram,
        private GoogleCalendarService $googleCalendar,
        private int $adminTelegramId = 0,
        string $timezone = 'Asia/Jakarta'
    ) {
        $this->timezone = new DateTimeZone($timezone);
    }

    public function isAuthorized(int $telegramUserId): bool
    {
        return $this->adminTelegramId > 0 && $telegramUserId === $this->adminTelegramId;
    }

    public function getUnauthorizedMessage(int $telegramUserId): string
    {
        if ($this->adminTelegramId <= 0) {
            return "🔒 <b>Mode Admin Server Belum Dikunci</b>\n\n"
                . "Untuk keamanan, tambahkan ID Telegram Anda berikut ke file <code>.env</code> di server:\n"
                . "<code>TELEGRAM_ADMIN_ID={$telegramUserId}</code>";
        }

        return '⛔ <b>Akses Ditolak.</b> Menu manajemen server hanya dapat diakses oleh Admin.';
    }

    public function getServerStatus(): string
    {
        $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);
        $now = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');

        $freeBytes = @disk_free_space($basePath);
        $totalBytes = @disk_total_space($basePath);
        $diskInfo = ($freeBytes !== false && $totalBytes !== false && $totalBytes > 0)
            ? sprintf('%.2f GB bebas dari %.2f GB', $freeBytes / 1073741824, $totalBytes / 1073741824)
            : 'Tidak tersedia';

        $dbStatus = 'Terhubung ✅';
        try {
            $this->pdo->query('SELECT 1');
        } catch (Throwable $e) {
            $dbStatus = 'Error ❌ (' . htmlspecialchars($e->getMessage()) . ')';
        }

        $webhookInfo = 'Tidak diketahui';
        try {
            $wh = $this->telegram->getWebhookInfo();
            $res = $wh['result'] ?? [];
            $pending = (int) ($res['pending_update_count'] ?? 0);
            $lastErr = $res['last_error_message'] ?? '';
            $webhookInfo = ($res['url'] ?? '-') . " (Pending: {$pending}" . ($lastErr !== '' ? ", Err: {$lastErr}" : '') . ')';
        } catch (Throwable $e) {
            $webhookInfo = 'Gagal cek: ' . $e->getMessage();
        }

        $execStatus = $this->canExec() ? 'Aktif ✅' : 'Dinonaktifkan hosting ⚠️';

        return "🖥️ <b>Status Server & Hosting</b>\n\n"
            . "🕒 Waktu Server: <code>{$now} WIB</code>\n"
            . '🐘 PHP Version: <code>' . PHP_VERSION . "</code>\n"
            . "💾 Disk: <code>{$diskInfo}</code>\n"
            . "🗄️ MySQL 8+: {$dbStatus}\n"
            . "⚙️ Shell exec(): {$execStatus}\n"
            . '🔗 Webhook: <code>' . htmlspecialchars($webhookInfo) . '</code>';
    }

    public function getDatabaseStats(): string
    {
        $tables = ['users', 'schedules', 'reminders', 'conversation_contexts', 'google_tokens', 'oauth_states', 'activity_logs'];
        $lines = ["🗄️ <b>Statistik Database MySQL</b>\n"];

        foreach ($tables as $table) {
            try {
                $count = (int) $this->pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
                $lines[] = "• <code>{$table}</code>: <b>{$count}</b> baris";
            } catch (Throwable) {
                $lines[] = "• <code>{$table}</code>: <i>error</i>";
            }
        }

        try {
            $activeSchedules = (int) $this->pdo->query("SELECT COUNT(*) FROM schedules WHERE status = 'active'")->fetchColumn();
            $pendingRem = (int) $this->pdo->query('SELECT COUNT(*) FROM reminders WHERE is_sent = 0')->fetchColumn();
            $googleUsers = (int) $this->pdo->query('SELECT COUNT(*) FROM users WHERE google_connected = 1')->fetchColumn();

            $lines[] = '';
            $lines[] = "📌 Jadwal Aktif: <b>{$activeSchedules}</b>";
            $lines[] = "⏰ Pengingat Antre: <b>{$pendingRem}</b>";
            $lines[] = "☁️ User Terhubung Google: <b>{$googleUsers}</b>";
        } catch (Throwable) {
        }

        return implode("\n", $lines);
    }

    public function pullUpdates(): string
    {
        if (!$this->canExec()) {
            return "⚠️ Fungsi <code>exec()</code> dinonaktifkan oleh konfigurasi PHP server, sehingga <code>git pull</code> otomatis tidak bisa dijalankan dari Telegram.\nGunakan Terminal cPanel untuk update.";
        }

        $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);
        $out = [];
        $code = 1;
        @exec('cd ' . escapeshellarg($basePath) . ' && git pull origin main 2>&1', $out, $code);

        $outputText = htmlspecialchars(mb_substr(implode("\n", $out), 0, 1500));
        $status = $code === 0 ? '✅ <b>Update Berhasil!</b>' : "⚠️ <b>Update Selesai (Exit {$code})</b>";

        return "{$status}\n\n<pre>{$outputText}</pre>";
    }

    public function getErrorLogs(): string
    {
        $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);
        $candidates = [
            $basePath . '/public/error_log',
            $basePath . '/error_log',
            $basePath . '/cron/error_log',
        ];

        $found = [];
        foreach ($candidates as $file) {
            if (is_file($file) && is_readable($file)) {
                $lines = @file($file, FILE_IGNORE_NEW_LINES) ?: [];
                $tail = array_slice($lines, -15);
                if ($tail !== []) {
                    $label = basename(dirname($file)) . '/' . basename($file);
                    $found[] = "<b>{$label}:</b>\n<pre>" . htmlspecialchars(mb_substr(implode("\n", $tail), -1200)) . '</pre>';
                }
            }
        }

        if ($found === []) {
            return "📜 <b>Error Log Hosting</b>\n\nBelum ada file <code>error_log</code> — sistem berjalan bersih! ✅";
        }

        return "📜 <b>Error Log Terbaru</b>\n\n" . implode("\n\n", $found);
    }

    public function cleanupDatabase(): string
    {
        $now = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
        $contextRepo = new ContextRepository($this->pdo);
        $purgedCtx = $contextRepo->purgeExpired($now);

        $stmtState = $this->pdo->prepare('DELETE FROM oauth_states WHERE expires_at <= :now');
        $stmtState->execute(['now' => $now]);
        $purgedStates = $stmtState->rowCount();

        $oldDate = (new DateTimeImmutable('-30 days', $this->timezone))->format('Y-m-d H:i:s');
        $stmtLog = $this->pdo->prepare('DELETE FROM activity_logs WHERE created_at < :old');
        $stmtLog->execute(['old' => $oldDate]);
        $purgedLogs = $stmtLog->rowCount();

        return "🧹 <b>Pembersihan Database Selesai</b>\n\n"
            . "• Konteks kedaluwarsa dihapus: <b>{$purgedCtx}</b>\n"
            . "• State OAuth kedaluwarsa dihapus: <b>{$purgedStates}</b>\n"
            . "• Log aktivitas &gt;30 hari dihapus: <b>{$purgedLogs}</b>";
    }

    public function runCronNow(): string
    {
        $nowStr = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
        $reminderRepo = new ReminderRepository($this->pdo);
        $scheduleRepo = new ScheduleRepository($this->pdo);

        $due = $reminderRepo->findDueReminders($nowStr, 50);
        $sent = 0;
        foreach ($due as $rem) {
            try {
                if (!empty($rem['chat_id'])) {
                    $msg = "⏰ <b>Pengingat Jadwal!</b>\n\n📌 <b>" . htmlspecialchars((string) $rem['title'])
                        . "</b>\n📅 {$rem['event_date']}\n🕒 " . substr((string) $rem['start_time'], 0, 5) . ' WIB';
                    $this->telegram->sendMessage((int) $rem['chat_id'], $msg);
                    $reminderRepo->markSent((int) $rem['reminder_id'], $nowStr);
                    $sent++;
                }
            } catch (Throwable) {
            }
        }

        $synced = 0;
        $users = $this->pdo->query('SELECT id FROM users WHERE google_connected = 1')->fetchAll();
        foreach ($users as $u) {
            foreach ($scheduleRepo->findPendingSync((int) $u['id']) as $sch) {
                try {
                    $gId = $this->googleCalendar->upsertEvent((int) $u['id'], $sch);
                    if ($gId !== null) {
                        $scheduleRepo->update((int) $sch['id'], (int) $u['id'], [
                            'google_event_id' => $gId,
                            'sync_status' => 'synced',
                        ]);
                        $synced++;
                    }
                } catch (Throwable) {
                }
            }
        }

        return "⚡ <b>Cron Manual Selesai Dijalankan</b>\n\n"
            . "• Pengingat terkirim: <b>{$sent}</b>\n"
            . "• Jadwal tersinkron ke Google: <b>{$synced}</b>";
    }

    private function canExec(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        return !in_array('exec', $disabled, true);
    }
}
