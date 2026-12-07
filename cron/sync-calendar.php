<?php

declare(strict_types=1);

/**
 * Cron Job: Retry/sync pending schedules to Google Calendar for connected users.
 * Recommended schedule (cPanel Cron): * /15 * * * * php /path/to/cron/sync-calendar.php
 */

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Container;
use App\Repository\ScheduleRepository;

$container = new Container();
$pdo = $container->pdo();
$scheduleRepo = new ScheduleRepository($pdo);
$googleCalendar = $container->googleCalendar();

$usersStmt = $pdo->query('SELECT id FROM users WHERE google_connected = 1');
$users = $usersStmt->fetchAll();

$synced = 0;
$failed = 0;

foreach ($users as $user) {
    $userId = (int) $user['id'];
    $pending = $scheduleRepo->findPendingSync($userId);

    foreach ($pending as $schedule) {
        try {
            $gId = $googleCalendar->upsertEvent($userId, $schedule);
            if ($gId !== null) {
                $scheduleRepo->update((int) $schedule['id'], $userId, [
                    'google_event_id' => $gId,
                    'sync_status' => 'synced',
                ]);
                $synced++;
            } else {
                $failed++;
            }
        } catch (Throwable $e) {
            $scheduleRepo->update((int) $schedule['id'], $userId, ['sync_status' => 'sync_failed']);
            $failed++;
            error_log('[Cron Sync Error] Schedule ' . $schedule['id'] . ': ' . $e->getMessage());
        }
    }
}

if (PHP_SAPI === 'cli') {
    echo sprintf("[%s] Google Calendar Sync - Synced: %d | Failed: %d\n", date('Y-m-d H:i:s'), $synced, $failed);
}

// Run ILMU2 (.ics) Live Auto-Sync for users with ilmu_ics_url configured
$ilmuImported = 0;
try {
    $ilmuUsers = $pdo->query("SELECT * FROM users WHERE ilmu_ics_url IS NOT NULL AND ilmu_ics_url != ''")->fetchAll();
    if ($ilmuUsers !== []) {
        $icsSync = new \App\Service\IcsSyncService($container->config()['app']['timezone']);
        $reminderRepo = new \App\Repository\ReminderRepository($pdo);
        $tz = new DateTimeZone($container->config()['app']['timezone']);
        $now = new DateTimeImmutable('now', $tz);
        $today = $now->format('Y-m-d');

        foreach ($ilmuUsers as $iu) {
            $uid = (int) $iu['id'];
            try {
                $events = $icsSync->fetchEvents((string) $iu['ilmu_ics_url']);
                foreach ($events as $ev) {
                    if ($ev['event_date'] < $today || $scheduleRepo->findByIlmuUid($uid, $ev['uid']) !== null) {
                        continue;
                    }
                    $sid = $scheduleRepo->create([
                        'user_id' => $uid,
                        'title' => $ev['title'],
                        'category' => 'task',
                        'description' => trim(($ev['description'] ?? '') . "\n[ILMU:" . $ev['uid'] . ']'),
                        'location' => 'ILMU2 UPN Jatim',
                        'event_date' => $ev['event_date'],
                        'start_time' => $ev['start_time'],
                        'end_time' => $ev['end_time'],
                        'duration_minutes' => 15,
                        'reminder_minutes' => 60,
                        'sync_status' => !empty($iu['google_connected']) ? 'pending_sync' : 'local_only',
                        'status' => 'active',
                    ]);
                    $evStart = new DateTimeImmutable("{$ev['event_date']} {$ev['start_time']}", $tz);
                    foreach (['-1 day', '-5 hours'] as $off) {
                        $rat = $evStart->modify($off);
                        if ($rat > $now) {
                            $reminderRepo->create($sid, $uid, $rat->format('Y-m-d H:i:s'));
                        }
                    }
                    $ilmuImported++;
                }
            } catch (Throwable $e) {
                error_log('[Cron ILMU2 Sync Error] User ' . $uid . ': ' . $e->getMessage());
            }
        }
    }
} catch (Throwable $e) {
    error_log('[Cron ILMU2 Error] ' . $e->getMessage());
}

// Run Website & SSL Down Alert Monitor
$hostingManager = new \App\Service\HostingManagerService(
    $pdo,
    $container->telegram(),
    $googleCalendar,
    (int) ($container->config()['telegram']['admin_telegram_id'] ?? 0),
    $container->config()['app']['timezone']
);
$alerts = $hostingManager->runAlertMonitor();

if (PHP_SAPI === 'cli') {
    echo sprintf("[%s] Website/SSL Alerts sent: %d\n", date('Y-m-d H:i:s'), $alerts);
}
