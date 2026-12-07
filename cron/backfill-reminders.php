<?php

declare(strict_types=1);

/**
 * One-time / idempotent backfill script to ensure all active upcoming schedules
 * have H-1 day (24h) and H-5 hours reminders.
 */

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Container;

$container = new Container();
$pdo = $container->pdo();
$tz = new DateTimeZone($container->config()['app']['timezone']);
$now = new DateTimeImmutable('now', $tz);

$schedules = $pdo->query(
    "SELECT id, user_id, event_date, start_time, description FROM schedules
     WHERE status = 'active' AND event_date >= CURDATE()
     ORDER BY event_date ASC, start_time ASC"
)->fetchAll();

$added = 0;
$checkStmt = $pdo->prepare('SELECT COUNT(*) FROM reminders WHERE schedule_id = :sid AND remind_at = :rat');
$insertStmt = $pdo->prepare('INSERT INTO reminders (schedule_id, user_id, remind_at, is_sent) VALUES (:sid, :uid, :rat, 0)');

foreach ($schedules as $s) {
    if (($s['description'] ?? '') === 'Timer Fokus / Pomodoro') {
        continue;
    }

    $eventStart = new DateTimeImmutable($s['event_date'] . ' ' . $s['start_time'], $tz);
    foreach (['-1 day', '-5 hours'] as $offset) {
        $remindAtDt = $eventStart->modify($offset);
        if ($remindAtDt <= $now) {
            continue;
        }
        $remindAt = $remindAtDt->format('Y-m-d H:i:s');
        $checkStmt->execute(['sid' => $s['id'], 'rat' => $remindAt]);
        if ((int) $checkStmt->fetchColumn() === 0) {
            $insertStmt->execute(['sid' => $s['id'], 'uid' => $s['user_id'], 'rat' => $remindAt]);
            $added++;
        }
    }
}

echo "Backfill complete. Added {$added} H-1 / H-5h reminders.\n";
