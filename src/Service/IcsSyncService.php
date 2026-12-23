<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\ReminderRepository;
use App\Repository\ScheduleRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Parses Moodle / ILMU2 iCalendar (.ics) export URLs into task deadlines.
 */
final class IcsSyncService
{
    private DateTimeZone $timezone;

    public function __construct(string $timezone = 'Asia/Jakarta')
    {
        $this->timezone = new DateTimeZone($timezone);
    }

    /**
     * @return list<array{
     *   uid: string,
     *   title: string,
     *   description: ?string,
     *   event_date: string,
     *   start_time: string,
     *   end_time: string
     * }>
     */
    public function fetchEvents(string $icsUrl): array
    {
        if (!filter_var($icsUrl, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('URL kalender .ics ILMU2 tidak valid.');
        }

        $ch = curl_init($icsUrl);
        if ($ch === false) {
            throw new RuntimeException('Gagal menginisialisasi cURL.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT => 'FernovaSecretary/1.0',
        ]);

        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $code >= 400) {
            throw new RuntimeException("Gagal mengambil kalender ILMU2 (HTTP {$code}): " . ($err ?: 'akses ditolak'));
        }

        return $this->parseIcs($raw);
    }

    /**
     * @return list<array{
     *   uid: string,
     *   title: string,
     *   description: ?string,
     *   event_date: string,
     *   start_time: string,
     *   end_time: string
     * }>
     */
    public function parseIcs(string $rawIcs): array
    {
        // Unfold RFC 5545 folded lines
        $unfolded = (string) preg_replace("/\r?\n[ \t]/", '', $rawIcs);
        $lines = preg_split("/\r\n|\r|\n/", $unfolded) ?: [];

        $events = [];
        $current = null;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === 'BEGIN:VEVENT') {
                $current = [];
                continue;
            }
            if ($line === 'END:VEVENT') {
                if ($current !== null && !empty($current['SUMMARY']) && !empty($current['DTSTART'])) {
                    $dtStart = $this->parseIcsDate((string) $current['DTSTART']);
                    if ($dtStart !== null) {
                        $dtEnd = !empty($current['DTEND']) ? ($this->parseIcsDate((string) $current['DTEND']) ?? $dtStart) : $dtStart;
                        $uid = (string) ($current['UID'] ?? md5($current['SUMMARY'] . $current['DTSTART']));
                        $desc = !empty($current['DESCRIPTION'])
                            ? trim(str_replace(['\\n', '\\,'], ["\n", ','], (string) $current['DESCRIPTION']))
                            : null;

                        $events[] = [
                            'uid' => $uid,
                            'title' => trim(str_replace(['\\n', '\\,'], [' ', ','], (string) $current['SUMMARY'])),
                            'description' => $desc,
                            'event_date' => $dtStart->format('Y-m-d'),
                            'start_time' => $dtStart->format('H:i:s'),
                            'end_time' => $dtEnd->format('H:i:s'),
                        ];
                    }
                }
                $current = null;
                continue;
            }

