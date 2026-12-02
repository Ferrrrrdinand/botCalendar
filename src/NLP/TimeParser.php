<?php

declare(strict_types=1);

namespace App\NLP;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Component E: Indonesian Time Parser.
 *
 * Recognizes:
 * - Jam 7 pagi, Jam 2 siang, Jam 5 sore, Jam 8 malam
 * - Setengah 8 pagi (07:30), Setengah 9 malam (20:30)
 * - Jam 10.30, Pukul 14:30, 09:00
 * - 30 menit lagi, 2 jam lagi
 * - Time ranges: jam 9 sampai 11, dari 14:00 - 15:30
 * - Durations: selama 2 jam, durasi 45 menit
 */
final class TimeParser
{
    private DateTimeZone $timezone;

    public function __construct(string $timezone = 'Asia/Jakarta')
    {
        $this->timezone = new DateTimeZone($timezone);
    }

    /**
     * @return array{
     *   start_time: ?string,
     *   end_time: ?string,
     *   duration_minutes: ?int,
     *   relative_date: ?string,
     *   matched_texts: list<string>
     * }
     */
    public function parse(string $normalizedText, ?DateTimeImmutable $reference = null): array
    {
        $now = $reference ?? new DateTimeImmutable('now', $this->timezone);
        $text = mb_strtolower($normalizedText);

        $startTime = null;
        $endTime = null;
        $durationMinutes = null;
        $relativeDate = null;
        $matched = [];

        // 0. Full day expressions: "satu hari penuh", "seharian", "sehari penuh", "full day", "24 jam"
        if (preg_match('/\b(satu\s+hari\s+penuh|sehari\s+penuh|seharian|full\s*day|24\s*jam)\b/u', $text, $m)) {
            return [
                'start_time' => '00:00:00',
                'end_time' => '23:59:00',
                'duration_minutes' => 1439,
                'relative_date' => null,
                'matched_texts' => [$m[0]],
            ];
        }

        // 1. Relative time: "30 menit lagi", "2 jam lagi"
        if (preg_match('/\b(\d+)\s+(menit|jam)\s+(lagi|kedepan|ke depan)\b/u', $text, $m)) {
            $amount = (int) $m[1];
            $unit = $m[2] === 'menit' ? 'minutes' : 'hours';
            $target = $now->modify("+{$amount} {$unit}");
            $startTime = $target->format('H:i:s');
            $relativeDate = $target->format('Y-m-d');
            $matched[] = $m[0];
        }

        // 2. Time range: "(jam)? 9 (pagi)? sampai (jam)? 11 (siang)?" or "14:00 - 15:30"
        $timeAtom = '(?:setengah\s+\d{1,2}|\d{1,2}(?::\d{2})?)(?:\s*(?:pagi|siang|sore|malam))?';
        if ($startTime === null && preg_match(
            '/\b(?:dari\s+)?(?:jam\s+)?(' . $timeAtom . ')\s*(?:-|sampai|hingga|ke)\s*(?:jam\s+)?(' . $timeAtom . ')\b/u',
            $text,
            $m
        )) {
            $parsedStart = $this->parseSingleTime($m[1]);
            $parsedEnd = $this->parseSingleTime($m[2]);

            if ($parsedStart !== null && $parsedEnd !== null) {
                // If end hour < start hour and no period was given on end, adjust +12h if sensible
                [$sh, $sm] = array_map('intval', explode(':', $parsedStart));
                [$eh, $em] = array_map('intval', explode(':', $parsedEnd));
                if ($eh < $sh && !preg_match('/pagi|siang|sore|malam/u', $m[2]) && ($eh + 12) <= 23) {
                    $eh += 12;
                    $parsedEnd = sprintf('%02d:%02d:00', $eh, $em);
                }

                $startTime = $parsedStart;
                $endTime = $parsedEnd;
                $diff = (($eh * 60 + $em) - ($sh * 60 + $sm));
                if ($diff > 0) {
                    $durationMinutes = $diff;
                }
                $matched[] = $m[0];
            }
        }

        // 3. Single "setengah X (pagi|siang|sore|malam)"
        if ($startTime === null && preg_match('/\b(?:jam\s+)?setengah\s+(\d{1,2})(?:\s+(pagi|siang|sore|malam))?\b/u', $text, $m)) {
            $parsed = $this->parseSingleTime($m[0]);
            if ($parsed !== null) {
                $startTime = $parsed;
                $matched[] = $m[0];
            }
        }

        // 4. Single "jam X(:YY)? (pagi|siang|sore|malam)?" or standalone "HH:MM"
        if ($startTime === null && preg_match('/\b(?:jam\s+(\d{1,2})(?::(\d{2}))?(?:\s+(pagi|siang|sore|malam))?|(\d{1,2}):(\d{2})(?:\s+(pagi|siang|sore|malam))?)\b/u', $text, $m)) {
            $parsed = $this->parseSingleTime($m[0]);
            if ($parsed !== null) {
                $startTime = $parsed;
                $matched[] = $m[0];
            }
        }

        // 5. Explicit duration: "selama 2 jam", "durasi 90 menit", "1 jam 30 menit"
        if (preg_match('/\b(?:selama|durasi)?\s*(\d+)\s*jam(?:\s*(\d+)\s*menit)?\b/u', $text, $m)) {
            // Avoid matching "2 jam lagi" which was already handled as relative start time
            if (!preg_match('/\b' . preg_quote($m[0], '/') . '\s+(lagi|kedepan|ke depan)\b/u', $text)) {
                $mins = ((int) $m[1]) * 60 + (isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0);
                if ($mins > 0 && $mins <= 1440) {
                    $durationMinutes = $mins;
                    $matched[] = trim($m[0]);
                }
            }
        } elseif (preg_match('/\b(?:selama|durasi)?\s*(\d+)\s*menit\b/u', $text, $m)) {
            if (!preg_match('/\b' . preg_quote($m[0], '/') . '\s+(lagi|kedepan|ke depan|sebelum|sebelumnya)\b/u', $text)) {
                $mins = (int) $m[1];
                if ($mins > 0 && $mins <= 1440) {
                    $durationMinutes = $mins;
                    $matched[] = trim($m[0]);
                }
            }
        }

        // Compute end_time if start_time and duration are known
        if ($startTime !== null && $endTime === null && $durationMinutes !== null) {
            $startDt = DateTimeImmutable::createFromFormat('H:i:s', $startTime, $this->timezone);
            if ($startDt !== false) {
                $endTime = $startDt->modify("+{$durationMinutes} minutes")->format('H:i:s');
            }
        }

        return [
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration_minutes' => $durationMinutes,
            'relative_date' => $relativeDate,
            'matched_texts' => $matched,
        ];
    }

