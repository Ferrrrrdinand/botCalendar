<?php

declare(strict_types=1);

namespace App\NLP;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Rule-Based parser for OCR text extracted from class schedule (jadwal kuliah / KRS) photos.
 * Extracts multiple weekly class entries without any external AI/LLM API.
 */
final class ClassScheduleImageParser
{
    private const WEEKDAYS = [
        'senin' => 'Monday',
        'selasa' => 'Tuesday',
        'rabu' => 'Wednesday',
        'kamis' => 'Thursday',
        'jumat' => 'Friday',
        "jum'at" => 'Friday',
        'sabtu' => 'Saturday',
        'minggu' => 'Sunday',
        'monday' => 'Monday',
        'tuesday' => 'Tuesday',
        'wednesday' => 'Wednesday',
        'thursday' => 'Thursday',
        'friday' => 'Friday',
        'saturday' => 'Saturday',
    ];

    private DateTimeZone $timezone;

    public function __construct(string $timezone = 'Asia/Jakarta')
    {
        $this->timezone = new DateTimeZone($timezone);
    }

    /**
     * Parse raw OCR text into a list of class schedule entries.
     *
     * @return list<array{
     *   day_name: string,
     *   event_date: string,
     *   start_time: string,
     *   end_time: string,
     *   duration_minutes: int,
     *   title: string,
     *   location: ?string
     * }>
     */
    public function parse(string $ocrText, ?DateTimeImmutable $reference = null): array
    {
        $now = $reference ?? new DateTimeImmutable('now', $this->timezone);
        $lines = preg_split('/\r\n|\r|\n/', $ocrText) ?: [];

        $results = [];
        $currentDayKey = null;
        $pendingTime = null;
        $pendingTitle = null;

        $weekdayRegex = implode('|', array_keys(self::WEEKDAYS));

        foreach ($lines as $rawLine) {
            $line = trim((string) preg_replace('/\s+/u', ' ', $rawLine));
            if ($line === '' || mb_strlen($line) < 3) {
                continue;
            }

            // Skip common table header lines
            if (preg_match('/^(hari|waktu|jam|mata\s*kuliah|matkul|ruang|ruangan|sks|dosen|no\.?)$/iu', $line)) {
                continue;
            }

            // Detect weekday on this line
            $lineDay = null;
            if (preg_match('/\b(' . $weekdayRegex . ')\b/iu', $line, $dm)) {
                $lineDay = mb_strtolower($dm[1]);
                $currentDayKey = $lineDay;
            }

            // Normalize time dots (08.00 -> 08:00)
            $normLine = (string) preg_replace('/(?<!\d)(\d{1,2})\.(\d{2})(?!\d)/u', '$1:$2', $line);

            // Detect time range on this line: e.g. 08:00 - 10:30 or 08:00 s/d 10:30
            $timeRange = $this->extractTimeRange($normLine);

            // Case A: Line has BOTH time range and course name (e.g. "Senin 08:00 - 10:30 Kecerdasan Buatan R. B201")
            if ($timeRange !== null) {
                $cleaned = $this->stripDayAndTime($line, $lineDay, $timeRange['matched']);
                if ($cleaned !== '') {
                    [$title, $location] = $this->splitTitleAndLocation($cleaned);
                    if ($title !== '' && $currentDayKey !== null) {
                        $results[] = $this->buildEntry($currentDayKey, $timeRange, $title, $location, $now);
                        $pendingTime = null;
                        $pendingTitle = null;
                        continue;
                    }
                }
                // Time range only on this line -> wait for next line(s)
                $pendingTime = $timeRange;
                continue;
            }

            // Case B: Line is purely a weekday header (e.g. "SENIN")
            if ($lineDay !== null && $this->stripDayAndTime($line, $lineDay, '') === '') {
                $pendingTime = null;
                $pendingTitle = null;
                continue;
            }

            // Case C: Multi-line block where time was on previous line
            if ($pendingTime !== null && $currentDayKey !== null) {
                if ($pendingTitle === null) {
                    [$title, $location] = $this->splitTitleAndLocation($line);
                    if ($location !== null) {
                        $results[] = $this->buildEntry($currentDayKey, $pendingTime, $title, $location, $now);
                        $pendingTime = null;
                        $pendingTitle = null;
                    } else {
                        $pendingTitle = $title;
                    }
                    continue;
                }

                // Check if this line is a room/location for pendingTitle
                $loc = $this->extractStandaloneLocation($line);
                if ($loc !== null) {
                    $results[] = $this->buildEntry($currentDayKey, $pendingTime, $pendingTitle, $loc, $now);
                    $pendingTime = null;
                    $pendingTitle = null;
                    continue;
                }

                // Otherwise flush pendingTitle with null location
                $results[] = $this->buildEntry($currentDayKey, $pendingTime, $pendingTitle, null, $now);
                $pendingTime = null;
                $pendingTitle = null;
            }
        }

        // Flush any remaining pending block
        if ($pendingTime !== null && $pendingTitle !== null && $currentDayKey !== null) {
            $results[] = $this->buildEntry($currentDayKey, $pendingTime, $pendingTitle, null, $now);
        }

        return $results;
    }

