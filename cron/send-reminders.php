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
        if ($delivered) {
            $reminderRepo->markSent((int) $rem['reminder_id'], $nowStr);
            $sentCount++;
        }
    } catch (Throwable $e) {
        error_log('[Cron Reminder Error] ID ' . $rem['reminder_id'] . ': ' . $e->getMessage());
    }
}

$purged = $contextRepo->purgeExpired($nowStr);

if (PHP_SAPI === 'cli') {
    echo sprintf("[%s] Reminders sent: %d | Expired contexts purged: %d\n", $nowStr, $sentCount, $purged);
}
