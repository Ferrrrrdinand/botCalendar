<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class ReminderRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(int $scheduleId, int $userId, string $remindAt): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reminders (schedule_id, user_id, remind_at, is_sent)
             VALUES (:schedule_id, :user_id, :remind_at, 0)'
        );
        $stmt->execute([
            'schedule_id' => $scheduleId,
            'user_id' => $userId,
            'remind_at' => $remindAt,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function replaceForSchedule(int $scheduleId, int $userId, string $remindAt): void
    {
        $del = $this->pdo->prepare('DELETE FROM reminders WHERE schedule_id = :schedule_id AND is_sent = 0');
        $del->execute(['schedule_id' => $scheduleId]);
        $this->create($scheduleId, $userId, $remindAt);
    }

    /**
     * @param list<string> $remindAtList
     */
    public function replaceMultipleForSchedule(int $scheduleId, int $userId, array $remindAtList): void
    {
        $del = $this->pdo->prepare('DELETE FROM reminders WHERE schedule_id = :schedule_id AND is_sent = 0');
        $del->execute(['schedule_id' => $scheduleId]);
        foreach (array_unique($remindAtList) as $remindAt) {
            $this->create($scheduleId, $userId, $remindAt);
        }
    }

    public function deleteForSchedule(int $scheduleId): void
    {
        $del = $this->pdo->prepare('DELETE FROM reminders WHERE schedule_id = :schedule_id');
        $del->execute(['schedule_id' => $scheduleId]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findDueReminders(string $currentDateTime, int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT r.id AS reminder_id, r.remind_at,
                    s.id AS schedule_id, s.title, s.event_date, s.start_time, s.end_time, s.location, s.description,
                    u.id AS user_id, u.chat_id, u.whatsapp_phone, u.line_user_id, u.first_name
             FROM reminders r
             INNER JOIN schedules s ON s.id = r.schedule_id
             INNER JOIN users u ON u.id = r.user_id
             WHERE r.is_sent = 0
               AND r.remind_at <= :now
               AND s.status = 'active'
             ORDER BY r.remind_at ASC
             LIMIT :lim"
        );
        $stmt->bindValue(':now', $currentDateTime);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function markSent(int $reminderId, string $sentAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE reminders SET is_sent = 1, sent_at = :sent_at WHERE id = :id'
        );
        $stmt->execute(['sent_at' => $sentAt, 'id' => $reminderId]);
    }
}