    /**
     * @return ?array{start_time: string, end_time: string, duration_minutes: int, matched: string}
     */
    private function extractTimeRange(string $line): ?array
    {
        if (preg_match('/\b(\d{1,2}):(\d{2})\s*(?:-|–|—|sampai|s\/d|to)\s*(\d{1,2}):(\d{2})\b/iu', $line, $m)) {
            $sh = (int) $m[1];
            $sm = (int) $m[2];
            $eh = (int) $m[3];
            $em = (int) $m[4];

            if ($sh > 23 || $sm > 59 || $eh > 23 || $em > 59) {
                return null;
            }

            $dur = ($eh * 60 + $em) - ($sh * 60 + $sm);
            if ($dur <= 0) {
                $dur = 90;
            }

            return [
                'start_time' => sprintf('%02d:%02d:00', $sh, $sm),
                'end_time' => sprintf('%02d:%02d:00', $eh, $em),
                'duration_minutes' => $dur,
                'matched' => $m[0],
            ];
        }

        return null;
    }

    private function stripDayAndTime(string $line, ?string $day, string $matchedTime): string
    {
        $text = $line;
        if ($day !== null) {
            $text = (string) preg_replace('/\b' . preg_quote($day, '/') . '\b/iu', '', $text);
        }
        if ($matchedTime !== '') {
            $text = (string) preg_replace('/\b\d{1,2}[:\.]\d{2}\s*(?:-|–|—|sampai|s\/d|to)\s*\d{1,2}[:\.]\d{2}\b/iu', '', $text);
        }
        // Clean table separators | , - and leading row numbers
        $text = (string) preg_replace('/\|/', ' ', $text);
        $text = (string) preg_replace('/^\s*\d{1,2}[\.\)]\s*/u', '', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text), " \t\n\r\0\x0B,-:|");
        return $text;
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function splitTitleAndLocation(string $text): array
    {
        if (preg_match('/\b((?:ruang|ruangan|r\.|lab|gedung|gd\.|kelas)\s*[A-Za-z0-9\.\-\/ ]+)$/iu', $text, $m)) {
            $loc = trim($m[1], " \t\n\r\0\x0B,-|");
            $title = trim(substr($text, 0, -strlen($m[0])), " \t\n\r\0\x0B,-|");
            if ($title !== '') {
                return [$title, $loc];
            }
        }
        return [trim($text, " \t\n\r\0\x0B,-|"), null];
    }

    private function extractStandaloneLocation(string $line): ?string
    {
        if (preg_match('/^(?:ruang|ruangan|r\.|lab|gedung|gd\.|kelas)\s*[A-Za-z0-9\.\-\/ ]+$/iu', $line)) {
            return trim($line);
        }
        return null;
    }

    /**
     * @param array{start_time: string, end_time: string, duration_minutes: int} $timeRange
     * @return array{
     *   day_name: string,
     *   event_date: string,
     *   start_time: string,
     *   end_time: string,
     *   duration_minutes: int,
     *   title: string,
     *   location: ?string
     * }
     */
    private function buildEntry(
        string $dayKey,
        array $timeRange,
        string $title,
        ?string $location,
        DateTimeImmutable $now
    ): array {
        $engDay = self::WEEKDAYS[$dayKey] ?? 'Monday';
        $dt = ($now->format('l') === $engDay) ? $now : $now->modify("next {$engDay}");

        return [
            'day_name' => ucfirst($dayKey),
            'event_date' => $dt->format('Y-m-d'),
            'start_time' => $timeRange['start_time'],
            'end_time' => $timeRange['end_time'],
            'duration_minutes' => $timeRange['duration_minutes'],
            'title' => $title,
            'location' => $location,
        ];
    }
}
