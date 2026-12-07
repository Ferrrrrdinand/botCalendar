<?php

declare(strict_types=1);

namespace App\NLP;

use DateTimeImmutable;

/**
 * Component C: Rule-Based Entity Extraction.
 *
 * Extracts:
 * - title (Nama kegiatan, preserved from original text)
 * - event_date (YYYY-MM-DD)
 * - end_date (YYYY-MM-DD, for range queries)
 * - start_time (HH:MM:SS)
 * - end_time (HH:MM:SS)
 * - duration_minutes (int)
 * - location (string)
 * - description (string)
 * - reminder_minutes (int)
 */
final class EntityExtractor
{
    private DateParser $dateParser;
    private TimeParser $timeParser;

    public function __construct(?DateParser $dateParser = null, ?TimeParser $timeParser = null)
    {
        $this->dateParser = $dateParser ?? new DateParser();
        $this->timeParser = $timeParser ?? new TimeParser();
    }

    /**
     * @param array{original: string, cleaned: string, normalized: string, tokens: list<string>} $norm
     * @return array{
     *   title: ?string,
     *   category: 'schedule'|'task'|'class',
     *   is_recurring: bool,
     *   event_date: ?string,
     *   end_date: ?string,
     *   start_time: ?string,
     *   end_time: ?string,
     *   duration_minutes: ?int,
     *   location: ?string,
     *   description: ?string,
     *   reminder_minutes: ?int
     * }
     */
    public function extract(array $norm, string $intent, ?DateTimeImmutable $reference = null): array
    {
        $original = $norm['original'];
        $normalized = $norm['normalized'];

        $dateResult = $this->dateParser->parse($normalized, $reference);
        $timeResult = $this->timeParser->parse($normalized, $reference);

        $eventDate = $dateResult['date'] ?? $timeResult['relative_date'];
        $endDate = $dateResult['end_date'];

        $category = $this->detectCategory($normalized);
        $recurrenceType = $this->detectRecurrenceType($normalized);
        $isRecurring = $recurrenceType !== 'none';

        $reminderMinutes = $this->extractReminderMinutes($normalized);
        $location = $this->extractLocation($original);
        $description = $this->extractDescription($original);
        $title = $this->extractTitle($original, $intent, $dateResult['matched_text'], $timeResult['matched_texts'], $location, $description);

        return [
            'title' => $title,
            'category' => $category,
            'is_recurring' => $isRecurring,
            'recurrence_type' => $recurrenceType,
            'event_date' => $eventDate,
            'end_date' => $endDate,
            'start_time' => $timeResult['start_time'],
            'end_time' => $timeResult['end_time'],
            'duration_minutes' => $timeResult['duration_minutes'],
            'location' => $location,
            'description' => $description,
            'reminder_minutes' => $reminderMinutes,
        ];
    }

    /**
     * @return 'none'|'daily'|'weekly'|'monthly'
     */
    private function detectRecurrenceType(string $normalized): string
    {
        if (preg_match('/\b(setiap\s+hari|tiap\s+hari|harian)\b/u', $normalized)) {
            return 'daily';
        }
        if (preg_match('/\b((?:setiap|tiap)\s+(?:bulan|tanggal\s+\d+|tgl\s+\d+)|bulanan)\b/u', $normalized)) {
            return 'monthly';
        }
        if (preg_match('/\b(setiap|tiap|rutin|mingguan|per\s+minggu)\b/u', $normalized)) {
            return 'weekly';
        }
        return 'none';
    }

    /**
     * @return 'schedule'|'task'|'class'
     */
    private function detectCategory(string $normalized): string
    {
        if (preg_match('/\b(deadline|tugas|pr|laporan|dikumpulkan|kumpul|submit)\b/u', $normalized)) {
            return 'task';
        }
        if (preg_match('/\b(kuliah|kelas|matkul|praktikum|asistensi|lab|skripsi|uts|uas)\b/u', $normalized)) {
            return 'class';
        }
        return 'schedule';
    }

    private function extractReminderMinutes(string $normalized): ?int
    {
        if (preg_match('/\bingatkan\s+(\d+)\s*(menit|jam)\s*(?:sebelum|sebelumnya)?\b/u', $normalized, $m)) {
            $val = (int) $m[1];
            return $m[2] === 'jam' ? $val * 60 : $val;
        }
        if (preg_match('/\b(\d+)\s*(menit|jam)\s+sebelum(?:nya)?\b/u', $normalized, $m)) {
            $val = (int) $m[1];
            return $m[2] === 'jam' ? $val * 60 : $val;
        }
        return null;
    }

