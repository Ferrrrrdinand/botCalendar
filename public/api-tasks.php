<?php

declare(strict_types=1);

/**
 * JSON API for the Web Calendar & Task Manager UI.
 * Shares the same MySQL database, reminders, ILMU2 tasks, and Google Calendar sync as the Telegram Bot.
 */

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Container;
use App\Repository\ReminderRepository;
use App\Repository\ScheduleRepository;

session_start();
header('Content-Type: application/json; charset=utf-8');

$container = new Container();
$config = $container->config();
$pdo = $container->pdo();
$tz = new DateTimeZone($config['app']['timezone']);
$expectedKey = (string) ($config['app']['setup_secret_key'] ?? '');

$isAuthed = !empty($_SESSION['fernova_web_authed']) && $_SESSION['fernova_web_authed'] === true;

$action = (string) ($_GET['action'] ?? '');
$rawBody = file_get_contents('php://input');
$jsonBody = ($rawBody !== false && $rawBody !== '') ? json_decode($rawBody, true) : null;
$input = is_array($jsonBody) ? $jsonBody : $_POST;

if ($action === 'login') {
    $provided = trim((string) ($input['key'] ?? ''));
    if ($expectedKey === '' || ($provided !== '' && hash_equals($expectedKey, $provided))) {
        $_SESSION['fernova_web_authed'] = true;
        echo json_encode(['ok' => true]);
        exit;
    }
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Kunci akses salah.']);
    exit;
}

if ($action === 'logout') {
    $_SESSION['fernova_web_authed'] = false;
    session_destroy();
    echo json_encode(['ok' => true]);
    exit;
}

if (!$isAuthed) {
    $headerKey = (string) ($_SERVER['HTTP_X_WEB_KEY'] ?? $_GET['key'] ?? '');
    if ($expectedKey === '' || ($headerKey !== '' && hash_equals($expectedKey, $headerKey))) {
        $_SESSION['fernova_web_authed'] = true;
        $isAuthed = true;
    }
}

if (!$isAuthed) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

// Resolve primary owner user
$adminTgId = (int) ($config['telegram']['admin_telegram_id'] ?? 0);
$owner = null;
if ($adminTgId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE telegram_user_id = :tg LIMIT 1');
    $stmt->execute(['tg' => $adminTgId]);
    $owner = $stmt->fetch() ?: null;
}
if ($owner === null) {
    $owner = $pdo->query("SELECT * FROM users ORDER BY FIELD(role, 'owner', 'user'), id ASC LIMIT 1")->fetch() ?: null;
}
if ($owner === null) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'User belum terdaftar di database.']);
    exit;
}

$userId = (int) $owner['id'];
$scheduleRepo = new ScheduleRepository($pdo);
$reminderRepo = new ReminderRepository($pdo);
$gcal = $container->googleCalendar();

