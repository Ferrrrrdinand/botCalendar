<?php

declare(strict_types=1);

namespace App\NLP;

/**
 * Component B: Rule-Based Intent Detection.
 */
final class IntentDetector
{
    public const CREATE_SCHEDULE = 'CREATE_SCHEDULE';
    public const READ_SCHEDULE = 'READ_SCHEDULE';
    public const UPDATE_SCHEDULE = 'UPDATE_SCHEDULE';
    public const DELETE_SCHEDULE = 'DELETE_SCHEDULE';
    public const SEARCH_SCHEDULE = 'SEARCH_SCHEDULE';
    public const CHECK_TODAY = 'CHECK_TODAY';
    public const CHECK_TOMORROW = 'CHECK_TOMORROW';
    public const CHECK_WEEK = 'CHECK_WEEK';
    public const SET_REMINDER = 'SET_REMINDER';
    public const CHECK_CONFLICT = 'CHECK_CONFLICT';
    public const CONNECT_GOOGLE = 'CONNECT_GOOGLE';
    public const SYNC_CALENDAR = 'SYNC_CALENDAR';
    public const CHECK_TASKS = 'CHECK_TASKS';
    public const COMPLETE_TASK = 'COMPLETE_TASK';
    public const CHECK_CLASSES = 'CHECK_CLASSES';
    public const MANAGE_SERVER = 'MANAGE_SERVER';
    public const DAILY_SUMMARY = 'DAILY_SUMMARY';
    public const MANAGE_NOTES = 'MANAGE_NOTES';
    public const FINANCE = 'FINANCE';
    public const SYNC_ILMU = 'SYNC_ILMU';
    public const GROUP_ADMIN = 'GROUP_ADMIN';
    public const HELP = 'HELP';

    private SynonymDictionary $synonyms;

    public function __construct(?SynonymDictionary $synonyms = null)
    {
        $this->synonyms = $synonyms ?? new SynonymDictionary();
    }

