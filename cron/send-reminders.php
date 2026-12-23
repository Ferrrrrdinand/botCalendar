<?php

declare(strict_types=1);

/**
 * Cron Job: Send due Telegram reminders and purge expired conversation contexts.
 * Recommended schedule (cPanel Cron): * * * * * php /path/to/cron/send-reminders.php
 */

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Container;
use App\Repository\ContextRepository;
use App\Repository\ReminderRepository;

$container = new Container();
$config = $container->config();
$tz = new DateTimeZone($config['app']['timezone']);
$now = new DateTimeImmutable('now', $tz);
$nowStr = $now->format('Y-m-d H:i:s');

$pdo = $container->pdo();
$reminderRepo = new ReminderRepository($pdo);
$contextRepo = new ContextRepository($pdo);
$telegram = $container->telegram();
$whatsapp = $container->whatsapp();
$line = $container->line();

$dueReminders = $reminderRepo->findDueReminders($nowStr, 50);
$sentCount = 0;

foreach ($dueReminders as $rem) {
    $loc = !empty($rem['location']) ? "\n📍 Lokasi: " . htmlspecialchars((string) $rem['location']) : '';
    $desc = !empty($rem['description']) ? "\n📝 Catatan: " . htmlspecialchars((string) $rem['description']) : '';

    $eventDt = new DateTimeImmutable($rem['event_date'] . ' ' . $rem['start_time'], $tz);
    $hoursLeft = max(0, (int) round(($eventDt->getTimestamp() - $now->getTimestamp()) / 3600));
    $badge = match (true) {
        $hoursLeft >= 20 => 'H-1 Hari (24 jam lagi)',
        $hoursLeft >= 4 => 'H-5 Jam',
        $hoursLeft >= 1 => "{$hoursLeft} jam lagi",
        default => 'Sebentar lagi',
    };

    $message = "⏰ <b>Pengingat Jadwal ({$badge})!</b>\n"
        . "━━━━━━━━━━━━━━━━━━━━━━\n"
        . '📌 <b>' . htmlspecialchars((string) $rem['title']) . "</b>\n"
        . '📅 Tanggal: ' . $rem['event_date'] . "\n"
        . '🕒 Jam: ' . substr((string) $rem['start_time'], 0, 5)
        . ' - ' . substr((string) $rem['end_time'], 0, 5) . ' WIB'
        . $loc
        . $desc;

    try {
        $delivered = false;
        if (!empty($rem['chat_id'])) {
            $telegram->sendMessage((int) $rem['chat_id'], $message);
            $delivered = true;
        }
        if (!empty($rem['whatsapp_phone']) && $whatsapp->isConfigured()) {
            $whatsapp->sendTextMessage((string) $rem['whatsapp_phone'], $message);
            $delivered = true;
        }
        if (!empty($rem['line_user_id']) && $line->isConfigured()) {
            $line->pushText((string) $rem['line_user_id'], $message);
            $delivered = true;
        }
        if ($delivered) {
            $reminderRepo->markSent((int) $rem['reminder_id'], $nowStr);
            $sentCount++;
        }
    } catch (Throwable $e) {
        error_log('[Cron Reminder Error] ID ' . $rem['reminder_id'] . ': ' . $e->getMessage());
    }
}

$purged = $contextRepo->purgeExpired($nowStr);