    private function extractLocation(string $original): ?string
    {
        // Explicit "lokasi: X" or "tempat: X"
        if (preg_match('/\b(?:lokasi|tempat)\s*:\s*([^,\n]+?)(?=\s+(?:jam|pukul|tgl|tanggal|besok|lusa|hari|catatan|deskripsi|ingatkan)\b|$)/iu', $original, $m)) {
            return trim($m[1]);
        }

        // "via Zoom", "via Google Meet"
        if (preg_match('/\bvia\s+([A-Za-z0-9\s\-]+?)(?=\s+(?:jam|pukul|tgl|tanggal|besok|lusa|hari|selama|ingatkan|catatan|deskripsi)\b|[,\.\n]|$)/iu', $original, $m)) {
            return 'via ' . trim($m[1]);
        }

        // "di <Place>" — avoid matching "di jam 10" or "di hari senin"
        if (preg_match('/\bdi\s+(?!jam\b|pukul\b|pkl\b|hari\b|tanggal\b|tgl\b|minggu\b|bulan\b)([A-Za-z0-9][A-Za-z0-9\s\.\-\/]{1,50}?)(?=\s+(?:jam|pukul|pkl|tgl|tanggal|besok|lusa|hari|selama|durasi|ingatkan|catatan|deskripsi|tentang|membahas)\b|[,\.\n]|$)/iu', $original, $m)) {
            $loc = trim($m[1]);
            if ($loc !== '') {
                return $loc;
            }
        }

        return null;
    }

