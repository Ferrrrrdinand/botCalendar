<?php

declare(strict_types=1);

namespace App\NLP;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Component D: Indonesian Date Parser.
 *
 * Recognizes:
 * - Hari ini, Besok, Lusa, Kemarin
 * - Minggu depan, Senin depan (and other weekdays)
 * - Akhir pekan, Awal bulan, Akhir bulan
 * - Tanggal 15 Desember, 15 Des 2026, tgl 15, DD/MM/YYYY, YYYY-MM-DD
 * - 3 hari lagi, 2 minggu lagi, 1 bulan lagi
 */
final class DateParser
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
        'ahad' => 'Sunday',
    ];

    private const MONTHS = [
        'januari' => 1, 'jan' => 1,
        'februari' => 2, 'feb' => 2, 'pebruari' => 2,
        'maret' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5,
        'juni' => 6, 'jun' => 6,
        'juli' => 7, 'jul' => 7,
        'agustus' => 8, 'agu' => 8, 'agt' => 8, 'aug' => 8,
        'september' => 9, 'sep' => 9, 'sept' => 9,
        'oktober' => 10, 'okt' => 10, 'oct' => 10,
        'november' => 11, 'nov' => 11, 'nopember' => 11,
        'desember' => 12, 'des' => 12, 'dec' => 12,
    ];

    private DateTimeZone $timezone;

    public function __construct(string $timezone = 'Asia/Jakarta')
    {
        $this->timezone = new DateTimeZone($timezone);
    }

    /**
     * @return array{
     *   date: ?string,
     *   end_date: ?string,
     *   is_range: bool,
     *   matched_text: ?string
     * }
     */
    public function parse(string $normalizedText, ?DateTimeImmutable $reference = null): array
    {
        $now = $reference ?? new DateTimeImmutable('now', $this->timezone);
        $text = mb_strtolower($normalizedText);

        // 1. Explicit ISO date: YYYY-MM-DD
        if (preg_match('/\b(\d{4})-(\d{1,2})-(\d{1,2})\b/u', $text, $m)) {
            $dt = $this->safeDate((int) $m[1], (int) $m[2], (int) $m[3]);
            if ($dt !== null) {
                return $this->single($dt, $m[0]);
            }
        }

        // 2. Explicit DD/MM/YYYY or DD-MM-YYYY
        if (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})\b/u', $text, $m)) {
            $year = (int) $m[3];
            if ($year < 100) {
                $year += 2000;
            }
            $dt = $this->safeDate($year, (int) $m[2], (int) $m[1]);
            if ($dt !== null) {
                return $this->single($dt, $m[0]);
            }
        }

        // 3. Relative: "3 hari lagi", "2 minggu lagi", "1 bulan lagi"
        if (preg_match('/\b(\d+)\s+(hari|minggu|bulan)\s+(lagi|kedepan|ke depan|mendatang)\b/u', $text, $m)) {
            $amount = (int) $m[1];
            $unit = match ($m[2]) {
                'hari' => 'days',
                'minggu' => 'weeks',
                'bulan' => 'months',
            };
            $dt = $now->modify("+{$amount} {$unit}");
            return $this->single($dt, $m[0]);
        }

        // 4. "tanggal 15 desember 2026" / "15 desember"
        $monthPattern = implode('|', array_keys(self::MONTHS));
        if (preg_match('/\b(?:tanggal|tgl)?\s*(\d{1,2})\s+(' . $monthPattern . ')(?:\s+(\d{4}))?\b/u', $text, $m)) {
            $day = (int) $m[1];
            $month = self::MONTHS[$m[2]];
            $year = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : (int) $now->format('Y');

            $dt = $this->safeDate($year, $month, $day);
            if ($dt !== null) {
                // If no year specified and date already passed this year, assume next year
                if (empty($m[3]) && $dt->format('Y-m-d') < $now->format('Y-m-d')) {
                    $nextYear = $this->safeDate($year + 1, $month, $day);
                    if ($nextYear !== null) {
                        $dt = $nextYear;
                    }
                }
                return $this->single($dt, trim($m[0]));
            }
        }

        // 5. "senin depan", "rabu depan", etc. (must check BEFORE generic "minggu depan")
        $weekdayPattern = implode('|', array_keys(self::WEEKDAYS));
        if (preg_match('/\b(' . $weekdayPattern . ')\s+depan\b/u', $text, $m)) {
            if ($m[1] === 'minggu') {
                // "minggu depan" means next week (Monday - Sunday) unless "hari minggu depan"
                if (!preg_match('/\bhari\s+minggu\s+depan\b/u', $text)) {
                    $mondayNextWeek = $now->modify('monday next week');
                    $sundayNextWeek = $mondayNextWeek->modify('+6 days');
                    return [
                        'date' => $mondayNextWeek->format('Y-m-d'),
                        'end_date' => $sundayNextWeek->format('Y-m-d'),
                        'is_range' => true,
                        'matched_text' => $m[0],
                    ];
                }
            }
            $engDay = self::WEEKDAYS[$m[1]];
            $dt = $now->modify('monday next week')->modify("this {$engDay}");
            if ($engDay === 'Monday') {
                $dt = $now->modify('monday next week');
            }
            return $this->single($dt, $m[0]);
        }

        // 6. "minggu ini"
        if (preg_match('/\bminggu\s+ini\b/u', $text, $m)) {
            $monday = $now->modify('monday this week');
            $sunday = $monday->modify('+6 days');
            return [
                'date' => $monday->format('Y-m-d'),
                'end_date' => $sunday->format('Y-m-d'),
                'is_range' => true,
                'matched_text' => $m[0],
            ];
        }

        // 7. "akhir pekan" / "weekend"
        if (preg_match('/\bakhir\s+pekan\b/u', $text, $m)) {
            $saturday = $now->format('N') >= 6 ? $now->modify('saturday this week') : $now->modify('next saturday');
            $sunday = $saturday->modify('+1 day');
            return [
                'date' => $saturday->format('Y-m-d'),
                'end_date' => $sunday->format('Y-m-d'),
                'is_range' => true,
                'matched_text' => $m[0],
            ];
        }

        // 8. "awal bulan" / "akhir bulan"
        if (preg_match('/\bawal\s+bulan(?:\s+depan)?\b/u', $text, $m)) {
            $base = str_contains($m[0], 'depan') ? $now->modify('first day of next month') : $now->modify('first day of this month');
            return $this->single($base, $m[0]);
        }

        if (preg_match('/\bakhir\s+bulan(?:\s+depan)?\b/u', $text, $m)) {
            $base = str_contains($m[0], 'depan') ? $now->modify('last day of next month') : $now->modify('last day of this month');
            return $this->single($base, $m[0]);
        }

        // 9. Simple keywords: hari ini, besok, lusa, kemarin
        if (preg_match('/\bhari\s+ini\b/u', $text, $m)) {
            return $this->single($now, $m[0]);
        }
        if (preg_match('/\bbesok\b/u', $text, $m)) {
            return $this->single($now->modify('+1 day'), $m[0]);
        }
        if (preg_match('/\blusa\b/u', $text, $m)) {
            return $this->single($now->modify('+2 days'), $m[0]);
        }
        if (preg_match('/\bkemarin\b/u', $text, $m)) {
            return $this->single($now->modify('-1 day'), $m[0]);
        }

        // 10. "tanggal 15" / "tgl 15"
        if (preg_match('/\b(?:tanggal|tgl)\s+(\d{1,2})\b/u', $text, $m)) {
            $day = (int) $m[1];
            $year = (int) $now->format('Y');
            $month = (int) $now->format('m');
            $dt = $this->safeDate($year, $month, $day);
            if ($dt !== null) {
                if ($dt->format('Y-m-d') < $now->format('Y-m-d')) {
                    $nextMonth = $now->modify('first day of next month');
                    $dtNext = $this->safeDate((int) $nextMonth->format('Y'), (int) $nextMonth->format('m'), $day);
                    if ($dtNext !== null) {
                        $dt = $dtNext;
                    }
                }
                return $this->single($dt, $m[0]);
            }
        }

        // 11. Standalone weekday: "hari senin", "senin", "sabtu"
        if (preg_match('/\b(?:hari\s+)?(' . $weekdayPattern . ')\b/u', $text, $m)) {
            $engDay = self::WEEKDAYS[$m[1]];
            $todayName = $now->format('l');
            $dt = ($todayName === $engDay) ? $now : $now->modify("next {$engDay}");
            return $this->single($dt, $m[0]);
        }

        return [
            'date' => null,
            'end_date' => null,
            'is_range' => false,
            'matched_text' => null,
        ];
    }

    /**
     * @return array{date: string, end_date: null, is_range: false, matched_text: string}
     */
    private function single(DateTimeImmutable $dt, string $matched): array
    {
        return [
            'date' => $dt->format('Y-m-d'),
            'end_date' => null,
            'is_range' => false,
            'matched_text' => $matched,
        ];
    }

    private function safeDate(int $year, int $month, int $day): ?DateTimeImmutable
    {
        if (!checkdate($month, $day, $year)) {
            return null;
        }
        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day), $this->timezone);
    }
}