// Morning Briefing: between 06:55 and 07:15 WIB once per day
$briefingSent = 0;
$hhmm = $now->format('H:i');
if ($hhmm >= '06:55' && $hhmm <= '07:15') {
    $today = $now->format('Y-m-d');
    try {
        $users = $pdo->query(
            "SELECT * FROM users WHERE morning_briefing = 1 AND (last_briefing_date IS NULL OR last_briefing_date < '{$today}')"
        )->fetchAll();

        $scheduleRepo = new \App\Repository\ScheduleRepository($pdo);
        foreach ($users as $u) {
            $uid = (int) $u['id'];
            $todayItems = $scheduleRepo->findByDate($uid, $today);
            $classesToday = $scheduleRepo->findByCategoryAndDate($uid, 'class', $today);
            $activeTasks = $scheduleRepo->findByCategory($uid, 'task', $today, 5);

            $body = '📅 <b>Tanggal:</b> ' . $today . "\n"
                . '📌 <b>Agenda Hari Ini:</b> ' . count($todayItems) . " kegiatan\n"
                . '🎓 <b>Kuliah Hari Ini:</b> ' . count($classesToday) . " mata kuliah\n"
                . '📝 <b>Deadline Tugas Aktif:</b> ' . count($activeTasks) . ' tugas';

            if ($classesToday !== []) {
                $body .= "\n\n🎓 <b>Kuliah Hari Ini:</b>";
                foreach ($classesToday as $c) {
                    $body .= "\n• <b>" . htmlspecialchars((string) $c['title']) . '</b> (' . substr((string) $c['start_time'], 0, 5) . ' WIB)';
                }
            }
            if ($activeTasks !== []) {
                $body .= "\n\n📝 <b>Tugas Terdekat:</b>";
                foreach (array_slice($activeTasks, 0, 3) as $t) {
                    $body .= "\n• " . htmlspecialchars((string) $t['title']) . " ({$t['event_date']})";
                }
            }

            $briefMsg = \App\Service\ResponseFormatter::card(
                '☀️ <b>Selamat Pagi, ' . htmlspecialchars((string) ($u['first_name'] ?: 'Teman')) . '!</b>',
                $body,
                'Semangat menjalani hari ini!'
            );

            $sent = false;
            if (!empty($u['chat_id'])) {
                $telegram->sendMessage((int) $u['chat_id'], $briefMsg);
                $sent = true;
            }
            if (!empty($u['whatsapp_phone']) && $whatsapp->isConfigured()) {
                $whatsapp->sendTextMessage((string) $u['whatsapp_phone'], $briefMsg);
                $sent = true;
            }
            if (!empty($u['line_user_id']) && $line->isConfigured()) {
                $line->pushText((string) $u['line_user_id'], $briefMsg);
                $sent = true;
            }
            if ($sent) {
                $pdo->prepare('UPDATE users SET last_briefing_date = :d WHERE id = :id')
                    ->execute(['d' => $today, 'id' => $uid]);
                $briefingSent++;
            }
        }
    } catch (Throwable $e) {
        error_log('[Cron Briefing Error] ' . $e->getMessage());
    }
}

// Auto-purge class schedules from past 6-month semesters (Jan-Jun / Jul-Dec) once per hour
if ((int) $now->format('i') === 0) {
    try {
        $scheduleRepo = new \App\Repository\ScheduleRepository($pdo);
        $scheduleRepo->purgeExpiredSemesterClasses($now->format('Y-m-d'));
    } catch (Throwable $e) {
        error_log('[Cron Semester Purge Error] ' . $e->getMessage());
    }
}

// Auto-sync ILMU2 (.ics) tasks every 1 minute and notify Telegram on new/updated tasks
$ilmuResult = ['imported' => 0, 'updated' => 0, 'notified' => 0];
try {
    $icsSync = new \App\Service\IcsSyncService($config['app']['timezone']);
    $ilmuResult = $icsSync->syncAllUsers($pdo, $telegram, $now, $line);
} catch (Throwable $e) {
    error_log('[Cron ILMU2 Error] ' . $e->getMessage());
}

if (PHP_SAPI === 'cli') {
    echo sprintf(
        "[%s] Reminders sent: %d | Briefings: %d | ILMU2 (+%d / ~%d / notif %d) | Expired contexts purged: %d\n",
        $nowStr,
        $sentCount,
        $briefingSent,
        $ilmuResult['imported'],
        $ilmuResult['updated'],
        $ilmuResult['notified'],
        $purged
    );
}