    private function extractDescription(string $original): ?string
    {
        if (preg_match('/\b(?:deskripsi|catatan|keterangan)\s*:\s*(.+)$/iu', $original, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/\b(?:tentang|membahas)\s+(.+?)(?=\s+(?:di|via|jam|pukul|besok|lusa|ingatkan)\b|$)/iu', $original, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    /**
     * Extract clean activity title while preserving original casing.
     *
     * @param list<string> $timeMatches
     */
    private function extractTitle(
        string $original,
        string $intent,
        ?string $dateMatch,
        array $timeMatches,
        ?string $location,
        ?string $description
    ): ?string {
        $text = $original;

        // Strip leading slash commands & menu button icons
        $text = (string) preg_replace('/^\/\w+\s*/u', '', $text);
        $text = (string) preg_replace('/^[➕📅📆🗓️📝🎓⚠️☁️❓🔍📷]\s*/u', '', trim($text));

        // Strip location & description fragments first
        if ($description !== null) {
            $text = (string) preg_replace('/\b(?:deskripsi|catatan|keterangan)\s*:\s*' . preg_quote($description, '/') . '/iu', '', $text);
            $text = (string) preg_replace('/\b(?:tentang|membahas)\s+' . preg_quote($description, '/') . '/iu', '', $text);
        }
        if ($location !== null) {
            if (str_starts_with(mb_strtolower($location), 'via ')) {
                $text = (string) preg_replace('/\b' . preg_quote($location, '/') . '/iu', '', $text);
            } else {
                $text = (string) preg_replace('/\b(?:lokasi|tempat)\s*:\s*' . preg_quote($location, '/') . '/iu', '', $text);
                $text = (string) preg_replace('/\bdi\s+' . preg_quote($location, '/') . '/iu', '', $text);
            }
        }

        // Strip reminder phrases
        $text = (string) preg_replace('/\b(?:tolong\s+)?(?:ingatkan|reminder|pengingat)\s+(?:saya\s+)?(?:\d+\s*(?:menit|jam)\s*(?:sebelumnya|sebelum)?|untuk)?/iu', '', $text);
        $text = (string) preg_replace('/\b\d+\s*(?:menit|jam)\s+sebelum(?:nya)?\b/iu', '', $text);

        // Strip time expressions (including original dot notation like 10.30 or pkl)
        foreach ($timeMatches as $tm) {
            $pattern = str_replace(':', '[:\.]', preg_quote($tm, '/'));
            $pattern = str_replace('jam', '(?:jam|pukul|pkl\.?|pk\.?)', $pattern);
            $text = (string) preg_replace('/\b' . $pattern . '\b/iu', '', $text);
        }
        $text = (string) preg_replace('/\b(?:dari\s+)?(?:jam|pukul|pkl\.?|pk\.?)\s+(?:setengah\s+)?\d{1,2}(?:[:\.]\d{2})?(?:\s*(?:pagi|siang|sore|malam))?(?:\s*(?:-|sampai|hingga|s\/d)\s*(?:jam|pukul|pkl\.?|pk\.?)?\s*(?:setengah\s+)?\d{1,2}(?:[:\.]\d{2})?(?:\s*(?:pagi|siang|sore|malam))?)?/iu', '', $text);
        $text = (string) preg_replace('/\b\d+\s+(?:menit|jam)\s+(?:lagi|kedepan|ke depan)\b/iu', '', $text);
        $text = (string) preg_replace('/\b(?:selama|durasi)\s+\d+\s*(?:jam|menit)(?:\s*\d+\s*menit)?\b/iu', '', $text);

        // Strip date expressions
        if ($dateMatch !== null) {
            $text = (string) preg_replace('/\b(?:pada\s+)?' . preg_quote($dateMatch, '/') . '\b/iu', '', $text);
        }
        $text = (string) preg_replace('/\b(?:pada\s+)?(?:hari\s+ini|besok|lusa|kemarin|hari\s+berikutnya|esok\s+hari|minggu\s+depan|minggu\s+ini|akhir\s+pekan|awal\s+bulan|akhir\s+bulan)\b/iu', '', $text);
        $text = (string) preg_replace('/\b(?:setiap|tiap|rutin)\s+(?:hari\s+)?(?:senin|selasa|rabu|kamis|jumat|jum\'at|sabtu|minggu)\b/iu', '', $text);
        $text = (string) preg_replace('/\b(?:pada\s+)?(?:hari\s+)?(?:senin|selasa|rabu|kamis|jumat|jum\'at|sabtu|minggu)(?:\s+depan)?\b/iu', '', $text);
        $text = (string) preg_replace('/\b\d+\s+(?:hari|minggu|bulan)\s+(?:lagi|kedepan|ke depan)\b/iu', '', $text);
        $text = (string) preg_replace('/\b(?:setiap|tiap|rutin|harian|bulanan|mingguan|per\s+minggu|dikumpulkan|kumpulkan|deadline)\b/iu', '', $text);

        // Strip leading conversational boilerplate (longest alternatives first!)
        $leadingBoilerplate = match ($intent) {
            IntentDetector::DELETE_SCHEDULE => '/^(?:tolong\s+)?(?:hapuskan|hapus|hilangkan|delete|batalkan|batal|cancel|remove)(?:\s+(?:jadwal|agenda|acara|kegiatan))?\s*/iu',
            IntentDetector::UPDATE_SCHEDULE => '/^(?:tolong\s+)?(?:ubahkan|ubah|edit|gantikan|ganti|revisi|perbarui|update|geser|pindah|reschedule)(?:\s+(?:jadwal|agenda|acara|kegiatan))?\s*/iu',
            IntentDetector::SEARCH_SCHEDULE => '/^(?:tolong\s+)?(?:carikan|cari|search|temukan|find|kapan)(?:\s+(?:jadwal|agenda|acara|kegiatan|ada))?\s*/iu',
            IntentDetector::COMPLETE_TASK => '/^(?:tolong\s+)?(?:tandai|selesaikan)?\s*(?:tugas|deadline|pr|laporan)?\s*(?:sudah\s+selesai|selesai|beres|kelar)?\s*/iu',
            default => '/^(?:tolong\s+)?(?:saya\s+)?(?:ingin|mau|hendak)?\s*(?:untuk\s+)?(?:buatkan|buat|tambahkan|tambah|catatkan|catat|jadwalkan|bikinkan|bikin|simpan|atur)?(?:\s+(?:jadwal|agenda|acara|kegiatan|tugas|deadline))?\s*(?:saya\s+)?(?:ada|punya|mau)?\s*(?:jadwal|agenda|acara|kegiatan)?\s*/iu',
        };
        $text = (string) preg_replace($leadingBoilerplate, '', trim($text));
        if ($intent === IntentDetector::COMPLETE_TASK) {
            $text = (string) preg_replace('/\s*(?:sudah\s+selesai|selesai|beres|kelar)$/iu', '', trim($text));
        }

        // Clean trailing/leading punctuation and connectors
        $text = trim($text, " \t\n\r\0\x0B,.-:");
        $text = (string) preg_replace('/^(?:untuk|pada|tentang|di|ke)\s+/iu', '', $text);
        if ($intent === IntentDetector::CREATE_SCHEDULE) {
            $text = (string) preg_replace('/^(?:saya\s+)?(?:ada|punya|mau)\s+(?:jadwal|agenda|acara|kegiatan)?\s*/iu', '', trim($text));
        }
        $text = (string) preg_replace('/\s+(?:untuk|pada|di)$/iu', '', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text), " \t\n\r\0\x0B,.-:");

        if ($text === '' || mb_strlen($text) < 2) {
            return null;
        }

        // Capitalize first character nicely while preserving user's casing
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }
}