    public function detect(string $normalizedText, string $originalText = ''): string
    {
        $text = mb_strtolower(trim($normalizedText));
        $raw = mb_strtolower(trim($originalText));

        // 1. Explicit slash commands & Telegram Reply Keyboard button labels
        if (preg_match('/^(?:\/(start|help)\b|bantuan$|menu$)/u', $text) || str_contains($raw, '❓ bantuan') || str_contains($raw, '❓ menu')) {
            return self::HELP;
        }
        if (preg_match('/^\/connect\b/u', $raw)) {
            return self::CONNECT_GOOGLE;
        }
        if (preg_match('/^\/sync\b/u', $raw) || str_contains($raw, '☁️ sync google')) {
            return self::SYNC_CALENDAR;
        }
        if (preg_match('/^\/today\b/u', $raw) || str_contains($raw, '📅 hari ini')) {
            return self::CHECK_TODAY;
        }
        if (preg_match('/^\/tomorrow\b/u', $raw) || str_contains($raw, '📆 besok')) {
            return self::CHECK_TOMORROW;
        }
        if (preg_match('/^\/week\b/u', $raw) || str_contains($raw, '🗓️ minggu ini')) {
            return self::CHECK_WEEK;
        }
        if (preg_match('/^\/(list|jadwal)\b/u', $raw)) {
            return self::READ_SCHEDULE;
        }
        if (preg_match('/^\/(add|buat)\b/u', $raw) || str_contains($raw, '➕ tambah jadwal') || str_contains($raw, '➕ tambah tugas')) {
            return self::CREATE_SCHEDULE;
        }
        if (preg_match('/^\/(edit|ubah)\b/u', $raw)) {
            return self::UPDATE_SCHEDULE;
        }
        if (preg_match('/^\/(delete|hapus)\b/u', $raw)) {
            return self::DELETE_SCHEDULE;
        }
        if (preg_match('/^\/(search|cari)\b/u', $raw) || str_contains($raw, '🔍 cari')) {
            return self::SEARCH_SCHEDULE;
        }
        if (preg_match('/^\/remind(er)?\b/u', $raw)) {
            return self::SET_REMINDER;
        }
        if (preg_match('/^\/(conflict|bentrok)\b/u', $raw) || str_contains($raw, '⚠️ cek bentrok')) {
            return self::CHECK_CONFLICT;
        }
        if (preg_match('/^\/(tasks?|tugas|deadline)\b/u', $raw) || str_contains($raw, '📝 tugas')) {
            return self::CHECK_TASKS;
        }
        if (preg_match('/^\/(done|selesai)\b/u', $raw)) {
            return self::COMPLETE_TASK;
        }
        if (preg_match('/^\/(kuliah(_today|_all)?|classes)\b/u', $raw) || str_contains($raw, '🎓 kuliah')) {
            return self::CHECK_CLASSES;
        }
        if (preg_match('/^\/server(_\w+)?\b/u', $raw) || str_contains($raw, '🖥️ server')) {
            return self::MANAGE_SERVER;
        }
        if (preg_match('/^\/(summary|stats|ringkasan)\b/u', $raw) || str_contains($raw, '📊 ringkasan')) {
            return self::DAILY_SUMMARY;
        }
        if (preg_match('/^\/(notes?|delnote|catatan)\b/u', $raw) || str_contains($raw, '📒 catatan') || preg_match('/^(catatan|note)\s*:/iu', $raw)) {
            return self::MANAGE_NOTES;
        }
        if (preg_match('/^\/(keuangan|finance|deltrans|fin_add_income|fin_add_expense)\b/u', $raw) || str_contains($raw, '💰 keuangan')) {
            return self::FINANCE;
        }
        if (preg_match('/^\/ilmu(_sync)?\b/u', $raw) || str_contains($raw, '🎓 sync ilmu2')) {
            return self::SYNC_ILMU;
        }
        if (preg_match('/^\/(kick|ban|mute|unmute|invite|pin|admins|group_admin)\b/u', $raw)
            || str_contains($raw, '🔗 link undangan')
            || str_contains($raw, '👮 admin grup')) {
            return self::GROUP_ADMIN;
        }

        // Finance natural phrases (e.g. "Keluar 25rb makan siang", "Masuk 500rb proyek", "Beli kopi 18.000")
        if ((new FinanceParser())->parse($originalText) !== null) {
            return self::FINANCE;
        }

        // 2. Google integration intents
        if (preg_match('/\b(hubungkan google|google calendar)\b/u', $text) && !preg_match('/\bsinkronkan kalender\b/u', $text)) {
            return self::CONNECT_GOOGLE;
        }
        if (preg_match('/\bsinkronkan kalender\b/u', $text)) {
            return self::SYNC_CALENDAR;
        }

        // 3. Conflict check
        if (preg_match('/\b(cek bentrok|bentrok|konflik|tabrakan)\b/u', $text)) {
            return self::CHECK_CONFLICT;
        }

        // 4. Help
        if (preg_match('/\b(bantuan|cara pakai|bisa apa|panduan|perintah)\b/u', $text) && !preg_match('/\b(jadwal|rapat|kuliah|acara)\b/u', $text)) {
            return self::HELP;
        }

        // 5. Complete Task / Delete / Update / Search
        if (preg_match('/\b(sudah selesai|selesaikan|tandai selesai|beres|kelar)\b/u', $text)
            && preg_match('/\b(tugas|deadline|pr|laporan)\b/u', $text)) {
            return self::COMPLETE_TASK;
        }
        if (preg_match('/\b(hapus|batalkan|batal)\b/u', $text)) {
            return self::DELETE_SCHEDULE;
        }
        if (preg_match('/\b(ubah|revisi)\b/u', $text)) {
            return self::UPDATE_SCHEDULE;
        }
        if (preg_match('/\b(cari)\b/u', $text) || preg_match('/\bkapan\s+(ada\s+)?\w+/u', $text)) {
            return self::SEARCH_SCHEDULE;
        }

        // 6. Time-scoped schedule reading (CHECK_TODAY, CHECK_TOMORROW, CHECK_WEEK, READ_SCHEDULE)
        $isExplicitCreate = (bool) preg_match('/\b(buat|jadwalkan)\b/u', $text)
            || (bool) preg_match('/\bsaya\s+(?:ada|punya)\s+jadwal\b/u', $text);

        $isQueryPhrase = !$isExplicitCreate && (
            (bool) preg_match('/\b(lihat|apa saja|ada apa|jadwalnya|daftar|tampilkan|cek)\b/u', $text)
            || (bool) preg_match('/\bada\s+jadwal\s*(?:apa|gak|tidak|\?|$)/u', $text)
            || str_contains($originalText, '?')
        );

        if ($isQueryPhrase) {
            if (preg_match('/\b(tugas|deadline)\b/u', $text)) {
                return self::CHECK_TASKS;
            }
            if (preg_match('/\bkuliah\b/u', $text)) {
                return self::CHECK_CLASSES;
            }
            if (preg_match('/\bhari ini\b/u', $text)) {
                return self::CHECK_TODAY;
            }
            if (preg_match('/\bbesok\b/u', $text)) {
                return self::CHECK_TOMORROW;
            }
            if (preg_match('/\bminggu\s+(ini|depan)\b/u', $text)) {
                return self::CHECK_WEEK;
            }
            return self::READ_SCHEDULE;
        }

        // Direct short queries without verb: "jadwal hari ini", "jadwal besok", "jadwal minggu ini", "daftar tugas", "jadwal kuliah"
        if (preg_match('/^(daftar|jadwal)\s+(tugas|deadline)\b/u', $text) || preg_match('/^(tugas|deadline)$/u', $text)) {
            return self::CHECK_TASKS;
        }
        if (preg_match('/^jadwal\s+kuliah\b/u', $text)) {
            return self::CHECK_CLASSES;
        }
        if (preg_match('/^jadwal\s+hari ini\b/u', $text)) {
            return self::CHECK_TODAY;
        }
        if (preg_match('/^jadwal\s+besok\b/u', $text)) {
            return self::CHECK_TOMORROW;
        }
        if (preg_match('/^jadwal\s+minggu\s+(ini|depan)\b/u', $text)) {
            return self::CHECK_WEEK;
        }
        if (preg_match('/^(jadwal|acara)\b$/u', $text)) {
            return self::READ_SCHEDULE;
        }

        // 7. Explicit CREATE_SCHEDULE vs SET_REMINDER
        $hasCreateVerb = $isExplicitCreate || (bool) preg_match('/\b(buat|jadwalkan)\b/u', $text);
        $hasRemindVerb = (bool) preg_match('/\b(ingatkan)\b/u', $text);

        if ($hasCreateVerb) {
            return self::CREATE_SCHEDULE;
        }

        if ($hasRemindVerb && !preg_match('/\b(sebelum|sebelumnya)\b/u', $text)) {
            return self::SET_REMINDER;
        }

        // 8. Implicit CREATE_SCHEDULE: e.g. "Besok saya ada rapat", "Senin depan kuliah jam 8"
        $activityNouns = $this->synonyms->getActivityNouns();
        $nounPattern = implode('|', array_map(static fn(string $n): string => preg_quote($n, '/'), $activityNouns));

        if (
            preg_match('/\b(ada|punya|mau)\s+(' . $nounPattern . ')\b/u', $text) ||
            preg_match('/\b(' . $nounPattern . ')\b/u', $text)
        ) {
            return self::CREATE_SCHEDULE;
        }

        if ($hasRemindVerb) {
            return self::SET_REMINDER;
        }

        return self::HELP;
    }
}