try {
    if ($action === 'list') {
        $now = new DateTimeImmutable('now', $tz);
        $start = (string) ($_GET['start'] ?? $now->format('Y-m-01'));
        $end = (string) ($_GET['end'] ?? $now->format('Y-m-t'));
        $today = $now->format('Y-m-d');

        $stmt = $pdo->prepare(
            "SELECT id, title, category, description, location, event_date, start_time, end_time,
                    duration_minutes, reminder_minutes, is_recurring, recurrence_type, sync_status, status
             FROM schedules
             WHERE user_id = :uid
               AND group_chat_id IS NULL
               AND status IN ('active', 'completed')
               AND event_date BETWEEN :start_date AND :end_date
             ORDER BY event_date ASC, start_time ASC"
        );
        $stmt->execute(['uid' => $userId, 'start_date' => $start, 'end_date' => $end]);
        $events = $stmt->fetchAll();

        $upcomingStmt = $pdo->prepare(
            "SELECT id, title, category, description, location, event_date, start_time, end_time, status
             FROM schedules
             WHERE user_id = :uid
               AND group_chat_id IS NULL
               AND category = 'task'
               AND status = 'active'
               AND event_date >= :today
             ORDER BY event_date ASC, start_time ASC
             LIMIT 30"
        );
        $upcomingStmt->execute(['uid' => $userId, 'today' => $today]);
        $upcomingTasks = $upcomingStmt->fetchAll();

        $statsStmt = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN status = 'active' AND category = 'task' THEN 1 ELSE 0 END) AS active_tasks,
                SUM(CASE WHEN status = 'completed' AND category = 'task' THEN 1 ELSE 0 END) AS completed_tasks,
                SUM(CASE WHEN status = 'active' AND event_date = :today THEN 1 ELSE 0 END) AS today_count,
                SUM(CASE WHEN status = 'active' AND category = 'class' AND event_date BETWEEN :today2 AND :week_end THEN 1 ELSE 0 END) AS week_classes
             FROM schedules
             WHERE user_id = :uid AND group_chat_id IS NULL"
        );
        $statsStmt->execute([
            'uid' => $userId,
            'today' => $today,
            'today2' => $today,
            'week_end' => $now->modify('+6 days')->format('Y-m-d'),
        ]);
        $stats = $statsStmt->fetch() ?: [];

        echo json_encode([
            'ok' => true,
            'today' => $today,
            'user' => [
                'name' => (string) ($owner['first_name'] ?: ($owner['username'] ?: 'Owner')),
                'google_connected' => !empty($owner['google_connected']),
                'ilmu_connected' => !empty($owner['ilmu_ics_url']),
            ],
            'stats' => [
                'active_tasks' => (int) ($stats['active_tasks'] ?? 0),
                'completed_tasks' => (int) ($stats['completed_tasks'] ?? 0),
                'today_count' => (int) ($stats['today_count'] ?? 0),
                'week_classes' => (int) ($stats['week_classes'] ?? 0),
            ],
            'events' => $events,
            'upcoming_tasks' => $upcomingTasks,
        ]);
        exit;
    }

    if ($action === 'create') {
        $title = trim((string) ($input['title'] ?? ''));
        $eventDate = trim((string) ($input['event_date'] ?? ''));
        if ($title === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $eventDate)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Judul dan tanggal (YYYY-MM-DD) wajib diisi.']);
            exit;
        }

        $category = in_array(($input['category'] ?? 'task'), ['task', 'schedule', 'class', 'reminder'], true)
            ? (string) $input['category']
            : 'task';
        $startTime = trim((string) ($input['start_time'] ?? ($category === 'task' ? '23:59' : '09:00')));
        if (strlen($startTime) === 5) {
            $startTime .= ':00';
        }
        $endTime = trim((string) ($input['end_time'] ?? ''));
        if ($endTime === '') {
            $dtStart = DateTimeImmutable::createFromFormat('H:i:s', $startTime, $tz);
            $endTime = $dtStart ? $dtStart->modify('+60 minutes')->format('H:i:s') : $startTime;
        } elseif (strlen($endTime) === 5) {
            $endTime .= ':00';
        }

        $data = [
            'user_id' => $userId,
            'group_chat_id' => null,
            'title' => $title,
            'category' => $category,
            'description' => trim((string) ($input['description'] ?? '')) ?: null,
            'location' => trim((string) ($input['location'] ?? '')) ?: null,
            'event_date' => $eventDate,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration_minutes' => 60,
            'reminder_minutes' => (int) ($input['reminder_minutes'] ?? 60),
            'is_recurring' => 0,
            'recurrence_type' => 'none',
            'recurrence_count' => 1,
            'sync_status' => !empty($owner['google_connected']) ? 'pending_sync' : 'local_only',
            'status' => 'active',
        ];

        $scheduleId = $scheduleRepo->create($data);

        $now = new DateTimeImmutable('now', $tz);
        $evStart = new DateTimeImmutable("{$eventDate} {$startTime}", $tz);
        foreach (['-1 day', '-5 hours'] as $off) {
            $rat = $evStart->modify($off);
            if ($rat > $now) {
                $reminderRepo->create($scheduleId, $userId, $rat->format('Y-m-d H:i:s'));
            }
        }

        if (!empty($owner['google_connected'])) {
            try {
                $gid = $gcal->upsertEvent($userId, $data);
                if ($gid !== null) {
                    $scheduleRepo->update($scheduleId, $userId, ['google_event_id' => $gid, 'sync_status' => 'synced']);
                }
            } catch (Throwable) {
            }
        }

        echo json_encode(['ok' => true, 'id' => $scheduleId]);
        exit;
    }

    if ($action === 'update') {
        $id = (int) ($input['id'] ?? 0);
        $existing = $scheduleRepo->findById($id, $userId);
        if ($existing === null) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Jadwal tidak ditemukan.']);
            exit;
        }

        $fields = [];
        if (isset($input['title']) && trim((string) $input['title']) !== '') {
            $fields['title'] = trim((string) $input['title']);
        }
        if (isset($input['category']) && in_array($input['category'], ['task', 'schedule', 'class', 'reminder'], true)) {
            $fields['category'] = (string) $input['category'];
        }
        if (isset($input['event_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $input['event_date'])) {
            $fields['event_date'] = (string) $input['event_date'];
        }
        if (isset($input['start_time']) && trim((string) $input['start_time']) !== '') {
            $st = trim((string) $input['start_time']);
            $fields['start_time'] = strlen($st) === 5 ? ($st . ':00') : $st;
        }
        if (isset($input['end_time']) && trim((string) $input['end_time']) !== '') {
            $et = trim((string) $input['end_time']);
            $fields['end_time'] = strlen($et) === 5 ? ($et . ':00') : $et;
        }
        if (array_key_exists('location', $input)) {
            $fields['location'] = trim((string) $input['location']) ?: null;
        }
        if (array_key_exists('description', $input)) {
            $fields['description'] = trim((string) $input['description']) ?: null;
        }

        if ($fields !== []) {
            if (!empty($owner['google_connected'])) {
                $fields['sync_status'] = 'pending_sync';
            }
            $scheduleRepo->update($id, $userId, $fields);
        }

        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'toggle_complete') {
        $id = (int) ($input['id'] ?? 0);
        $existing = $scheduleRepo->findById($id, $userId);
        if ($existing === null) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Tugas tidak ditemukan.']);
            exit;
        }

        $newStatus = ($existing['status'] === 'completed') ? 'active' : 'completed';
        $scheduleRepo->update($id, $userId, ['status' => $newStatus]);
        if ($newStatus === 'completed') {
            $reminderRepo->deleteForSchedule($id);
        }

        echo json_encode(['ok' => true, 'status' => $newStatus]);
        exit;
    }

    if ($action === 'delete') {
        $id = (int) ($input['id'] ?? 0);
        $existing = $scheduleRepo->findById($id, $userId);
        if ($existing === null) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Data tidak ditemukan.']);
            exit;
        }

        $scheduleRepo->cancel($id, $userId);
        $reminderRepo->deleteForSchedule($id);
        if (!empty($owner['google_connected']) && !empty($existing['google_event_id'])) {
            try {
                $gcal->deleteEvent($userId, (string) $existing['google_event_id']);
            } catch (Throwable) {
            }
        }

        echo json_encode(['ok' => true]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Aksi tidak dikenal.']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
