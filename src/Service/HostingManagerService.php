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

    public function isAuthorized(int $telegramUserId, string $role = 'user'): bool
    {
        return $role === 'owner' || ($this->adminTelegramId > 0 && $telegramUserId === $this->adminTelegramId);
    }

    public function getUnauthorizedMessage(int $telegramUserId): string
    {
        if ($this->adminTelegramId <= 0) {
            return "🔒 <b>Mode Owner Belum Dikunci</b>\n\n"
                . "Untuk keamanan, tambahkan ID Telegram Owner berikut ke file <code>.env</code> di server:\n"
                . "<code>TELEGRAM_ADMIN_ID={$telegramUserId}</code>";
        }

        return '⛔ <b>Akses Ditolak.</b> Menu manajemen server hanya dapat diakses oleh <b>Owner</b>.';
    }

    public function listUsers(): string
    {
        try {
            $rows = $this->pdo->query(
                "SELECT u.id, u.telegram_user_id, u.whatsapp_phone, u.username, u.first_name, u.role, u.google_connected,
                        (SELECT COUNT(*) FROM schedules s WHERE s.user_id = u.id AND s.status = 'active') AS active_schedules
                 FROM users u
                 ORDER BY FIELD(u.role, 'owner', 'user'), u.id ASC
                 LIMIT 30"
            )->fetchAll();
        } catch (Throwable $e) {
            return '⚠️ Gagal membaca daftar user: ' . htmlspecialchars($e->getMessage());
        }

        if ($rows === []) {
            return ResponseFormatter::card('👥 <b>Daftar User Bot</b>', 'Belum ada user terdaftar.');
        }

        $lines = [];
        foreach ($rows as $r) {
            $roleBadge = (($r['role'] ?? 'user') === 'owner' || (int) ($r['telegram_user_id'] ?? 0) === $this->adminTelegramId)
                ? '👑 <b>OWNER</b>'
                : '👤 <b>USER</b>';
            $name = htmlspecialchars((string) ($r['first_name'] ?: ($r['username'] ?: 'Pengguna')));
            $uname = !empty($r['username']) ? ' (@' . htmlspecialchars((string) $r['username']) . ')' : '';
            $tg = !empty($r['telegram_user_id']) ? 'TG: <code>' . $r['telegram_user_id'] . '</code>' : 'WA: <code>' . htmlspecialchars((string) $r['whatsapp_phone']) . '</code>';
            $gcal = !empty($r['google_connected']) ? '☁️' : '—';
            $cnt = (int) $r['active_schedules'];

            $lines[] = "{$roleBadge} • <b>{$name}</b>{$uname}\n   {$tg} | Jadwal: <b>{$cnt}</b> | GCal: {$gcal}";
        }

        return ResponseFormatter::card('👥 <b>Daftar User &amp; Role (' . count($rows) . ')</b>', implode("\n\n", $lines));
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
        $lines = ["🗄️ <b>Statistik Database MySQL (Kuota 2 GB / Hosting)</b>\n"];

        $localDbName = 'Bot Lokal';
        $localSizeMb = 0.0;
        try {
            $row = $this->pdo->query(
                'SELECT DATABASE() AS db_name,
                        ROUND(COALESCE(SUM(data_length + index_length), 0) / 1048576, 2) AS size_mb
                 FROM information_schema.TABLES
                 WHERE table_schema = DATABASE()'
            )->fetch();
            if (is_array($row)) {
                $localDbName = (string) ($row['db_name'] ?? 'Bot Lokal');
                $localSizeMb = (float) ($row['size_mb'] ?? 0);
            }
        } catch (Throwable) {
        }

        $lines[] = '🏠 <b>Database Bot Utama</b> (<code>' . htmlspecialchars($localDbName) . '</code>)';
        $lines[] = sprintf('   💾 Pemakaian: <code>%.2f MB / 2048 MB (2 GB)</code>', $localSizeMb);

        foreach ($tables as $table) {
            try {
                $count = (int) $this->pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
                $lines[] = "   • <code>{$table}</code>: <b>{$count}</b> baris";
            } catch (Throwable) {
                $lines[] = "   • <code>{$table}</code>: <i>error</i>";
            }
        }

        try {
            $activeSchedules = (int) $this->pdo->query("SELECT COUNT(*) FROM schedules WHERE status = 'active'")->fetchColumn();
            $pendingRem = (int) $this->pdo->query('SELECT COUNT(*) FROM reminders WHERE is_sent = 0')->fetchColumn();
            $googleUsers = (int) $this->pdo->query('SELECT COUNT(*) FROM users WHERE google_connected = 1')->fetchColumn();

            $lines[] = "   📌 Jadwal Aktif: <b>{$activeSchedules}</b> | ⏰ Antre: <b>{$pendingRem}</b> | ☁️ Google: <b>{$googleUsers}</b>";
        } catch (Throwable) {
        }

        // Per-hosting databases from managed_hosts
        try {
            $hosts = $this->fetchManagedHosts();
            if ($hosts !== []) {
                $lines[] = "\n🏢 <b>Database Setiap Hosting &amp; Domain (Target 2 GB)</b>";
                foreach ($hosts as $h) {
                    $lines[] = $this->formatHostDatabaseSummary($h);
                }
            }
        } catch (Throwable) {
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchManagedHosts(): array
    {
        try {
            return $this->pdo->query(
                'SELECT label, cpanel_host, cpanel_user, api_token, db_quota_mb
                 FROM managed_hosts
                 WHERE is_active = 1
                 ORDER BY id ASC'
            )->fetchAll();
        } catch (Throwable) {
            return $this->pdo->query(
                'SELECT label, cpanel_host, cpanel_user, api_token, 2048 AS db_quota_mb
                 FROM managed_hosts
                 WHERE is_active = 1
                 ORDER BY id ASC'
            )->fetchAll();
        }
    }

    /**
     * @param array<string, mixed> $h
     */
    private function formatHostDatabaseSummary(array $h): string
    {
        $label = htmlspecialchars((string) $h['label']);
        $host = rtrim((string) $h['cpanel_host'], '/');
        $user = htmlspecialchars((string) $h['cpanel_user']);
        $token = (string) $h['api_token'];
        $quotaMb = max(2048, (int) ($h['db_quota_mb'] ?? 2048));
        $quotaGb = round($quotaMb / 1024, 1);

        try {
            if (str_contains($host, '.php')) {
                $agentData = $this->callHealthAgent($host, $token);
                $dbs = is_array($agentData['databases'] ?? null) ? $agentData['databases'] : [];
                $totalMb = (float) ($agentData['total_db_mb'] ?? 0);

                if ($dbs === []) {
                    return "\n🟡 <b>{$label}</b> (<code>{$user}</code>)\n"
                        . "   🎯 Kuota DB: <code>{$quotaMb} MB ({$quotaGb} GB)</code>\n"
                        . "   ℹ️ Agent belum mengirim daftar DB (update <code>hosting-agent.php</code> di hosting ini).";
                }

                $out = [
                    "\n🟢 <b>{$label}</b> (<code>{$user}</code>)",
                    sprintf('   💾 Total DB: <code>%.2f MB / %d MB (%.1f GB)</code>', $totalMb, $quotaMb, $quotaGb),
                ];
                foreach ($dbs as $db) {
                    $dbName = htmlspecialchars((string) ($db['name'] ?? '-'));
                    $sizeMb = (float) ($db['size_mb'] ?? 0);
                    $tblCount = (int) ($db['tables'] ?? 0);
                    $out[] = sprintf('   • <code>%s</code>: <b>%.2f MB</b> (%d tabel)', $dbName, $sizeMb, $tblCount);
                }
                return implode("\n", $out);
            }

            $dbs = $this->callCpanelUapi($host, (string) $h['cpanel_user'], $token, 'Mysql', 'list_databases');
            $items = is_array($dbs['data'] ?? null) ? $dbs['data'] : [];
            $totalMb = 0.0;
            $dbLines = [];

            foreach ($items as $db) {
                $dbName = htmlspecialchars((string) ($db['database'] ?? '-'));
                $bytes = (float) ($db['disk_usage'] ?? 0);
                $sizeMb = $bytes / 1048576;
                $totalMb += $sizeMb;
                $dbLines[] = sprintf('   • <code>%s</code>: <b>%.2f MB</b>', $dbName, $sizeMb);
            }

            $header = "\n🟢 <b>{$label}</b> (<code>{$user}</code>)\n"
                . sprintf('   💾 Total DB: <code>%.2f MB / %d MB (%.1f GB)</code> (%d DB)', $totalMb, $quotaMb, $quotaGb, count($items));

            return $dbLines !== [] ? ($header . "\n" . implode("\n", $dbLines)) : ($header . "\n   • Belum ada database");
        } catch (Throwable $e) {
            return "\n🔴 <b>{$label}</b> (<code>{$user}</code>)\n"
                . "   🎯 Kuota DB: <code>{$quotaMb} MB ({$quotaGb} GB)</code>\n"
                . '   ⚠️ ' . htmlspecialchars($e->getMessage());
        }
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

        $outputText = htmlspecialchars(mb_substr(implode("\n", $out), 0, 1200));
        $status = $code === 0 ? '✅ <b>Update Berhasil!</b>' : "⚠️ <b>Update Selesai (Exit {$code})</b>";
        $broadcastInfo = $code === 0 ? ("\n\n" . $this->broadcastUpdateToAllChats()) : '';

        return "{$status}\n\n<pre>{$outputText}</pre>{$broadcastInfo}";
    }

    public function broadcastUpdateToAllChats(string $customMessage = ''): string
    {
        try {
            $chats = $this->pdo->query('SELECT chat_id, chat_type, title FROM known_chats WHERE is_active = 1')->fetchAll();
        } catch (Throwable) {
            return '⚠️ Tabel <code>known_chats</code> belum dimigrasi.';
        }

        if ($chats === []) {
            return 'ℹ️ Belum ada chat/grup aktif yang tercatat.';
        }

        $sentPrivate = 0;
        $sentGroup = 0;
        $failed = 0;

        $msg = $customMessage !== '' ? $customMessage : ResponseFormatter::card(
            '🔄 <b>Bot Telah Diperbarui!</b>',
            'Menu tombol &amp; fitur terbaru sudah aktif. Gunakan tombol di bawah layar untuk mengakses seluruh fitur.',
            'Berlaku untuk chat pribadi maupun grup.'
        );

        foreach ($chats as $c) {
            $cid = (int) $c['chat_id'];
            $isGroup = ($cid < 0) || ($c['chat_type'] !== 'private');
            $isOwnerPrivate = !$isGroup && ($cid === $this->adminTelegramId);

            try {
                $this->telegram->sendMessage(
                    $cid,
                    $msg,
                    'HTML',
                    TelegramKeyboard::mainMenuReplyKeyboard($isOwnerPrivate)
                );
                if ($isGroup) {
                    $sentGroup++;
                } else {
                    $sentPrivate++;
                }
            } catch (Throwable) {
                $failed++;
            }
        }

        return "📢 <b>Broadcast Update Selesai:</b>\n"
            . "• Chat Pribadi: <b>{$sentPrivate}</b>\n"
            . "• Grup Telegram: <b>{$sentGroup}</b>\n"
            . "• Gagal: <b>{$failed}</b>";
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

    public function getActivityLogs(): string
    {
        try {
            $rows = $this->pdo->query(
                'SELECT id, raw_message, detected_intent, created_at FROM activity_logs ORDER BY id DESC LIMIT 12'
            )->fetchAll();
        } catch (Throwable $e) {
            return '⚠️ Gagal membaca activity_logs: ' . htmlspecialchars($e->getMessage());
        }

        if ($rows === []) {
            return ResponseFormatter::card('📋 <b>Activity Logs</b>', 'Belum ada aktivitas tercatat.');
        }

        $lines = [];
        foreach ($rows as $r) {
            $msg = htmlspecialchars(mb_substr((string) $r['raw_message'], 0, 35));
            $intent = htmlspecialchars((string) ($r['detected_intent'] ?? '-'));
            $time = substr((string) $r['created_at'], 11, 5);
            $lines[] = "• <code>{$time}</code> <b>{$intent}</b> — <i>{$msg}</i>";
        }

        return ResponseFormatter::card('📋 <b>12 Aktivitas Terakhir</b>', implode("\n", $lines));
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

    public function checkAllWebsites(): string
    {
        try {
            $sites = $this->pdo->query('SELECT label, url FROM monitored_sites WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
        } catch (Throwable) {
            return "⚠️ Tabel <code>monitored_sites</code> belum dimigrasi. Jalankan <code>database/migration_hosting_monitor.sql</code>.";
        }

        if ($sites === []) {
            return "🌐 <b>Monitor Website</b>\n\nBelum ada website terdaftar di <code>monitored_sites</code>.";
        }

        $lines = ["🌐 <b>Status Semua Website &amp; SSL</b>\n"];
        foreach ($sites as $site) {
            $label = htmlspecialchars((string) $site['label']);
            $url = (string) $site['url'];

            $start = microtime(true);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_NOBODY => false,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_USERAGENT => 'FernovaMonitor/1.0',
            ]);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            $ms = (int) round((microtime(true) - $start) * 1000);

            $sslInfo = $this->checkSslDaysRemaining($url);
            $icon = ($code >= 200 && $code < 400) ? '🟢' : '🔴';
            $statusText = $code > 0 ? "HTTP {$code} ({$ms}ms)" : ('Error: ' . htmlspecialchars($err));

            $lines[] = "{$icon} <b>{$label}</b>\n   <code>{$statusText}</code> | SSL: {$sslInfo}";
        }

        return implode("\n", $lines);
    }

    public function checkAllCpanelHosts(): string
    {
        try {
            $hosts = $this->pdo->query('SELECT label, cpanel_host, cpanel_user, api_token FROM managed_hosts WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
        } catch (Throwable) {
            return "⚠️ Tabel <code>managed_hosts</code> belum dimigrasi. Jalankan <code>database/migration_hosting_monitor.sql</code>.";
        }

        if ($hosts === []) {
            return "🏢 <b>Semua Hosting cPanel</b>\n\nBelum ada akun cPanel yang ditambahkan ke tabel <code>managed_hosts</code>.\n\n"
                . "<i>Buat cPanel API Token di menu <b>Manage API Tokens</b> pada masing-masing cPanel Rumahweb, lalu simpan ke tabel <code>managed_hosts</code>.</i>";
        }

        $lines = ["🏢 <b>Status Seluruh Hosting cPanel</b>\n"];
        foreach ($hosts as $h) {
            $label = htmlspecialchars((string) $h['label']);
            $host = rtrim((string) $h['cpanel_host'], '/');
            $user = (string) $h['cpanel_user'];
            $token = (string) $h['api_token'];

            try {
                // Mode 1: Lightweight PHP Health Agent URL (when cPanel API Tokens are disabled on shared hosting)
                if (str_contains($host, '.php')) {
                    $agentData = $this->callHealthAgent($host, $token);
                    $free = $agentData['disk_free_gb'] ?? '-';
                    $total = $agentData['disk_total_gb'] ?? '-';
                    $php = htmlspecialchars((string) ($agentData['php_version'] ?? '-'));
                    $lines[] = "🟢 <b>{$label}</b> (<code>{$user}</code>)\n"
                        . "   💾 Disk Bebas: <code>{$free} GB / {$total} GB</code>\n"
                        . "   🐘 PHP: <code>{$php}</code> | 🕒 <code>" . htmlspecialchars((string) ($agentData['server_time'] ?? '-')) . '</code>';
                    continue;
                }

                // Mode 2: Native cPanel UAPI
                $quota = $this->callCpanelUapi($host, $user, $token, 'Quota', 'get_quota_info');
                $domains = $this->callCpanelUapi($host, $user, $token, 'DomainInfo', 'list_domains');
                $dbs = $this->callCpanelUapi($host, $user, $token, 'Mysql', 'list_databases');

                $usedMb = (float) ($quota['data']['megabytes_used'] ?? 0);
                $limitMb = (float) ($quota['data']['megabyte_limit'] ?? 0);
                $diskText = $limitMb > 0
                    ? sprintf('%.1f MB / %.0f MB', $usedMb, $limitMb)
                    : sprintf('%.1f MB (Unlimited)', $usedMb);

                $domainCount = 0;
                if (!empty($domains['data']['main_domain'])) {
                    $domainCount += 1;
                }
                $domainCount += count($domains['data']['addon_domains'] ?? []);
                $domainCount += count($domains['data']['sub_domains'] ?? []);
                $dbCount = count($dbs['data'] ?? []);

                $lines[] = "🟢 <b>{$label}</b> (<code>{$user}</code>)\n"
                    . "   💾 Disk: <code>{$diskText}</code>\n"
                    . "   🌐 Domain/Sub: <b>{$domainCount}</b> | 🗄️ DB: <b>{$dbCount}</b>";
            } catch (Throwable $e) {
                $lines[] = "🔴 <b>{$label}</b> (<code>{$user}</code>)\n   ⚠️ " . htmlspecialchars($e->getMessage());
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<string, mixed>
     */
    private function callHealthAgent(string $agentUrl, string $key): array
    {
        $sep = str_contains($agentUrl, '?') ? '&' : '?';
        $url = $agentUrl . $sep . 'key=' . urlencode($key);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => true,
        ]);

        $res = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res === false || $code >= 400) {
            throw new \RuntimeException("Agent HTTP {$code}: " . ($err ?: 'akses ditolak'));
        }

        $decoded = json_decode($res, true);
        if (!is_array($decoded) || empty($decoded['ok'])) {
            throw new \RuntimeException('Respon agent tidak valid');
        }

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    private function callCpanelUapi(string $cpanelHost, string $user, string $token, string $module, string $function): array
    {
        $base = str_starts_with($cpanelHost, 'http') ? $cpanelHost : ('https://' . $cpanelHost . ':2083');
        $url = rtrim($base, '/') . "/execute/{$module}/{$function}";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: cpanel {$user}:{$token}"],
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
        ]);

        $res = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($res === false || $code >= 400) {
            throw new \RuntimeException("cPanel API HTTP {$code}: " . ($err ?: 'akses ditolak'));
        }

        $decoded = json_decode($res, true);
        if (!is_array($decoded) || empty($decoded['status'])) {
            $errors = is_array($decoded['errors'] ?? null) ? implode(', ', $decoded['errors']) : 'gagal membaca UAPI';
            throw new \RuntimeException($errors);
        }

        return $decoded;
    }

    private function checkSslDaysRemaining(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return '-';
        }

        $ctx = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => false,
                'verify_peer_name' => false,
            ],
        ]);

        $client = @stream_socket_client("ssl://{$host}:443", $errno, $errstr, 4, STREAM_CLIENT_CONNECT, $ctx);
        if ($client === false) {
            return 'No SSL ❌';
        }

        $params = stream_context_get_params($client);
        fclose($client);

        $cert = $params['options']['ssl']['peer_certificate'] ?? null;
        if (!$cert) {
            return 'Invalid ⚠️';
        }

        $parsed = openssl_x509_parse($cert);
        $validTo = $parsed['validTo_time_t'] ?? null;
        if (!$validTo) {
            return 'OK ✅';
        }

        $days = (int) floor(($validTo - time()) / 86400);
        return $days >= 0 ? "{$days} hari ✅" : "Expired ❌";
    }

    /**
     * Export full MySQL database to .sql and send directly to Owner Telegram chat.
     */
    public function sendDatabaseBackup(int $chatId): string
    {
        try {
            $tables = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            $now = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d_H-i-s');
            $sql = "-- Fernova Bot Database Backup ({$now} WIB)\nSET FOREIGN_KEY_CHECKS=0;\n\n";

            foreach ($tables as $table) {
                $createRow = $this->pdo->query("SHOW CREATE TABLE `{$table}`")->fetch();
                $createSql = $createRow['Create Table'] ?? '';
                if ($createSql !== '') {
                    $sql .= "DROP TABLE IF EXISTS `{$table}`;\n{$createSql};\n\n";
                }

                $rows = $this->pdo->query("SELECT * FROM `{$table}`")->fetchAll();
                foreach ($rows as $row) {
                    $cols = array_map(static fn(string $c): string => "`{$c}`", array_keys($row));
                    $vals = array_map(
                        fn($v): string => $v === null ? 'NULL' : $this->pdo->quote((string) $v),
                        array_values($row)
                    );
                    $sql .= "INSERT INTO `{$table}` (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n";
                }
                $sql .= "\n";
            }
            $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

            $tmpFile = sys_get_temp_dir() . "/backup_botcalendar_{$now}.sql";
            file_put_contents($tmpFile, $sql);
            $this->telegram->sendDocument(
                $chatId,
                $tmpFile,
                "📦 <b>Backup Database MySQL</b>\n🕒 {$now} WIB\n📋 Tabel: " . count($tables)
            );
            @unlink($tmpFile);

            return "📦 <b>Backup Database Berhasil Dikirim!</b>\nFile <code>backup_botcalendar_{$now}.sql</code> sudah dikirim ke chat Anda.";
        } catch (Throwable $e) {
            return '⚠️ Gagal membuat backup database: ' . htmlspecialchars($e->getMessage());
        }
    }

    /**
     * Check all monitored sites and hosting accounts, alerting Owner via Telegram on outages or hosting updates.
     */
    public function runAlertMonitor(): int
    {
        if ($this->adminTelegramId <= 0) {
            return 0;
        }

        $alerts = 0;
        $now = new DateTimeImmutable('now', $this->timezone);

        try {
            $sites = $this->pdo->query('SELECT * FROM monitored_sites WHERE is_active = 1')->fetchAll();
        } catch (Throwable) {
            $sites = [];
        }

        foreach ($sites as $site) {
            $url = (string) $site['url'];
            $label = htmlspecialchars((string) $site['label']);

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_CONNECTTIMEOUT => 4,
            ]);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            $sslStatus = $this->checkSslDaysRemaining($url);
            $sslLow = str_contains($sslStatus, 'Expired') || str_contains($sslStatus, 'No SSL')
                || (preg_match('/^(\d+)\s+hari/', $sslStatus, $sm) && (int) $sm[1] < 7);

            $prevCode = isset($site['last_status']) ? (int) $site['last_status'] : null;
            $isDown = ($code === 0 || $code >= 400);
            $this->pdo->prepare('UPDATE monitored_sites SET last_status = :st WHERE id = :id')
                ->execute(['st' => $code, 'id' => $site['id']]);

            if ($prevCode !== null && ($prevCode === 0 || $prevCode >= 400) && !$isDown) {
                $msg = ResponseFormatter::card(
                    '🟢 <b>Website Kembali Online!</b>',
                    "🟢 <b>{$label}</b>\n🔗 {$url}\n✅ Status: <code>HTTP {$code}</code>"
                );
                try {
                    $this->telegram->sendMessage($this->adminTelegramId, $msg);
                    $alerts++;
                } catch (Throwable) {
                }
            } elseif ($isDown || $sslLow) {
                $lastAlert = !empty($site['last_alert_at']) ? new DateTimeImmutable((string) $site['last_alert_at'], $this->timezone) : null;
                if ($lastAlert === null || $lastAlert->modify('+3 hours') <= $now) {
                    $reason = $isDown ? ('HTTP ' . $code . ($err ? " ({$err})" : '')) : "SSL: {$sslStatus}";
                    $msg = ResponseFormatter::card(
                        '🚨 <b>Alert Website / SSL!</b>',
                        "🔴 <b>{$label}</b>\n🔗 {$url}\n⚠️ Masalah: <code>" . htmlspecialchars($reason) . '</code>'
                    );
                    try {
                        $this->telegram->sendMessage($this->adminTelegramId, $msg);
                        $this->pdo->prepare('UPDATE monitored_sites SET last_alert_at = :at WHERE id = :id')
                            ->execute(['at' => $now->format('Y-m-d H:i:s'), 'id' => $site['id']]);
                        $alerts++;
                    } catch (Throwable) {
                    }
                }
            }
        }

        $alerts += $this->runHostChangeMonitor($now);

        return $alerts;
    }

    /**
     * Detect changes/updates across all active managed_hosts (status, PHP version, DB tables/size, disk)
     * and send a Telegram notification to Owner whenever an update is detected.
     */
    public function runHostChangeMonitor(DateTimeImmutable $now): int
    {
        if ($this->adminTelegramId <= 0) {
            return 0;
        }

        try {
            $this->pdo->query('SELECT last_snapshot FROM managed_hosts LIMIT 1');
        } catch (Throwable) {
            try {
                $this->pdo->exec('ALTER TABLE managed_hosts ADD COLUMN last_snapshot LONGTEXT NULL');
            } catch (Throwable) {
                return 0;
            }
        }

        try {
            $hosts = $this->pdo->query(
                'SELECT id, label, cpanel_host, cpanel_user, api_token, db_quota_mb, last_snapshot
                 FROM managed_hosts
                 WHERE is_active = 1
                 ORDER BY id ASC'
            )->fetchAll();
        } catch (Throwable) {
            try {
                $hosts = $this->pdo->query(
                    'SELECT id, label, cpanel_host, cpanel_user, api_token, 2048 AS db_quota_mb, last_snapshot
                     FROM managed_hosts
                     WHERE is_active = 1
                     ORDER BY id ASC'
                )->fetchAll();
            } catch (Throwable) {
                return 0;
            }
        }

        $alerts = 0;
        foreach ($hosts as $h) {
            $curr = $this->collectHostSnapshot($h);
            $prevJson = (string) ($h['last_snapshot'] ?? '');
            $prev = $prevJson !== '' ? json_decode($prevJson, true) : null;

            $quotaMb = max(2048, (int) ($h['db_quota_mb'] ?? 2048));
            if (is_array($prev)) {
                $changes = $this->detectHostChanges($prev, $curr, $quotaMb);
                if ($changes !== []) {
                    $label = htmlspecialchars((string) $h['label']);
                    $user = htmlspecialchars((string) $h['cpanel_user']);
                    $body = "🖥️ <b>{$label}</b> (<code>{$user}</code>)\n"
                        . '🕒 ' . $now->format('Y-m-d H:i:s') . " WIB\n\n"
                        . implode("\n", $changes);
                    $msg = ResponseFormatter::card(
                        '🔔 <b>Peringatan Update Hosting!</b>',
                        $body,
                        'Dipantau otomatis oleh Fernova Hosting Monitor'
                    );
                    try {
                        $this->telegram->sendMessage($this->adminTelegramId, $msg);
                        $alerts++;
                    } catch (Throwable) {
                    }
                }
            }

            try {
                $encoded = json_encode($curr, JSON_UNESCAPED_UNICODE);
                if ($encoded !== false) {
                    $this->pdo->prepare('UPDATE managed_hosts SET last_snapshot = :snap WHERE id = :id')
                        ->execute(['snap' => $encoded, 'id' => (int) $h['id']]);
                }
            } catch (Throwable) {
            }
        }

        return $alerts;
    }

    /**
     * @param array<string, mixed> $h
     * @return array<string, mixed>
     */
    private function collectHostSnapshot(array $h): array
    {
        $host = rtrim((string) $h['cpanel_host'], '/');
        $user = (string) $h['cpanel_user'];
        $token = (string) $h['api_token'];

        try {
            if (str_contains($host, '.php')) {
                $agentData = $this->callHealthAgent($host, $token);
                $dbMap = [];
                foreach ((array) ($agentData['databases'] ?? []) as $db) {
                    if (!is_array($db) || empty($db['name'])) {
                        continue;
                    }
                    $dbMap[(string) $db['name']] = [
                        'tables' => (int) ($db['tables'] ?? 0),
                        'size_mb' => round((float) ($db['size_mb'] ?? 0), 2),
                    ];
                }

                return [
                    'status' => 'ok',
                    'php_version' => (string) ($agentData['php_version'] ?? ''),
                    'app_commit' => (string) ($agentData['app_commit'] ?? ''),
                    'disk_free_gb' => isset($agentData['disk_free_gb']) ? round((float) $agentData['disk_free_gb'], 2) : null,
                    'disk_total_gb' => isset($agentData['disk_total_gb']) ? round((float) $agentData['disk_total_gb'], 2) : null,
                    'total_db_mb' => round((float) ($agentData['total_db_mb'] ?? 0), 2),
                    'databases' => $dbMap,
                ];
            }

            $dbs = $this->callCpanelUapi($host, $user, $token, 'Mysql', 'list_databases');
            $dbMap = [];
            $totalDbMb = 0.0;
            foreach ((array) ($dbs['data'] ?? []) as $db) {
                if (!is_array($db) || empty($db['database'])) {
                    continue;
                }
                $sizeMb = round(((float) ($db['disk_usage'] ?? 0)) / 1048576, 2);
                $totalDbMb += $sizeMb;
                $dbMap[(string) $db['database']] = [
                    'tables' => 0,
                    'size_mb' => $sizeMb,
                ];
            }

            return [
                'status' => 'ok',
                'php_version' => '',
                'disk_free_gb' => null,
                'total_db_mb' => round($totalDbMb, 2),
                'databases' => $dbMap,
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'error',
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Only alert on:
     * 1. Server Up / Down (kendala status)
     * 2. Disk Full / Near Full (disk server atau kuota DB 2 GB penuh)
     * 3. Server Updated (versi PHP atau commit server baru saja diperbarui)
     *
     * @param array<string, mixed> $prev
     * @param array<string, mixed> $curr
     * @return array<int, string>
     */
    private function detectHostChanges(array $prev, array $curr, int $quotaMb): array
    {
        $changes = [];
        $prevStatus = (string) ($prev['status'] ?? 'ok');
        $currStatus = (string) ($curr['status'] ?? 'ok');

        // 1. Server Up / Down
        if ($prevStatus !== $currStatus) {
            if ($currStatus === 'error') {
                $err = htmlspecialchars((string) ($curr['error'] ?? 'Tidak merespons'));
                $changes[] = "🔴 <b>Kendala Server (DOWN):</b> <code>{$err}</code>";
                return $changes;
            }
            $changes[] = '🟢 <b>Server Kembali Online (UP)!</b>';
            return $changes;
        }

        if ($currStatus === 'error') {
            return [];
        }

        // 2. Server Baru Saja Diperbarui (PHP version atau app commit)
        $prevPhp = (string) ($prev['php_version'] ?? '');
        $currPhp = (string) ($curr['php_version'] ?? '');
        if ($prevPhp !== '' && $currPhp !== '' && $prevPhp !== $currPhp) {
            $changes[] = '🔄 <b>Server Baru Saja Diperbarui (PHP):</b> <code>' . htmlspecialchars($prevPhp) . '</code> ➜ <code>' . htmlspecialchars($currPhp) . '</code>';
        }

        $prevCommit = (string) ($prev['app_commit'] ?? '');
        $currCommit = (string) ($curr['app_commit'] ?? '');
        if ($prevCommit !== '' && $currCommit !== '' && $prevCommit !== $currCommit) {
            $changes[] = '🔄 <b>Server Baru Saja Diperbarui (Kode):</b> <code>' . htmlspecialchars($prevCommit) . '</code> ➜ <code>' . htmlspecialchars($currCommit) . '</code>';
        }

        // 3. Disk Penuh Saja (Server disk >= 90% atau <= 5 GB bebas, atau DB >= 90% dari kuota 2 GB)
        $isDiskFull = static function (array $snap): bool {
            $free = $snap['disk_free_gb'] ?? null;
            $total = $snap['disk_total_gb'] ?? null;
            if (!is_numeric($free)) {
                return false;
            }
            $freeGb = (float) $free;
            if ($freeGb <= 5.0) {
                return true;
            }
            if (is_numeric($total) && (float) $total > 0) {
                return (($freeGb / (float) $total) <= 0.10);
            }
            return false;
        };

        if ($isDiskFull($curr) && !$isDiskFull($prev)) {
            $changes[] = sprintf(
                '🚨 <b>Disk Hosting Penuh / Hampir Habis!</b> Sisa: <code>%.2f GB</code>',
                (float) ($curr['disk_free_gb'] ?? 0)
            );
        }

        $prevTotalDb = (float) ($prev['total_db_mb'] ?? 0);
        $currTotalDb = (float) ($curr['total_db_mb'] ?? 0);
        if ($currTotalDb >= ($quotaMb * 0.9) && $prevTotalDb < ($quotaMb * 0.9)) {
            $changes[] = sprintf(
                '🚨 <b>Disk Database Penuh!</b> Pemakaian: <code>%.2f MB / %d MB (2 GB)</code>',
                $currTotalDb,
                $quotaMb
            );
        }

        return $changes;
    }
}
