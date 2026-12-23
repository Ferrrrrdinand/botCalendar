<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class ScheduleRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO schedules (
                user_id, group_chat_id, title, category, description, location, event_date, start_time, end_time,
                duration_minutes, reminder_minutes, is_recurring, recurrence_type, recurrence_count,
                google_event_id, sync_status, status
             ) VALUES (
                :user_id, :group_chat_id, :title, :category, :description, :location, :event_date, :start_time, :end_time,
                :duration_minutes, :reminder_minutes, :is_recurring, :recurrence_type, :recurrence_count,
                :google_event_id, :sync_status, :status
             )'
        );
        $stmt->execute([
            'user_id' => $data['user_id'],
            'group_chat_id' => $data['group_chat_id'] ?? null,
            'title' => $data['title'],
            'category' => $data['category'] ?? 'schedule',
            'description' => $data['description'] ?? null,
            'location' => $data['location'] ?? null,
            'event_date' => $data['event_date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'duration_minutes' => $data['duration_minutes'] ?? 60,
            'reminder_minutes' => $data['reminder_minutes'] ?? 15,
            'is_recurring' => !empty($data['is_recurring']) ? 1 : 0,
            'recurrence_type' => $data['recurrence_type'] ?? 'none',
            'recurrence_count' => $data['recurrence_count'] ?? 1,
            'google_event_id' => $data['google_event_id'] ?? null,
            'sync_status' => $data['sync_status'] ?? 'local_only',
            'status' => $data['status'] ?? 'active',
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return ?array<string, mixed>
     */
    public function findById(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM schedules WHERE id = :id AND user_id = :user_id LIMIT 1');
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * @return ?array<string, mixed>
     */
    public function findByGoogleEventId(int $userId, string $googleEventId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM schedules WHERE user_id = :user_id AND google_event_id = :gid LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId, 'gid' => $googleEventId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * @return ?array<string, mixed>
     */
    public function findDuplicate(int $userId, string $title, string $eventDate, string $startTime): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM schedules
             WHERE user_id = :user_id
               AND group_chat_id IS NULL
               AND title = :title
               AND event_date = :edate
               AND start_time = :stime
               AND status = 'active'
             LIMIT 1"
        );
        $stmt->execute([
            'user_id' => $userId,
            'title' => $title,
            'edate' => $eventDate,
            'stime' => $startTime,
        ]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findByDate(int $userId, string $date, ?int $groupChatId = null): array
    {
        if ($groupChatId !== null && $groupChatId < 0) {
            $stmt = $this->pdo->prepare(
                "SELECT * FROM schedules
                 WHERE group_chat_id = :gid AND event_date = :event_date AND status = 'active'
                 ORDER BY start_time ASC"
            );
            $stmt->execute(['gid' => $groupChatId, 'event_date' => $date]);
            return $stmt->fetchAll();
        }

        $stmt = $this->pdo->prepare(
            "SELECT * FROM schedules
             WHERE user_id = :user_id AND group_chat_id IS NULL AND event_date = :event_date AND status = 'active'
             ORDER BY start_time ASC"
        );
        $stmt->execute(['user_id' => $userId, 'event_date' => $date]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findByDateRange(int $userId, string $startDate, string $endDate, ?int $groupChatId = null): array
    {
        if ($groupChatId !== null && $groupChatId < 0) {
            $stmt = $this->pdo->prepare(
                "SELECT * FROM schedules
                 WHERE group_chat_id = :gid
                   AND event_date BETWEEN :start_date AND :end_date
                   AND status = 'active'
                 ORDER BY event_date ASC, start_time ASC"
            );
            $stmt->execute([
                'gid' => $groupChatId,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);
            return $stmt->fetchAll();
        }

        $stmt = $this->pdo->prepare(
            "SELECT * FROM schedules
             WHERE user_id = :user_id
               AND group_chat_id IS NULL
               AND event_date BETWEEN :start_date AND :end_date
               AND status = 'active'
             ORDER BY event_date ASC, start_time ASC"
        );
        $stmt->execute([
            'user_id' => $userId,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findUpcoming(int $userId, string $fromDate, int $limit = 15, ?int $groupChatId = null): array
    {
        if ($groupChatId !== null && $groupChatId < 0) {
            $stmt = $this->pdo->prepare(
                "SELECT * FROM schedules
                 WHERE group_chat_id = :gid AND event_date >= :from_date AND status = 'active'
                 ORDER BY event_date ASC, start_time ASC
                 LIMIT :lim"
            );
            $stmt->bindValue(':gid', $groupChatId, PDO::PARAM_INT);
            $stmt->bindValue(':from_date', $fromDate);
            $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        }

        $stmt = $this->pdo->prepare(
            "SELECT * FROM schedules
             WHERE user_id = :user_id AND group_chat_id IS NULL AND event_date >= :from_date AND status = 'active'
             ORDER BY event_date ASC, start_time ASC
             LIMIT :lim"
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':from_date', $fromDate);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function search(int $userId, string $keyword, ?int $groupChatId = null): array
    {
        $like = '%' . $keyword . '%';
        if ($groupChatId !== null && $groupChatId < 0) {
            $stmt = $this->pdo->prepare(
                "SELECT * FROM schedules
                 WHERE group_chat_id = :gid
                   AND status = 'active'
                   AND (title LIKE :k1 OR description LIKE :k2 OR location LIKE :k3)
                 ORDER BY event_date ASC, start_time ASC
                 LIMIT 20"
            );
            $stmt->execute(['gid' => $groupChatId, 'k1' => $like, 'k2' => $like, 'k3' => $like]);
            return $stmt->fetchAll();
        }

        $stmt = $this->pdo->prepare(
            "SELECT * FROM schedules
             WHERE user_id = :user_id
               AND group_chat_id IS NULL
               AND status = 'active'
               AND (title LIKE :k1 OR description LIKE :k2 OR location LIKE :k3)
             ORDER BY event_date ASC, start_time ASC
             LIMIT 20"
        );
        $stmt->execute([
            'user_id' => $userId,
            'k1' => $like,
            'k2' => $like,
            'k3' => $like,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * Find overlapping active schedules on the same date.
     *
     * @return list<array<string, mixed>>
     */
    public function findConflicts(
        int $userId,
        string $eventDate,
        string $startTime,
        string $endTime,
        ?int $excludeId = null
    ): array {
        $sql = "SELECT * FROM schedules
                WHERE user_id = :user_id
                  AND event_date = :event_date
                  AND status = 'active'
                  AND start_time < :end_time
                  AND end_time > :start_time";
        $params = [
            'user_id' => $userId,
            'event_date' => $eventDate,
            'start_time' => $startTime,
            'end_time' => $endTime,
        ];

        if ($excludeId !== null) {
            $sql .= ' AND id != :exclude_id';
            $params['exclude_id'] = $excludeId;
        }

        $sql .= ' ORDER BY start_time ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function update(int $id, int $userId, array $fields): bool
    {
        if ($fields === []) {
            return false;
        }

        $allowed = [
            'title', 'category', 'description', 'location', 'event_date', 'start_time', 'end_time',
            'duration_minutes', 'reminder_minutes', 'is_recurring', 'recurrence_count',
            'google_event_id', 'sync_status', 'status',
        ];
        $sets = [];
        $params = ['id' => $id, 'user_id' => $userId];

        foreach ($fields as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $sets[] = "{$key} = :{$key}";
                $params[$key] = $value;
            }
        }

        if ($sets === []) {
            return false;
        }

        $sql = 'UPDATE schedules SET ' . implode(', ', $sets) . ' WHERE id = :id AND user_id = :user_id';
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * @return ?array<string, mixed>
     */
    public function findByIlmuUid(int $userId, string $uid): ?array
    {
        $like = '%[ILMU:' . $uid . ']%';
        $stmt = $this->pdo->prepare(
            'SELECT * FROM schedules WHERE user_id = :user_id AND description LIKE :uid LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId, 'uid' => $like]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function cancel(int $id, int $userId): bool
    {
        return $this->update($id, $userId, ['status' => 'cancelled']);
    }

    public function markCompleted(int $id, int $userId): bool
    {
        return $this->update($id, $userId, ['status' => 'completed']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findByCategory(int $userId, string $category, string $fromDate, int $limit = 30): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM schedules
             WHERE user_id = :user_id
               AND group_chat_id IS NULL
               AND category = :category
               AND event_date >= :from_date
               AND status = 'active'
             ORDER BY event_date ASC, start_time ASC
             LIMIT :lim"
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':category', $category);
        $stmt->bindValue(':from_date', $fromDate);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findByCategoryAndDate(int $userId, string $category, string $date): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM schedules
             WHERE user_id = :user_id
               AND category = :category
               AND event_date = :event_date
               AND status = 'active'
             ORDER BY start_time ASC"
        );
        $stmt->execute([
            'user_id' => $userId,
            'category' => $category,
            'event_date' => $date,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findByCategoryAndDateRange(int $userId, string $category, string $startDate, string $endDate): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM schedules
             WHERE user_id = :user_id
               AND category = :category
               AND event_date BETWEEN :start_date AND :end_date
               AND status = 'active'
             ORDER BY event_date ASC, start_time ASC"
        );
        $stmt->execute([
            'user_id' => $userId,
            'category' => $category,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findPendingSync(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM schedules
             WHERE user_id = :user_id
               AND group_chat_id IS NULL
               AND category != 'class'
               AND status = 'active'
               AND sync_status IN ('local_only', 'pending_sync', 'sync_failed')
             ORDER BY event_date ASC, start_time ASC"
        );
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Cancel class schedules from previous 6-month semesters (Jan-Jun vs Jul-Dec)
     * and remove their unsent reminders.
     */
    public function purgeExpiredSemesterClasses(string $currentDate): int
    {
        $dt = new \DateTimeImmutable($currentDate);
        $year = $dt->format('Y');
        $month = (int) $dt->format('n');
        $semesterStart = $month <= 6 ? "{$year}-01-01" : "{$year}-07-01";

        $stmt = $this->pdo->prepare(
            "UPDATE schedules
             SET status = 'cancelled', updated_at = NOW()
             WHERE category = 'class' AND status = 'active' AND event_date < :semester_start"
        );
        $stmt->execute(['semester_start' => $semesterStart]);
        $affected = $stmt->rowCount();

        if ($affected > 0) {
            $this->pdo->exec(
                "DELETE r FROM reminders r
                 INNER JOIN schedules s ON s.id = r.schedule_id
                 WHERE s.category = 'class' AND s.status = 'cancelled' AND r.is_sent = 0"
            );
        }

        return $affected;
    }
}