            if ($current !== null && str_contains($line, ':')) {
                [$keyPart, $val] = explode(':', $line, 2);
                $key = strtoupper(explode(';', $keyPart)[0]);
                $current[$key] = $val;
            }
        }

        return $events;
    }

    /**
     * Sync ILMU2 (.ics) tasks for all configured users, update changed deadlines,
     * and send Telegram notifications whenever tasks are added or updated.
     *
     * @return array{imported: int, updated: int, notified: int}
     */
    public function syncAllUsers(PDO $pdo, TelegramClient $telegram, ?DateTimeImmutable $reference = null, ?LineClient $line = null): array
    {
        $now = $reference ?? new DateTimeImmutable('now', $this->timezone);
        $today = $now->format('Y-m-d');
        $scheduleRepo = new ScheduleRepository($pdo);
        $reminderRepo = new ReminderRepository($pdo);

        $imported = 0;
        $updated = 0;
        $notified = 0;

        $ilmuUsers = $pdo->query("SELECT * FROM users WHERE ilmu_ics_url IS NOT NULL AND ilmu_ics_url != ''")->fetchAll();
        foreach ($ilmuUsers as $iu) {
            $uid = (int) $iu['id'];
            try {
                $events = $this->fetchEvents((string) $iu['ilmu_ics_url']);
                $newTasks = [];
                $updatedTasks = [];

                foreach ($events as $ev) {
                    $existing = $scheduleRepo->findByIlmuUid($uid, $ev['uid']);
                    $evStart = new DateTimeImmutable("{$ev['event_date']} {$ev['start_time']}", $this->timezone);
                    $remTimes = [];
                    foreach (['-1 day', '-5 hours'] as $off) {
                        $rat = $evStart->modify($off);
                        if ($rat > $now) {
                            $remTimes[] = $rat->format('Y-m-d H:i:s');
                        }
                    }

                    if ($existing === null) {
                        if ($ev['event_date'] < $today) {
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
                        foreach ($remTimes as $rt) {
                            $reminderRepo->create($sid, $uid, $rt);
                        }
                        $imported++;
                        $newTasks[] = '• <b>' . htmlspecialchars($ev['title']) . "</b>\n   ⏰ Deadline: <code>{$ev['event_date']} " . substr($ev['start_time'], 0, 5) . ' WIB</code>';
                        continue;
                    }

                    if (($existing['status'] ?? 'active') === 'cancelled') {
                        continue;
                    }

                    $titleChanged = (string) $existing['title'] !== $ev['title'];
                    $dateChanged = (string) $existing['event_date'] !== $ev['event_date'];
                    $timeChanged = substr((string) $existing['start_time'], 0, 5) !== substr($ev['start_time'], 0, 5);

                    if ($titleChanged || $dateChanged || $timeChanged) {
                        $scheduleRepo->update((int) $existing['id'], $uid, [
                            'title' => $ev['title'],
                            'event_date' => $ev['event_date'],
                            'start_time' => $ev['start_time'],
                            'end_time' => $ev['end_time'],
                            'sync_status' => !empty($iu['google_connected']) ? 'pending_sync' : 'local_only',
                        ]);
                        $reminderRepo->replaceMultipleForSchedule((int) $existing['id'], $uid, $remTimes);
                        $updated++;
                        $oldDeadline = $existing['event_date'] . ' ' . substr((string) $existing['start_time'], 0, 5);
                        $newDeadline = $ev['event_date'] . ' ' . substr($ev['start_time'], 0, 5);
                        $updatedTasks[] = '• <b>' . htmlspecialchars($ev['title']) . "</b>\n   🔄 <code>{$oldDeadline}</code> ➜ <code>{$newDeadline} WIB</code>";
                    }
                }

                if (($newTasks !== [] || $updatedTasks !== []) && (!empty($iu['chat_id']) || !empty($iu['line_user_id']))) {
                    $parts = [];
                    if ($newTasks !== []) {
                        $parts[] = "🆕 <b>Tugas Baru (" . count($newTasks) . "):</b>\n" . implode("\n", $newTasks);
                    }
                    if ($updatedTasks !== []) {
                        $parts[] = "✏️ <b>Tugas Diperbarui (" . count($updatedTasks) . "):</b>\n" . implode("\n", $updatedTasks);
                    }
                    $msg = ResponseFormatter::card(
                        '🎓 <b>Update Tugas dari ILMU2!</b>',
                        implode("\n\n", $parts),
                        'Pengingat otomatis diset H-1 hari & H-5 jam sebelum deadline'
                    );
                    if (!empty($iu['chat_id'])) {
                        $telegram->sendMessage(
                            (int) $iu['chat_id'],
                            $msg,
                            'HTML',
                            TelegramKeyboard::tasksInlineKeyboard($scheduleRepo->findByCategory($uid, 'task', $today, 10))
                        );
                    }
                    if (!empty($iu['line_user_id']) && $line !== null && $line->isConfigured()) {
                        $line->pushText((string) $iu['line_user_id'], $msg);
                    }
                    $notified++;
                }
            } catch (Throwable $e) {
                error_log('[Cron ILMU2 Sync Error] User ' . $uid . ': ' . $e->getMessage());
            }
        }

        return ['imported' => $imported, 'updated' => $updated, 'notified' => $notified];
    }

    private function parseIcsDate(string $val): ?DateTimeImmutable
    {
        $val = trim($val);
        // UTC format: 20261210T165900Z
        if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})Z$/', $val, $m)) {
            $dt = new DateTimeImmutable("{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}", new DateTimeZone('UTC'));
            return $dt->setTimezone($this->timezone);
        }
        // Local format: 20261210T235900
        if (preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})$/', $val, $m)) {
            return new DateTimeImmutable("{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}", $this->timezone);
        }
        // Date only: 20261210
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $val, $m)) {
            return new DateTimeImmutable("{$m[1]}-{$m[2]}-{$m[3]} 23:59:00", $this->timezone);
        }
        return null;
    }
}