    private function parseSingleTime(string $expr): ?string
    {
        $expr = trim(mb_strtolower($expr));

        // Handle "setengah X" -> (X - 1):30
        if (preg_match('/\bsetengah\s+(\d{1,2})(?:\s+(pagi|siang|sore|malam))?\b/u', $expr, $m)) {
            $hour = (int) $m[1];
            $period = $m[2] ?? null;

            $hour = $this->applyPeriod($hour, $period);
            $hour = ($hour === 0) ? 23 : ($hour - 1);

            if ($hour < 0 || $hour > 23) {
                return null;
            }
            return sprintf('%02d:30:00', $hour);
        }

        // Handle "jam HH(:MM)? (period)?" or "HH:MM (period)?"
        if (preg_match('/(?:jam\s+)?(\d{1,2})(?::(\d{2}))?(?:\s+(pagi|siang|sore|malam))?/u', $expr, $m)) {
            $hour = (int) $m[1];
            $minute = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0;
            $period = $m[3] ?? null;

            $hour = $this->applyPeriod($hour, $period);

            if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
                return null;
            }
            return sprintf('%02d:%02d:00', $hour, $minute);
        }

        return null;
    }

    private function applyPeriod(int $hour, ?string $period): int
    {
        if ($period === null) {
            return $hour;
        }

        return match ($period) {
            'pagi' => $hour === 12 ? 0 : $hour,
            'siang' => ($hour >= 1 && $hour <= 6) ? $hour + 12 : $hour,
            'sore' => ($hour >= 1 && $hour <= 11) ? $hour + 12 : $hour,
            'malam' => $hour === 12 ? 0 : (($hour >= 1 && $hour <= 11) ? $hour + 12 : $hour),
            default => $hour,
        };
    }
}
