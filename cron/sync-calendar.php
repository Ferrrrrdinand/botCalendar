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
