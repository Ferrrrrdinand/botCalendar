<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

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
