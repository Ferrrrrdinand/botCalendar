<?php

declare(strict_types=1);

namespace App\Service;

use App\NLP\ClassScheduleImageParser;
use App\NLP\FinanceParser;
use App\NLP\IntentDetector;
use App\NLP\NlpEngine;
use App\Repository\NoteRepository;
use App\Repository\ReminderRepository;
use App\Repository\ScheduleRepository;
use App\Repository\TransactionRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Core Personal AI Secretary orchestrator handling Telegram messages and intents.
 */
final class SecretaryService
{
    private DateTimeZone $timezone;
    private OcrService $ocr;
    private ClassScheduleImageParser $imageParser;
    private ?HostingManagerService $hostingManager;
    private ?NoteRepository $noteRepo;
    private ?TransactionRepository $transactionRepo;
    private ?IcsSyncService $icsSync;
    /** @var array<string, mixed>|null */
    private ?array $lastReplyMarkup = null;
    private int $replyMessageId = 0;
    private int $replyUserId = 0;
    private string $replyUserName = '';
    private ?TelegramClient $telegramClient = null;

    public function __construct(
        private PDO $pdo,
        private NlpEngine $nlp,
        private ContextManager $contextManager,
        private UserRepository $userRepo,
        private ScheduleRepository $scheduleRepo,
        private ReminderRepository $reminderRepo,
        private GoogleCalendarService $googleCalendar,
        private int $defaultDurationMinutes = 60,
        private int $defaultReminderMinutes = 15,
        string $timezone = 'Asia/Jakarta',
        ?OcrService $ocr = null,
        ?ClassScheduleImageParser $imageParser = null,
        ?HostingManagerService $hostingManager = null,
        ?NoteRepository $noteRepo = null,
        ?TransactionRepository $transactionRepo = null,
        ?IcsSyncService $icsSync = null
    ) {
        $this->timezone = new DateTimeZone($timezone);
        $this->ocr = $ocr ?? new OcrService();
        $this->imageParser = $imageParser ?? new ClassScheduleImageParser($timezone);
        $this->hostingManager = $hostingManager;
        $this->noteRepo = $noteRepo;
        $this->transactionRepo = $transactionRepo;
        $this->icsSync = $icsSync;
    }

    public function setReplyContext(int $messageId, int $userId, string $userName = 'Member'): void
    {
        $this->replyMessageId = $messageId;
        $this->replyUserId = $userId;
        $this->replyUserName = $userName;
    }

    public function setTelegramClient(TelegramClient $client): void
    {
        $this->telegramClient = $client;
    }

    /**
     * Process an incoming text message from Telegram and return the bot's reply (HTML).
     */
    public function handleTextMessage(
        int $telegramUserId,
        int $chatId,
        string $text,
        ?string $username = null,
        ?string $firstName = null,
        ?string $lastName = null
    ): string {
        $this->lastReplyMarkup = null;
        $user = $this->userRepo->findOrCreateByTelegram($telegramUserId, $chatId, $username, $firstName, $lastName);
        return $this->processUserMessage($user, $chatId, $text);
    }

    /**
     * Process an incoming Telegram message and return both HTML text and keyboard markup.
     *
     * @return array{text: string, reply_markup: array<string, mixed>}
     */
    public function handleTelegramMessage(
        int $telegramUserId,
        int $chatId,
        string $text,
        ?string $username = null,
        ?string $firstName = null,
        ?string $lastName = null
    ): array {
        $this->lastReplyMarkup = null;
        $user = $this->userRepo->findOrCreateByTelegram($telegramUserId, $chatId, $username, $firstName, $lastName);
        $replyText = $this->processUserMessage($user, $chatId, $text);
        $isOwner = $this->isOwner($user);
        return [
            'text' => $replyText,
            'reply_markup' => $this->lastReplyMarkup ?? TelegramKeyboard::mainMenuReplyKeyboard($isOwner),
        ];
    }

    /**
     * @param array<string, mixed> $user
     */
    private function isOwner(array $user): bool
    {
        $tgId = (int) ($user['telegram_user_id'] ?? 0);
        $role = (string) ($user['role'] ?? 'user');
        if ($this->hostingManager !== null) {
            return $this->hostingManager->isAuthorized($tgId, $role);
        }
        return $role === 'owner';
    }

    /**
     * Process an incoming text message from WhatsApp Cloud API.
     */
    public function handleWhatsAppMessage(string $phone, ?string $firstName, string $text): string
    {
        $user = $this->userRepo->findOrCreateByWhatsApp($phone, $firstName);
        $chatId = (int) ($user['chat_id'] ?? 0);
        return $this->processUserMessage($user, $chatId, $text);
    }

    /**
     * Extract and save recurring class schedules from an uploaded schedule photo (OCR + Rule-Based Parser).
     */
    public function handleClassSchedulePhoto(
        int $telegramUserId,
        int $chatId,
        string $imageBytes,
        string $extension = 'jpg',
        ?string $caption = null,
        ?string $username = null,
        ?string $firstName = null,
        ?string $lastName = null
    ): string {
        $user = $this->userRepo->findOrCreateByTelegram($telegramUserId, $chatId, $username, $firstName, $lastName);
        $now = new DateTimeImmutable('now', $this->timezone);

        try {
            $ocrText = $this->ocr->extractTextFromImageBytes($imageBytes, $extension);
        } catch (Throwable $e) {
            return '⚠️ Gagal membaca gambar: ' . htmlspecialchars($e->getMessage());
        }

        if (trim($ocrText) === '') {
            return "📷 Gambar tidak mengandung teks yang terbaca.\nPastikan foto jadwal kuliah terlihat jelas, terang, dan tidak buram.";
        }

        $entries = $this->imageParser->parse($ocrText, $now);
        if ($entries === []) {
            $preview = htmlspecialchars(mb_substr(trim($ocrText), 0, 350));
            return "📷 Saya berhasil membaca teks dari foto, namun belum menemukan format baris jadwal kuliah (Hari + Jam + Mata Kuliah).\n\n"
                . "<b>Teks terbaca:</b>\n<code>{$preview}</code>\n\n"
                . '<i>Tips: Foto bagian tabel jadwal yang memuat Hari (Senin..Sabtu), Jam (misal 08:00 - 10:30), dan Nama Mata Kuliah.</i>';
        }

        $savedLines = [];
        $syncedCount = 0;

        foreach ($entries as $idx => $entry) {
            $entities = [
                'title' => $entry['title'],
                'category' => 'class',
                'is_recurring' => true,
                'event_date' => $entry['event_date'],
                'start_time' => $entry['start_time'],
                'end_time' => $entry['end_time'],
                'duration_minutes' => $entry['duration_minutes'],
                'location' => $entry['location'],
                'description' => $caption ? 'Dari foto jadwal: ' . $caption : 'Diimpor otomatis dari foto jadwal kuliah',
                'reminder_minutes' => $this->defaultReminderMinutes,
            ];

            $res = $this->handleCreateSchedule($user, $entities, false);
            if (str_contains($res, 'Tersinkron ke Google Calendar')) {
                $syncedCount++;
            }

            $loc = !empty($entry['location']) ? ' 📍 ' . htmlspecialchars((string) $entry['location']) : '';
            $savedLines[] = sprintf(
                "%d. 🎓 <b>%s</b>\n   📅 Setiap %s • %s - %s WIB%s",
                $idx + 1,
                htmlspecialchars($entry['title']),
                $entry['day_name'],
                substr($entry['start_time'], 0, 5),
                substr($entry['end_time'], 0, 5),
                $loc
            );
        }

        $syncInfo = !empty($user['google_connected'])
            ? "\n\n☁️ {$syncedCount}/" . count($entries) . ' mata kuliah tersinkron ke Google Calendar (berulang 16 minggu).'
            : "\n\n<i>Ketik /connect jika ingin menyinkronkan ke Google Calendar.</i>";

        return '📷✅ <b>Berhasil Membaca ' . count($entries) . " Jadwal Kuliah dari Foto!</b>\n\n"
            . implode("\n", $savedLines)
            . $syncInfo;
    }

    /**
     * @param array<string, mixed> $user
     */
    private function processUserMessage(array $user, int $chatId, string $text): string
    {
        $userId = (int) $user['id'];
        $user['active_chat_id'] = $chatId;
        $now = new DateTimeImmutable('now', $this->timezone);

        $isMenuAction = str_starts_with(trim($text), '/')
            || preg_match('/^[📅📆🗓️📝🎓⚠️➕☁️❓🔍📷🖥️📊📒💰]/u', trim($text)) === 1;

        if (str_contains(mb_strtolower($text), 'scan kuliah')) {
            $this->contextManager->clear($userId, $chatId);
            $this->lastReplyMarkup = TelegramKeyboard::cancelInlineKeyboard();
            return "📷 <b>Scan Foto Jadwal Kuliah</b>\n\nSilakan langsung kirim/upload <b>foto tabel jadwal kuliah (KRS)</b> Anda di chat ini.\nSaya akan membaca Hari, Jam, Mata Kuliah, dan Ruangannya secara otomatis!";
        }

        // 1. Check if this message is a follow-up to an active conversation context
        // Unless user explicitly sends a slash command or taps a menu button
        if (!$isMenuAction) {
            $followUp = $this->contextManager->handleFollowUp($userId, $chatId, $text, $now);
            if ($followUp !== null) {
                if ($followUp['status'] === 'cancelled') {
                    $this->lastReplyMarkup = TelegramKeyboard::helpInlineKeyboard();
                    return (string) $followUp['prompt'];
                }
                if ($followUp['status'] === 'needs_more') {
                    $this->lastReplyMarkup = $this->keyboardForMissingField($followUp['awaiting_field'] ?? null, $followUp['entities'] ?? []);
                    return (string) $followUp['prompt'];
                }
                // Completed! Execute the intent with merged entities
                return $this->executeIntent($user, $followUp['intent'], $followUp['entities'], $now);
            }
        } else {
            $this->contextManager->clear($userId, $chatId);
        }

        // 2. Run local Rule-Based NLP Engine
        $analysis = $this->nlp->analyze($text, $now);
        $intent = $analysis['intent'];
        $entities = $analysis['entities'];

        if (str_contains(mb_strtolower($text), 'tambah tugas')) {
            $entities['category'] = 'task';
            $entities['title'] = null;
        }

        $this->logActivity($userId, $text, $intent, $entities);

        // 3. If CREATE_SCHEDULE or SET_REMINDER is missing date/time/title, start multi-turn context
        if (in_array($intent, [IntentDetector::CREATE_SCHEDULE, IntentDetector::SET_REMINDER], true)) {
            $ctx = $this->contextManager->startContextWithField($userId, $chatId, $intent, $entities, $now);
            if ($ctx !== null) {
                $this->lastReplyMarkup = $this->keyboardForMissingField($ctx['awaiting_field']);
                return $ctx['prompt'];
            }
        }

        return $this->executeIntent($user, $intent, $entities, $now, $text);
    }

    /**
     * @param array<string, mixed> $entities
     * @return array<string, mixed>
     */
    private function keyboardForMissingField(?string $field, array $entities = []): array
    {
        return match ($field) {
            'event_date' => TelegramKeyboard::quickDateInlineKeyboard(),
            'start_time' => TelegramKeyboard::quickTimeInlineKeyboard(),
            'finance_entry' => TelegramKeyboard::financeAmountKeyboard((string) ($entities['type'] ?? 'expense')),
            'finance_desc' => TelegramKeyboard::financeCategoryKeyboard((string) ($entities['type'] ?? 'expense')),
            default => TelegramKeyboard::cancelInlineKeyboard(),
        };
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $entities
     */
    private function executeIntent(array $user, string $intent, array $entities, DateTimeImmutable $now, string $rawText = ''): string
    {
        $userId = (int) $user['id'];
        $googleConnected = !empty($user['google_connected']);

        $isOwner = $this->isOwner($user);

        $chatId = (int) ($user['active_chat_id'] ?? $user['telegram_id'] ?? 0);
        $groupChatId = ($chatId < 0) ? $chatId : null;
        $user['active_group_chat_id'] = $groupChatId;

        return match ($intent) {
            IntentDetector::CREATE_SCHEDULE,
            IntentDetector::SET_REMINDER => $this->handleCreateSchedule($user, $entities, $intent === IntentDetector::SET_REMINDER),
            IntentDetector::CHECK_TODAY => $this->handleListByDate($userId, $now->format('Y-m-d'), 'Hari Ini', $googleConnected && $groupChatId === null, $now, $groupChatId),
            IntentDetector::CHECK_TOMORROW => $this->handleListByDate($userId, $now->modify('+1 day')->format('Y-m-d'), 'Besok', $googleConnected && $groupChatId === null, $now, $groupChatId),
            IntentDetector::CHECK_WEEK => $this->handleCheckWeek($userId, $entities, $now, $googleConnected && $groupChatId === null, $groupChatId),
            IntentDetector::READ_SCHEDULE => $this->handleReadSchedule($userId, $entities, $now, $googleConnected && $groupChatId === null, $groupChatId),
            IntentDetector::SEARCH_SCHEDULE => $this->handleSearchSchedule($userId, $entities, $now, $googleConnected && $groupChatId === null, $groupChatId),
            IntentDetector::UPDATE_SCHEDULE => $this->handleUpdateSchedule($user, $entities),
            IntentDetector::DELETE_SCHEDULE => $this->handleDeleteSchedule($user, $entities),
            IntentDetector::CHECK_CONFLICT => $this->handleCheckConflict($userId, $entities, $now, $googleConnected),
            IntentDetector::CHECK_TASKS => $this->handleCheckTasks($userId, $now),
            IntentDetector::COMPLETE_TASK => $this->handleCompleteTask($user, $entities),
            IntentDetector::CHECK_CLASSES => $this->handleCheckClasses($userId, $now, $rawText),
            IntentDetector::MANAGE_SERVER => $this->handleManageServer($user, $rawText),
            IntentDetector::DAILY_SUMMARY => $this->handleDailySummary($user, $now),
            IntentDetector::MANAGE_NOTES => $this->handleManageNotes($userId, $rawText),
            IntentDetector::FINANCE => $this->handleFinance($user, $rawText, $now, $entities),
            IntentDetector::SYNC_ILMU => $this->handleSyncIlmu($user, $rawText, $now),
            IntentDetector::GROUP_ADMIN => $this->handleGroupAdmin($user, $rawText),
            IntentDetector::CONNECT_GOOGLE => $this->handleConnectGoogle($userId),
            IntentDetector::SYNC_CALENDAR => $this->handleSyncCalendar($user, $now),
            default => $this->buildHelpWithKeyboard($user['first_name'] ?? null, $rawText, $isOwner),
        };
    }

    private function buildHelpWithKeyboard(?string $firstName, string $rawText, bool $isOwner = false): string
    {
        $trimmed = mb_strtolower(trim($rawText));
        if ($trimmed === '/help' || str_contains($trimmed, 'bantuan') || str_contains($trimmed, 'menu')) {
            $this->lastReplyMarkup = TelegramKeyboard::helpInlineKeyboard($isOwner);
        }
        return $this->buildHelpMessage($firstName, $isOwner);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $entities
     */
    private function handleCreateSchedule(array $user, array $entities, bool $isReminderOnly = false): string
    {
        $userId = (int) $user['id'];
        $title = (string) $entities['title'];
        $category = (string) ($entities['category'] ?? 'schedule');
        $recurrenceType = (string) ($entities['recurrence_type'] ?? (!empty($entities['is_recurring']) ? 'weekly' : 'none'));
        $isRecurring = $recurrenceType !== 'none';
        $recurrenceCount = match ($recurrenceType) {
            'daily' => 14,
            'monthly' => 6,
            'weekly' => $category === 'class' ? 16 : 8,
            default => 1,
        };

        $date = (string) $entities['event_date'];
        $startTime = (string) ($entities['start_time'] ?: ($category === 'task' ? '23:59:00' : '09:00:00'));
        $defaultDur = $category === 'task' ? 15 : ($isReminderOnly ? 15 : $this->defaultDurationMinutes);
        $duration = (int) ($entities['duration_minutes'] ?: $defaultDur);

        $endTime = $entities['end_time'];
        if (empty($endTime)) {
            if ($category === 'task' && empty($entities['start_time'])) {
                $endTime = '23:59:00';
            } else {
                $startDt = DateTimeImmutable::createFromFormat('H:i:s', $startTime, $this->timezone);
                $endTime = $startDt ? $startDt->modify("+{$duration} minutes")->format('H:i:s') : $startTime;
            }
        }

        $defaultRem = $category === 'task' ? 60 : ($isReminderOnly ? 0 : $this->defaultReminderMinutes);
        $reminderMinutes = (int) ($entities['reminder_minutes'] ?? $defaultRem);

        // Check schedule conflicts on the first date
        $conflicts = $category === 'task' ? [] : $this->scheduleRepo->findConflicts($userId, $date, $startTime, $endTime);

        $baseSchedule = [
            'user_id' => $userId,
            'group_chat_id' => $user['active_group_chat_id'] ?? null,
            'title' => $title,
            'category' => $category,
            'description' => $entities['description'] ?? null,
            'location' => $entities['location'] ?? null,
            'event_date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration_minutes' => $duration,
            'reminder_minutes' => $reminderMinutes,
            'is_recurring' => $isRecurring ? 1 : 0,
            'recurrence_type' => $recurrenceType,
            'recurrence_count' => $recurrenceCount,
            'sync_status' => !empty($user['google_connected']) ? 'pending_sync' : 'local_only',
            'status' => 'active',
        ];

        // Sync to Google Calendar once (only for personal schedules, never leak group schedules to personal GCal)
        $googleEventId = null;
        $syncNote = '';
        $isGroupSchedule = !empty($user['active_group_chat_id']);
        if (!empty($user['google_connected']) && !$isGroupSchedule) {
            try {
                $googleEventId = $this->googleCalendar->upsertEvent($userId, $baseSchedule);
                if ($googleEventId !== null) {
                    $baseSchedule['google_event_id'] = $googleEventId;
                    $baseSchedule['sync_status'] = 'synced';
                    $syncNote = "\n☁️ Tersinkron ke Google Calendar";
                }
            } catch (Throwable) {
                $baseSchedule['sync_status'] = 'sync_failed';
                $syncNote = "\n⚠️ Gagal sinkron ke Google Calendar (akan dicoba ulang).";
            }
        }

        $now = new DateTimeImmutable('now', $this->timezone);
        $customMinutes = isset($entities['reminder_minutes']) ? (int) $entities['reminder_minutes'] : ($isReminderOnly ? 0 : null);
        $baseDate = new DateTimeImmutable($date, $this->timezone);
        $stepUnit = match ($recurrenceType) {
            'daily' => 'days',
            'monthly' => 'months',
            default => 'weeks',
        };
        for ($i = 0; $i < $recurrenceCount; $i++) {
            $occDate = $baseDate->modify("+{$i} {$stepUnit}")->format('Y-m-d');
            $row = $baseSchedule;
            $row['event_date'] = $occDate;
            if ($i > 0) {
                // Only first row holds google_event_id if recurring, to prevent duplicate sync edits
                $row['google_event_id'] = null;
                $row['sync_status'] = $googleEventId !== null ? 'synced' : $baseSchedule['sync_status'];
            }
            $scheduleId = $this->scheduleRepo->create($row);

            $eventStart = new DateTimeImmutable("{$occDate} {$startTime}", $this->timezone);
            foreach ($this->buildReminderTimes($eventStart, $customMinutes, $now) as $remindAt) {
                $this->reminderRepo->create($scheduleId, $userId, $remindAt);
            }
        }

        $dateLabel = $this->formatDateIndonesian($date);
        $timeRange = substr($startTime, 0, 5) . ' - ' . substr($endTime, 0, 5) . ' WIB';
        $locLine = !empty($entities['location']) ? "\n📍 Lokasi: " . htmlspecialchars((string) $entities['location']) : '';
        $descLine = !empty($entities['description']) ? "\n📝 Catatan: " . htmlspecialchars((string) $entities['description']) : '';
        $remLine = $customMinutes !== null && $customMinutes > 0
            ? "\n⏰ Pengingat: H-1 hari, H-5 jam &amp; {$customMinutes} menit sebelumnya"
            : "\n⏰ Pengingat: H-1 hari &amp; H-5 jam sebelumnya";
        $recLine = match ($recurrenceType) {
            'daily' => "\n🔁 Berulang: setiap hari ({$recurrenceCount} hari ke depan)",
            'monthly' => "\n🔁 Berulang: setiap bulan ({$recurrenceCount} bulan ke depan)",
            'weekly' => "\n🔁 Berulang: setiap minggu ({$recurrenceCount}x pertemuan)",
            default => '',
        };

        $conflictWarning = '';
        if ($conflicts !== []) {
            $conflictWarning = "\n\n⚠️ <b>Perhatian, ada jadwal bentrok:</b>";
            foreach ($conflicts as $c) {
                $conflictWarning .= sprintf(
                    "\n• %s (%s - %s)",
                    htmlspecialchars((string) $c['title']),
                    substr((string) $c['start_time'], 0, 5),
                    substr((string) $c['end_time'], 0, 5)
                );
            }
        }

        $header = match (true) {
            $isReminderOnly => '⏰ <b>Pengingat Dibuat!</b>',
            $category === 'task' => '📝 <b>Deadline Tugas Dicatat!</b>',
            $category === 'class' => '🎓 <b>Jadwal Kuliah Disimpan!</b>',
            default => '✅ <b>Jadwal Berhasil Disimpan!</b>',
        };

        $this->lastReplyMarkup = TelegramKeyboard::afterCreateInlineKeyboard();

        $body = '📌 <b>' . htmlspecialchars($title) . "</b>\n"
            . "📅 {$dateLabel}\n"
            . ResponseFormatter::timePeriodIcon($startTime) . " {$timeRange}"
            . $recLine
            . $locLine
            . $descLine
            . $remLine
            . $syncNote
            . $conflictWarning;

        return ResponseFormatter::card($header, $body);
    }

    private function handleListByDate(
        int $userId,
        string $date,
        string $label,
        bool $googleConnected = false,
        ?DateTimeImmutable $now = null,
        ?int $groupChatId = null
    ): string {
        if ($googleConnected) {
            $this->pullFromGoogle($userId, $date, $date, $now ?? new DateTimeImmutable('now', $this->timezone));
        }

        $items = $this->scheduleRepo->findByDate($userId, $date, $groupChatId);
        $dateFormatted = $this->formatDateIndonesian($date);

        if ($items === []) {
            $this->lastReplyMarkup = TelegramKeyboard::scheduleListInlineKeyboard([]);
            return "📅 <b>Jadwal {$label} ({$dateFormatted})</b>\n\nTidak ada jadwal tercatat. Hari Anda kosong! 🎉";
        }

        $this->lastReplyMarkup = TelegramKeyboard::scheduleListInlineKeyboard($items);
        return $this->formatScheduleList("📅 <b>Jadwal {$label} ({$dateFormatted})</b>", $items, false);
    }

    /**
     * @param array<string, mixed> $entities
     */
    private function handleCheckWeek(int $userId, array $entities, DateTimeImmutable $now, bool $googleConnected = false, ?int $groupChatId = null): string
    {
        $start = $entities['event_date'] ?? $now->modify('monday this week')->format('Y-m-d');
        $end = $entities['end_date'] ?? $now->modify('sunday this week')->format('Y-m-d');

        if ($googleConnected) {
            $this->pullFromGoogle($userId, $start, $end, $now);
        }

        $items = $this->scheduleRepo->findByDateRange($userId, $start, $end, $groupChatId);
        $rangeLabel = $this->formatDateIndonesian($start) . ' – ' . $this->formatDateIndonesian($end);

        if ($items === []) {
            $this->lastReplyMarkup = TelegramKeyboard::scheduleListInlineKeyboard([]);
            return "📆 <b>Jadwal Mingguan</b>\n<i>{$rangeLabel}</i>\n\nBelum ada jadwal pada rentang minggu tersebut.";
        }

        $this->lastReplyMarkup = TelegramKeyboard::scheduleListInlineKeyboard($items);
        return $this->formatScheduleList("📆 <b>Jadwal Mingguan</b>\n<i>{$rangeLabel}</i>", $items, true);
    }

    /**
     * @param array<string, mixed> $entities
     */
    private function handleReadSchedule(int $userId, array $entities, DateTimeImmutable $now, bool $googleConnected = false, ?int $groupChatId = null): string
    {
        if (!empty($entities['event_date']) && !empty($entities['end_date'])) {
            if ($googleConnected) {
                $this->pullFromGoogle($userId, $entities['event_date'], $entities['end_date'], $now);
            }
            $items = $this->scheduleRepo->findByDateRange($userId, $entities['event_date'], $entities['end_date'], $groupChatId);
            $title = '📅 <b>Jadwal ' . $this->formatDateIndonesian($entities['event_date']) . ' – ' . $this->formatDateIndonesian($entities['end_date']) . '</b>';
            return $items === [] ? "{$title}\n\nTidak ada jadwal." : $this->formatScheduleList($title, $items, true);
        }

        if (!empty($entities['event_date'])) {
            return $this->handleListByDate($userId, $entities['event_date'], 'Tanggal', $googleConnected, $now, $groupChatId);
        }

        if ($googleConnected) {
            $this->pullFromGoogle($userId, $now->format('Y-m-d'), $now->modify('+30 days')->format('Y-m-d'), $now);
        }

        $items = $this->scheduleRepo->findUpcoming($userId, $now->format('Y-m-d'), 15, $groupChatId);
        if ($items === []) {
            $this->lastReplyMarkup = TelegramKeyboard::scheduleListInlineKeyboard([]);
            return "📋 <b>Jadwal Mendatang</b>\n\nBelum ada jadwal aktif. Ketik misalnya: <i>\"Besok jam 10 ada rapat proyek\"</i>";
        }

        $this->lastReplyMarkup = TelegramKeyboard::scheduleListInlineKeyboard($items);
        return $this->formatScheduleList('📋 <b>Jadwal Mendatang</b>', $items, true);
    }

    /**
     * @param array<string, mixed> $entities
     */
    private function handleSearchSchedule(int $userId, array $entities, DateTimeImmutable $now, bool $googleConnected = false, ?int $groupChatId = null): string
    {
        $keyword = trim((string) ($entities['title'] ?? ''));
        if ($keyword === '') {
            $this->lastReplyMarkup = TelegramKeyboard::cancelInlineKeyboard();
            return '🔍 Ketik kata kunci jadwal yang ingin dicari, misalnya: <i>"Cari jadwal rapat"</i>';
        }

        if ($googleConnected) {
            $this->pullFromGoogle($userId, $now->format('Y-m-d'), $now->modify('+30 days')->format('Y-m-d'), $now);
        }

        $items = $this->scheduleRepo->search($userId, $keyword, $groupChatId);
        if ($items === []) {
            $this->lastReplyMarkup = TelegramKeyboard::scheduleListInlineKeyboard([]);
            return '🔍 Tidak ditemukan jadwal dengan kata kunci <b>' . htmlspecialchars($keyword) . '</b>.';
        }

        $this->lastReplyMarkup = TelegramKeyboard::scheduleListInlineKeyboard($items);
        return $this->formatScheduleList('🔍 <b>Hasil Pencarian: ' . htmlspecialchars($keyword) . '</b>', $items, true);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $entities
     */
    private function handleUpdateSchedule(array $user, array $entities): string
    {
        $userId = (int) $user['id'];
        $keyword = trim((string) ($entities['title'] ?? ''));

        if ($keyword === '') {
            return '✏️ Sebutkan nama jadwal yang ingin diubah beserta waktu/tanggal barunya, misalnya: <i>"Ubah rapat proyek jadi besok jam 14:00"</i>';
        }

        $matches = $this->scheduleRepo->search($userId, $keyword);
        if ($matches === []) {
            return '❌ Tidak ditemukan jadwal aktif yang cocok dengan <b>' . htmlspecialchars($keyword) . '</b>.';
        }

        $target = $matches[0];
        $updateFields = [];
        if (!empty($entities['event_date'])) {
            $updateFields['event_date'] = $entities['event_date'];
        }
        if (!empty($entities['start_time'])) {
            $updateFields['start_time'] = $entities['start_time'];
            $duration = (int) ($entities['duration_minutes'] ?? $target['duration_minutes'] ?? $this->defaultDurationMinutes);
            $startDt = DateTimeImmutable::createFromFormat('H:i:s', $entities['start_time'], $this->timezone);
            $updateFields['end_time'] = $entities['end_time'] ?: ($startDt ? $startDt->modify("+{$duration} minutes")->format('H:i:s') : $target['end_time']);
            $updateFields['duration_minutes'] = $duration;
        }
        if (!empty($entities['location'])) {
            $updateFields['location'] = $entities['location'];
        }
        if (!empty($entities['description'])) {
            $updateFields['description'] = $entities['description'];
        }

        if ($updateFields === []) {
            return '✏️ Perubahan apa yang ingin diterapkan pada <b>' . htmlspecialchars((string) $target['title']) . '</b>? (contoh: tanggal atau jam baru)';
        }

        $this->scheduleRepo->update((int) $target['id'], $userId, $updateFields);
        $updated = $this->scheduleRepo->findById((int) $target['id'], $userId);

        if ($updated !== null) {
            $now = new DateTimeImmutable('now', $this->timezone);
            $customMin = isset($entities['reminder_minutes']) ? (int) $entities['reminder_minutes'] : null;
            $eventStart = new DateTimeImmutable("{$updated['event_date']} {$updated['start_time']}", $this->timezone);
            $this->reminderRepo->replaceMultipleForSchedule(
                (int) $updated['id'],
                $userId,
                $this->buildReminderTimes($eventStart, $customMin, $now)
            );

            if (!empty($user['google_connected'])) {
                try {
                    $gId = $this->googleCalendar->upsertEvent($userId, $updated);
                    if ($gId !== null) {
                        $this->scheduleRepo->update((int) $updated['id'], $userId, [
                            'google_event_id' => $gId,
                            'sync_status' => 'synced',
                        ]);
                    }
                } catch (Throwable) {
                    $this->scheduleRepo->update((int) $updated['id'], $userId, ['sync_status' => 'sync_failed']);
                }
            }
        }

        return '✅ Jadwal <b>' . htmlspecialchars((string) $target['title']) . "</b> berhasil diperbarui!\n"
            . '📅 ' . $this->formatDateIndonesian((string) ($updated['event_date'] ?? $target['event_date'])) . "\n"
            . '🕒 ' . substr((string) ($updated['start_time'] ?? $target['start_time']), 0, 5)
            . ' - ' . substr((string) ($updated['end_time'] ?? $target['end_time']), 0, 5) . ' WIB';
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $entities
     */
    private function handleDeleteSchedule(array $user, array $entities): string
    {
        $userId = (int) $user['id'];
        $keyword = trim((string) ($entities['title'] ?? ''));

        if ($keyword === '') {
            return '🗑️ Sebutkan nama jadwal yang ingin dihapus, misalnya: <i>"Hapus jadwal rapat proyek"</i>';
        }

        $matches = $this->scheduleRepo->search($userId, $keyword);
        if (!empty($entities['event_date'])) {
            $matches = array_values(array_filter(
                $matches,
                static fn(array $row): bool => $row['event_date'] === $entities['event_date']
            ));
        }

        if ($matches === []) {
            return '❌ Tidak ditemukan jadwal aktif yang cocok dengan <b>' . htmlspecialchars($keyword) . '</b>.';
        }

        $target = $matches[0];
        $this->scheduleRepo->cancel((int) $target['id'], $userId);
        $this->reminderRepo->deleteForSchedule((int) $target['id']);

        if (!empty($user['google_connected']) && !empty($target['google_event_id'])) {
            try {
                $this->googleCalendar->deleteEvent($userId, (string) $target['google_event_id']);
            } catch (Throwable) {
                // Ignore remote deletion errors
            }
        }

        return '🗑️ Jadwal <b>' . htmlspecialchars((string) $target['title']) . '</b> ('
            . $this->formatDateIndonesian((string) $target['event_date']) . ' '
            . substr((string) $target['start_time'], 0, 5) . ') telah dibatalkan.';
    }

    /**
     * @param array<string, mixed> $entities
     */
    private function handleCheckConflict(int $userId, array $entities, DateTimeImmutable $now, bool $googleConnected = false): string
    {
        $date = $entities['event_date'] ?? $now->format('Y-m-d');
        if ($googleConnected) {
            $this->pullFromGoogle($userId, $date, $date, $now);
        }

        if (!empty($entities['start_time'])) {
            $startTime = (string) $entities['start_time'];
            $duration = (int) ($entities['duration_minutes'] ?? $this->defaultDurationMinutes);
            $startDt = DateTimeImmutable::createFromFormat('H:i:s', $startTime, $this->timezone);
            $endTime = $entities['end_time'] ?: ($startDt ? $startDt->modify("+{$duration} minutes")->format('H:i:s') : $startTime);

            $conflicts = $this->scheduleRepo->findConflicts($userId, $date, $startTime, $endTime);
            if ($conflicts === []) {
                return '✅ Tidak ada jadwal bentrok pada ' . $this->formatDateIndonesian($date)
                    . ' pukul ' . substr($startTime, 0, 5) . ' - ' . substr($endTime, 0, 5) . ' WIB.';
            }

            return $this->formatScheduleList('⚠️ <b>Ditemukan Jadwal Bentrok:</b>', $conflicts, false);
        }

        // Check all pairwise overlaps on the given date
        $items = $this->scheduleRepo->findByDate($userId, $date);
        $overlaps = [];
        $count = count($items);
        for ($i = 0; $i < $count - 1; $i++) {
            if ($items[$i]['end_time'] > $items[$i + 1]['start_time']) {
                $overlaps[] = $items[$i];
                $overlaps[] = $items[$i + 1];
            }
        }

        if ($overlaps === []) {
            return '✅ Semua jadwal pada ' . $this->formatDateIndonesian($date) . ' aman dan tidak ada yang bentrok.';
        }

        $unique = array_values(array_column($overlaps, null, 'id'));
        return $this->formatScheduleList('⚠️ <b>Jadwal Bentrok pada ' . $this->formatDateIndonesian($date) . ':</b>', $unique, false);
    }

    private function handleCheckTasks(int $userId, DateTimeImmutable $now): string
    {
        $items = $this->scheduleRepo->findByCategory($userId, 'task', $now->modify('-7 days')->format('Y-m-d'), 25);
        if ($items === []) {
            $this->lastReplyMarkup = TelegramKeyboard::tasksInlineKeyboard([]);
            return "📝 <b>Daftar Deadline Tugas</b>\n\nTidak ada tugas aktif! 🎉\n<i>Contoh tambah tugas: \"Deadline tugas Statkom besok jam 23:59\"</i>";
        }

        $this->lastReplyMarkup = TelegramKeyboard::tasksInlineKeyboard($items);
        return $this->formatScheduleList('📝 <b>Daftar Deadline Tugas Aktif</b>', $items, true);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $entities
     */
    private function handleCompleteTask(array $user, array $entities): string
    {
        $userId = (int) $user['id'];
        $keyword = trim((string) ($entities['title'] ?? ''));

        if ($keyword === '') {
            return '✅ Sebutkan nama tugas yang sudah selesai, misalnya: <i>"Tugas Statkom sudah selesai"</i> atau <i>"/done Statkom"</i>';
        }

        $matches = $this->scheduleRepo->search($userId, $keyword);
        if ($matches === []) {
            return '❌ Tidak ditemukan tugas/jadwal aktif yang cocok dengan <b>' . htmlspecialchars($keyword) . '</b>.';
        }

        $target = $matches[0];
        $this->scheduleRepo->markCompleted((int) $target['id'], $userId);
        $this->reminderRepo->deleteForSchedule((int) $target['id']);

        return '🎉 Keren! Tugas <b>' . htmlspecialchars((string) $target['title']) . '</b> ditandai <b>selesai</b> dan pengingatnya dinonaktifkan.';
    }

    private function handleCheckClasses(int $userId, DateTimeImmutable $now, string $rawText = ''): string
    {
        $this->lastReplyMarkup = TelegramKeyboard::classesInlineKeyboard();
        $cmd = mb_strtolower(trim($rawText));

        if ($cmd === '/kuliah_all') {
            $start = $now->format('Y-m-d');
            $end = $now->modify('+6 days')->format('Y-m-d');
            $items = $this->scheduleRepo->findByCategoryAndDateRange($userId, 'class', $start, $end);
            if ($items === []) {
                return "🎓 <b>Jadwal Kuliah 1 Minggu</b>\n\nBelum ada jadwal kuliah tercatat dalam 7 hari ke depan.\n<i>Contoh: \"Setiap hari Senin jam 08:00 - 10:30 kuliah AI di Ruang B201\"</i>";
            }

            $grouped = [];
            foreach ($items as $item) {
                $grouped[(string) $item['event_date']][] = $item;
            }

            $blocks = [];
            foreach ($grouped as $date => $dayItems) {
                $dayLines = ['📅 <b>' . $this->formatDateIndonesian($date) . '</b>'];
                foreach ($dayItems as $item) {
                    $time = substr((string) $item['start_time'], 0, 5) . ' - ' . substr((string) $item['end_time'], 0, 5);
                    $loc = !empty($item['location']) ? "\n   📍 " . htmlspecialchars((string) $item['location']) : '';
                    $dayLines[] = '• 🎓 <b>' . htmlspecialchars((string) $item['title']) . "</b> ({$time} WIB){$loc}";
                }
                $blocks[] = implode("\n", $dayLines);
            }

            $rangeLabel = $this->formatDateIndonesian($start) . ' – ' . $this->formatDateIndonesian($end);
            return ResponseFormatter::card(
                '🗓️ <b>Jadwal Kuliah 1 Minggu</b>',
                implode("\n\n", $blocks),
                $rangeLabel
            );
        }

        if ($cmd === '/kuliah_today') {
            $today = $now->format('Y-m-d');
            $items = $this->scheduleRepo->findByCategoryAndDate($userId, 'class', $today);
            $dateLabel = $this->formatDateIndonesian($today);
            if ($items === []) {
                return "🎓 <b>Kuliah Hari Ini ({$dateLabel})</b>\n\nTidak ada jadwal kuliah hari ini! 🎉";
            }
            return $this->formatScheduleList("🎓 <b>Kuliah Hari Ini ({$dateLabel})</b>", $items, false);
        }

        // Default when clicking "🎓 Kuliah" or /kuliah: show tomorrow's classes!
        $tomorrow = $now->modify('+1 day')->format('Y-m-d');
        $items = $this->scheduleRepo->findByCategoryAndDate($userId, 'class', $tomorrow);
        $dateLabel = $this->formatDateIndonesian($tomorrow);

        if ($items === []) {
            return "🎓 <b>Kuliah Besok ({$dateLabel})</b>\n\nTidak ada jadwal kuliah besok! 🎉\n<i>(Klik 🗓️ Semua Kuliah di bawah untuk melihat jadwal hari lain atau kirim foto KRS Anda.)</i>";
        }

        return $this->formatScheduleList("🎓 <b>Kuliah Besok ({$dateLabel})</b>", $items, false);
    }

    /**
     * @param array<string, mixed> $user
     */
    private function handleManageServer(array $user, string $rawText): string
    {
        if ($this->hostingManager === null) {
            return '⚠️ Layanan manajemen server belum diaktifkan.';
        }

        $tgId = (int) ($user['telegram_user_id'] ?? 0);
        $role = (string) ($user['role'] ?? 'user');
        if (!$this->hostingManager->isAuthorized($tgId, $role)) {
            return $this->hostingManager->getUnauthorizedMessage($tgId);
        }

        $this->lastReplyMarkup = TelegramKeyboard::serverPanelInlineKeyboard();
        $cmd = mb_strtolower(trim($rawText));

        return match ($cmd) {
            '/server_hosts' => $this->hostingManager->checkAllCpanelHosts(),
            '/server_webs' => $this->hostingManager->checkAllWebsites(),
            '/server_status' => $this->hostingManager->getServerStatus(),
            '/server_db' => $this->hostingManager->getDatabaseStats(),
            '/server_pull' => $this->hostingManager->pullUpdates(),
            '/server_activity' => $this->hostingManager->getActivityLogs(),
            '/server_logs' => $this->hostingManager->getErrorLogs(),
            '/server_cron' => $this->hostingManager->runCronNow(),
            '/server_clean' => $this->hostingManager->cleanupDatabase(),
            '/server_backup' => $this->hostingManager->sendDatabaseBackup((int) ($user['chat_id'] ?: $tgId)),
            '/server_broadcast' => $this->hostingManager->broadcastUpdateToAllChats(),
            '/server_users' => $this->hostingManager->listUsers(),
            default => $this->hostingManager->getServerStatus() . "\n\n<i>Pilih aksi manajemen server &amp; multi-hosting pada tombol di bawah ini:</i>",
        };
    }

    private function handleConnectGoogle(int $userId): string
    {
        if (!$this->googleCalendar->isConfigured()) {
            return '⚠️ Integrasi Google Calendar belum dikonfigurasi di server (.env).';
        }

        $authUrl = $this->googleCalendar->createAuthorizationUrl($userId);
        $this->lastReplyMarkup = TelegramKeyboard::connectGoogleInlineKeyboard($authUrl);

        return "🔗 <b>Hubungkan Google Calendar</b>\n\n"
            . "Tekan tombol <b>Login Google Calendar</b> di bawah ini untuk memberikan akses:\n"
            . '<a href="' . htmlspecialchars($authUrl) . "\">👉 Login dengan Google OAuth 2.0</a>\n\n"
            . '<i>Tautan berlaku selama 15 menit.</i>';
    }

    /**
     * @param array<string, mixed> $user
     */
    private function handleSyncCalendar(array $user, ?DateTimeImmutable $now = null): string
    {
        $userId = (int) $user['id'];
        if (empty($user['google_connected'])) {
            return "⚠️ Akun Google Calendar Anda belum terhubung.\nKetik /connect atau <i>\"hubungkan google\"</i> terlebih dahulu.";
        }

        $ref = $now ?? new DateTimeImmutable('now', $this->timezone);
        $pulled = $this->pullFromGoogle($userId, $ref->format('Y-m-d'), $ref->modify('+30 days')->format('Y-m-d'), $ref);

        $pending = $this->scheduleRepo->findPendingSync($userId);
        $synced = 0;
        $failed = 0;
        foreach ($pending as $schedule) {
            try {
                $gId = $this->googleCalendar->upsertEvent($userId, $schedule);
                if ($gId !== null) {
                    $this->scheduleRepo->update((int) $schedule['id'], $userId, [
                        'google_event_id' => $gId,
                        'sync_status' => 'synced',
                    ]);
                    $synced++;
                } else {
                    $failed++;
                }
            } catch (Throwable) {
                $this->scheduleRepo->update((int) $schedule['id'], $userId, ['sync_status' => 'sync_failed']);
                $failed++;
            }
        }

        return "☁️ <b>Sinkronisasi Google Calendar Selesai</b>\n"
            . "• Diimpor dari Google: {$pulled}\n"
            . "• Dikirim ke Google: {$synced}\n"
            . "• Gagal: {$failed}";
    }

    /**
     * @param array<string, mixed> $user
     */
    private function handleDailySummary(array $user, DateTimeImmutable $now): string
    {
        $userId = (int) $user['id'];
        $today = $now->format('Y-m-d');
        $todayItems = $this->scheduleRepo->findByDate($userId, $today);
        $activeTasks = $this->scheduleRepo->findByCategory($userId, 'task', $now->modify('-7 days')->format('Y-m-d'), 50);
        $classesTomorrow = $this->scheduleRepo->findByCategoryAndDate($userId, 'class', $now->modify('+1 day')->format('Y-m-d'));

        $completedTasks = 0;
        try {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM schedules WHERE user_id = :uid AND category = 'task' AND status = 'completed'");
            $stmt->execute(['uid' => $userId]);
            $completedTasks = (int) $stmt->fetchColumn();
        } catch (Throwable) {
        }

        $totalTasks = $completedTasks + count($activeTasks);
        $bar = ResponseFormatter::progressBar($completedTasks, $totalTasks);

        $body = '📅 <b>Tanggal:</b> ' . $this->formatDateIndonesian($today) . "\n"
            . '📌 <b>Agenda Hari Ini:</b> ' . count($todayItems) . " kegiatan\n"
            . '🎓 <b>Kuliah Besok:</b> ' . count($classesTomorrow) . " mata kuliah\n"
            . '📝 <b>Tugas Aktif:</b> ' . count($activeTasks) . " (Selesai: {$completedTasks})\n"
            . "📊 <b>Progres Tugas:</b> <code>{$bar}</code>";

        if ($activeTasks !== []) {
            $nearest = $activeTasks[0];
            $badge = ResponseFormatter::urgencyBadge((string) $nearest['event_date'], $now);
            $body .= "\n\n🔥 <b>Deadline Terdekat:</b>\n"
                . '• ' . htmlspecialchars((string) $nearest['title']) . " ({$badge})";
        }

        $this->lastReplyMarkup = TelegramKeyboard::helpInlineKeyboard(!empty($user['role']) && $user['role'] === 'owner' || $this->isOwner($user));
        $footer = 'Gunakan tombol 📅 Hari Ini atau 📝 Tugas untuk melihat detail kegiatan.';
        return ResponseFormatter::card('📊 <b>Ringkasan Produktivitas Anda</b>', $body, $footer);
    }

    private function handleManageNotes(int $userId, string $rawText): string
    {
        if ($this->noteRepo === null) {
            return '⚠️ Fitur catatan belum aktif.';
        }

        $trimmed = trim($rawText);
        if (preg_match('/^\/delnote\s+(\d+)$/i', $trimmed, $m)) {
            $this->noteRepo->delete((int) $m[1], $userId);
            $notes = $this->noteRepo->findByUser($userId, 15);
            $this->lastReplyMarkup = TelegramKeyboard::notesInlineKeyboard($notes);
            return ResponseFormatter::card('🗑️ <b>Catatan Dihapus!</b>', 'Catatan berhasil dihapus dari daftar.');
        }

        // Check if user is adding a note: "/note ...", "catatan: ...", "note: ..."
        $noteContent = null;
        if (preg_match('/^(?:\/note|catatan|note)\s*:?\s+(.+)$/isu', $trimmed, $m)) {
            $cand = trim($m[1]);
            if (mb_strtolower($cand) !== 'catatan' && !str_contains(mb_strtolower($trimmed), '📒 catatan')) {
                $noteContent = $cand;
            }
        }

        if ($noteContent !== null && $noteContent !== '') {
            $this->noteRepo->create($userId, $noteContent);
            $notes = $this->noteRepo->findByUser($userId, 15);
            $this->lastReplyMarkup = TelegramKeyboard::notesInlineKeyboard($notes);
            return ResponseFormatter::card(
                '📒 <b>Catatan Disimpan!</b>',
                '📌 ' . htmlspecialchars($noteContent),
                'Ketik /notes atau klik tombol 📒 Catatan untuk melihat semua catatan.'
            );
        }

        $notes = $this->noteRepo->findByUser($userId, 15);
        $this->lastReplyMarkup = TelegramKeyboard::notesInlineKeyboard($notes);
        if ($notes === []) {
            return ResponseFormatter::card(
                '📒 <b>Catatan Pribadi</b>',
                'Belum ada catatan tersimpan.',
                'Cara tambah cepat: ketik "Catatan: bawa jas almamater besok" atau "/note beli tinta"'
            );
        }

        $lines = [];
        foreach ($notes as $idx => $n) {
            $lines[] = ($idx + 1) . '. ' . htmlspecialchars((string) $n['content']);
        }
        return ResponseFormatter::card(
            '📒 <b>Daftar Catatan Pribadi</b>',
            implode("\n\n", $lines),
            'Tambah catatan baru: ketik "Catatan: isi catatan Anda"'
        );
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $entities
     */
    private function handleFinance(array $user, string $rawText, DateTimeImmutable $now, array $entities = []): string
    {
        if ($this->transactionRepo === null) {
            return '⚠️ Fitur keuangan belum aktif.';
        }

        $userId = (int) $user['id'];
        $chatId = (int) ($user['active_chat_id'] ?? $user['telegram_id'] ?? $userId);
        $trimmed = trim($rawText);
        $lower = mb_strtolower($trimmed);

        if ($lower === '/deltrans') {
            $deleted = $this->transactionRepo->deleteLast($userId);
            $this->lastReplyMarkup = TelegramKeyboard::financeInlineKeyboard();
            return ResponseFormatter::card(
                $deleted ? '🗑️ <b>Transaksi Terakhir Dihapus!</b>' : '⚠️ <b>Tidak Ada Transaksi</b>',
                $deleted ? 'Catatan transaksi terakhir berhasil dihapus.' : 'Belum ada transaksi untuk dihapus.'
            );
        }

        if ($lower === '/fin_add_income' || $lower === '/fin_add_expense') {
            $type = $lower === '/fin_add_income' ? 'income' : 'expense';
            $this->contextManager->startCustomContext($userId, $chatId, IntentDetector::FINANCE, ['type' => $type], 'finance_entry', $now);
            $this->lastReplyMarkup = TelegramKeyboard::financeAmountKeyboard($type);
            $label = $type === 'income' ? '💵 Pemasukan' : '💸 Pengeluaran';
            $example = $type === 'income' ? '500rb proyek desain' : '25rb makan siang';
            return ResponseFormatter::card(
                ($type === 'income' ? '➕ <b>Tambah Pemasukan</b>' : '➖ <b>Tambah Pengeluaran</b>'),
                "Silakan pilih nominal di bawah atau ketik langsung nominal & keterangannya.\n\n"
                . "Contoh: <code>{$example}</code>\n"
                . "Atau ketik nominalnya saja (misal: <code>50rb</code>) lalu pilih kategorinya.",
                "Tipe: {$label} • Ketik /batal untuk membatalkan"
            );
        }

        if (!empty($entities['amount']) && !empty($entities['type'])) {
            $type = (string) $entities['type'];
            $amount = (int) $entities['amount'];
            $description = (string) ($entities['description'] ?? ($type === 'income' ? 'Pemasukan' : 'Pengeluaran'));
            $today = $now->format('Y-m-d');
            $this->transactionRepo->create($userId, $type, $amount, $description, $today);
            $monthSum = $this->transactionRepo->getSummaryByDateRange(
                $userId,
                $now->format('Y-m-01'),
                $now->format('Y-m-t')
            );
            $this->lastReplyMarkup = TelegramKeyboard::financeInlineKeyboard();
            $icon = $type === 'income' ? '💵 Pemasukan' : '💸 Pengeluaran';
            $rp = 'Rp ' . number_format($amount, 0, ',', '.');
            $saldo = 'Rp ' . number_format($monthSum['balance'], 0, ',', '.');

            return ResponseFormatter::card(
                '💰 <b>Transaksi Dicatat!</b>',
                "{$icon}: <b>{$rp}</b>\n📝 Keterangan: " . htmlspecialchars($description)
                . "\n\n📊 Saldo Bulan Ini: <b>{$saldo}</b>"
            );
        }

        $parsed = (new FinanceParser())->parse($trimmed);
        if ($parsed !== null) {
            $today = $now->format('Y-m-d');
            $this->transactionRepo->create($userId, $parsed['type'], $parsed['amount'], $parsed['description'], $today);
            $monthSum = $this->transactionRepo->getSummaryByDateRange(
                $userId,
                $now->format('Y-m-01'),
                $now->format('Y-m-t')
            );
            $this->lastReplyMarkup = TelegramKeyboard::financeInlineKeyboard();
            $icon = $parsed['type'] === 'income' ? '💵 Pemasukan' : '💸 Pengeluaran';
            $rp = 'Rp ' . number_format($parsed['amount'], 0, ',', '.');
            $saldo = 'Rp ' . number_format($monthSum['balance'], 0, ',', '.');

            return ResponseFormatter::card(
                '💰 <b>Transaksi Dicatat!</b>',
                "{$icon}: <b>{$rp}</b>\n📝 Keterangan: " . htmlspecialchars($parsed['description'])
                . "\n\n📊 Saldo Bulan Ini: <b>{$saldo}</b>"
            );
        }

        $today = $now->format('Y-m-d');
        $todaySum = $this->transactionRepo->getSummaryByDateRange($userId, $today, $today);
        $monthSum = $this->transactionRepo->getSummaryByDateRange($userId, $now->format('Y-m-01'), $now->format('Y-m-t'));
        $recent = $this->transactionRepo->findRecent($userId, 5);

        $fmt = static fn(int $n): string => 'Rp ' . number_format($n, 0, ',', '.');
        $body = "📅 <b>Hari Ini:</b>\n"
            . '• Masuk: <b>' . $fmt($todaySum['income']) . '</b> | Keluar: <b>' . $fmt($todaySum['expense']) . "</b>\n\n"
            . "📆 <b>Bulan Ini:</b>\n"
            . '• Pemasukan: <b>' . $fmt($monthSum['income']) . "</b>\n"
            . '• Pengeluaran: <b>' . $fmt($monthSum['expense']) . "</b>\n"
            . '• Saldo Bersih: <b>' . $fmt($monthSum['balance']) . '</b>';

        if ($recent !== []) {
            $body .= "\n\n🧾 <b>5 Transaksi Terakhir:</b>";
            foreach ($recent as $t) {
                $sign = $t['type'] === 'income' ? '➕' : '➖';
                $body .= "\n{$sign} " . $fmt((int) $t['amount']) . ' — ' . htmlspecialchars((string) $t['description']);
            }
        }

        $this->lastReplyMarkup = TelegramKeyboard::financeInlineKeyboard();
        return ResponseFormatter::card(
            '💰 <b>Catatan Keuangan Pribadi</b>',
            $body,
            'Cara catat cepat: "Keluar 25rb makan siang" atau "Masuk 500rb proyek"'
        );
    }

    /**
     * @param array<string, mixed> $user
     */
    private function handleSyncIlmu(array $user, string $rawText, DateTimeImmutable $now): string
    {
        if ($this->icsSync === null) {
            return '⚠️ Layanan sync ILMU2 belum aktif.';
        }

        $userId = (int) $user['id'];
        $icsUrl = (string) ($user['ilmu_ics_url'] ?? '');

        if (preg_match('/https?:\/\/\S+/i', $rawText, $m)) {
            $icsUrl = trim($m[0]);
            $this->userRepo->setIlmuIcsUrl($userId, $icsUrl);
        }

        if ($icsUrl === '') {
            $this->lastReplyMarkup = TelegramKeyboard::classesInlineKeyboard();
            return ResponseFormatter::card(
                '🎓 <b>Hubungkan ILMU2 UPN Jatim</b>',
                "1. Login ke <code>ilmu2.upnjatim.ac.id</code>\n"
                . "2. Buka <b>Calendar → Export calendar → Get calendar URL</b>\n"
                . "3. Kirim ke sini dengan format:\n<code>/ilmu https://ilmu2.upnjatim.ac.id/calendar/export_execute.php?...</code>",
                'Setelah tersambung, semua deadline tugas/kuis ILMU2 otomatis masuk ke 📝 Tugas & Google Calendar!'
            );
        }

        try {
            $events = $this->icsSync->fetchEvents($icsUrl);
        } catch (Throwable $e) {
            return '⚠️ ' . htmlspecialchars($e->getMessage());
        }

        $imported = 0;
        $today = $now->format('Y-m-d');
        foreach ($events as $ev) {
            if ($ev['event_date'] < $today) {
                continue;
            }
            if ($this->scheduleRepo->findByIlmuUid($userId, $ev['uid']) !== null) {
                continue;
            }

            $res = $this->handleCreateSchedule($user, [
                'title' => $ev['title'],
                'category' => 'task',
                'is_recurring' => false,
                'event_date' => $ev['event_date'],
                'start_time' => $ev['start_time'],
                'end_time' => $ev['end_time'],
                'duration_minutes' => 15,
                'location' => 'ILMU2 UPN Jatim',
                'description' => trim(($ev['description'] ?? '') . "\n[ILMU:" . $ev['uid'] . ']'),
            ], false);
            if ($res !== '') {
                $imported++;
            }
        }

        $this->lastReplyMarkup = TelegramKeyboard::tasksInlineKeyboard(
            $this->scheduleRepo->findByCategory($userId, 'task', $today, 10)
        );
        return ResponseFormatter::card(
            '🎓 <b>Sinkronisasi ILMU2 Selesai!</b>',
            '• Event kalender terbaca: <b>' . count($events) . "</b>\n"
            . "• Tugas/deadline baru diimpor: <b>{$imported}</b>\n"
            . '• Pengingat: otomatis diset <b>H-1 hari &amp; H-5 jam</b>'
        );
    }

    /**
     * Group Admin moderation & invite tools (/kick, /ban, /mute, /unmute, /invite, /pin, /admins).
     *
     * @param array<string, mixed> $user
     */
    private function handleGroupAdmin(array $user, string $rawText): string
    {
        $groupChatId = $user['active_group_chat_id'] ?? null;
        if ($groupChatId === null || (int) $groupChatId >= 0) {
            return ResponseFormatter::card(
                '👮 <b>Perintah Admin Grup</b>',
                "Perintah ini hanya berlaku di dalam <b>Grup Telegram</b> (dengan bot sebagai Admin).\n\n"
                . "• Reply pesan member + ketik <code>/kick</code> (keluarkan)\n"
                . "• Reply pesan member + ketik <code>/ban</code> (blokir permanen)\n"
                . "• Reply pesan member + ketik <code>/mute</code> / <code>/unmute</code>\n"
                . "• Reply pesan + ketik <code>/pin</code> (sematkan pesan)\n"
                . "• Ketik <code>/invite</code> (buat link undangan untuk tambah member)\n"
                . "• Ketik <code>/admins</code> (lihat daftar admin grup)"
            );
        }

        if ($this->telegramClient === null) {
            return '⚠️ Telegram client tidak tersedia.';
        }

        $gid = (int) $groupChatId;
        $senderTgId = (int) ($user['telegram_user_id'] ?? 0);

        // Verify sender is Group Admin/Creator OR Bot Owner
        $isAllowed = $this->isOwner($user);
        if (!$isAllowed && $senderTgId > 0) {
            try {
                $member = $this->telegramClient->getChatMember($gid, $senderTgId);
                $status = (string) ($member['result']['status'] ?? '');
                $isAllowed = in_array($status, ['creator', 'administrator'], true);
            } catch (Throwable) {
                $isAllowed = false;
            }
        }

        if (!$isAllowed) {
            return '⛔ Hanya <b>Admin Grup</b> atau <b>Owner</b> yang bisa menjalankan perintah ini.';
        }

        $cmd = mb_strtolower(trim(explode(' ', trim($rawText))[0]));
        $this->lastReplyMarkup = TelegramKeyboard::groupAdminInlineKeyboard();

        try {
            if ($cmd === '/invite' || str_contains(mb_strtolower($rawText), 'link undangan')) {
                $res = $this->telegramClient->createChatInviteLink($gid, 'Undangan Bot');
                $link = $res['result']['invite_link'] ?? null;
                if (!$link) {
                    return '⚠️ Gagal membuat link undangan. Pastikan bot memiliki hak <b>Invite Users via Link</b> sebagai Admin.';
                }
                return ResponseFormatter::card(
                    '🔗 <b>Link Undangan Grup</b>',
                    "Bagikan link ini untuk menambahkan member baru ke grup:\n\n{$link}"
                );
            }

            if ($cmd === '/admins' || str_contains(mb_strtolower($rawText), 'admin grup')) {
                $res = $this->telegramClient->getChatAdministrators($gid);
                $admins = $res['result'] ?? [];
                $lines = [];
                foreach ($admins as $idx => $a) {
                    $u = $a['user'] ?? [];
                    $name = htmlspecialchars((string) ($u['first_name'] ?? $u['username'] ?? 'Admin'));
                    $role = ($a['status'] ?? '') === 'creator' ? '👑 Creator' : '🛡️ Admin';
                    $lines[] = ($idx + 1) . ". {$role} — <b>{$name}</b>";
                }
                return ResponseFormatter::card('👮 <b>Daftar Admin Grup</b>', implode("\n", $lines));
            }

            if ($cmd === '/pin') {
                if ($this->replyMessageId <= 0) {
                    return '📌 <b>Reply</b> pesan yang ingin di-pin lalu ketik <code>/pin</code>.';
                }
                $res = $this->telegramClient->pinChatMessage($gid, $this->replyMessageId);
                return !empty($res['ok']) ? '📌 Pesan berhasil di-pin!' : '⚠️ Gagal pin pesan. Pastikan bot Admin dengan izin Pin Messages.';
            }

            // /kick, /ban, /mute, /unmute require replying to target member (or passing numeric user_id)
            $targetId = $this->replyUserId;
            $targetName = htmlspecialchars($this->replyUserName ?: 'Member');
            if ($targetId <= 0 && preg_match('/\b(\d{5,15})\b/', $rawText, $m)) {
                $targetId = (int) $m[1];
                $targetName = "User <code>{$targetId}</code>";
            }
            if ($targetId <= 0) {
                return "⚠️ <b>Reply</b> ke pesan member yang ingin ditindak lalu ketik <code>{$cmd}</code>.";
            }

            if ($cmd === '/kick') {
                $res = $this->telegramClient->banChatMember($gid, $targetId);
                if (!empty($res['ok'])) {
                    $this->telegramClient->unbanChatMember($gid, $targetId, true);
                    return "👢 <b>{$targetName}</b> telah dikeluarkan (kick) dari grup.";
                }
                return '⚠️ Gagal kick member: ' . htmlspecialchars((string) ($res['description'] ?? 'Pastikan bot Admin & target bukan Admin.'));
            }

            if ($cmd === '/ban') {
                $res = $this->telegramClient->banChatMember($gid, $targetId);
                return !empty($res['ok'])
                    ? "🚫 <b>{$targetName}</b> telah di-ban dari grup."
                    : '⚠️ Gagal ban member: ' . htmlspecialchars((string) ($res['description'] ?? 'Pastikan bot Admin.'));
            }

            if ($cmd === '/mute') {
                $res = $this->telegramClient->restrictChatMember($gid, $targetId, false);
                return !empty($res['ok'])
                    ? "🔇 <b>{$targetName}</b> telah di-mute (tidak bisa mengirim pesan)."
                    : '⚠️ Gagal mute member: ' . htmlspecialchars((string) ($res['description'] ?? 'Pastikan bot Admin.'));
            }

            if ($cmd === '/unmute') {
                $res = $this->telegramClient->restrictChatMember($gid, $targetId, true);
                return !empty($res['ok'])
                    ? "🔊 <b>{$targetName}</b> sudah di-unmute (bisa mengirim pesan lagi)."
                    : '⚠️ Gagal unmute member: ' . htmlspecialchars((string) ($res['description'] ?? 'Pastikan bot Admin.'));
            }
        } catch (Throwable $e) {
            return '⚠️ Error Admin Grup: ' . htmlspecialchars($e->getMessage());
        }

        return ResponseFormatter::card(
            '👮 <b>Panel Admin Grup</b>',
            "Gunakan perintah berikut di grup:\n"
            . "• Reply pesan + <code>/kick</code>\n"
            . "• Reply pesan + <code>/ban</code>\n"
            . "• Reply pesan + <code>/mute</code> / <code>/unmute</code>\n"
            . "• Reply pesan + <code>/pin</code>\n"
            . "• <code>/invite</code> — Buat link undangan\n"
            . "• <code>/admins</code> — Daftar admin grup"
        );
    }

    /**
     * Pull events from Google Calendar into local MySQL without creating duplicates.
     */
    private function pullFromGoogle(int $userId, string $startDate, string $endDate, DateTimeImmutable $now): int
    {
        try {
            $events = $this->googleCalendar->listEvents($userId, $startDate, $endDate);
        } catch (Throwable) {
            return 0;
        }

        $imported = 0;
        foreach ($events as $ev) {
            $existing = $this->scheduleRepo->findByGoogleEventId($userId, $ev['google_event_id'])
                ?? $this->scheduleRepo->findDuplicate($userId, $ev['title'], $ev['event_date'], $ev['start_time']);
            if ($existing !== null) {
                $upd = [
                    'title' => $ev['title'],
                    'description' => $ev['description'],
                    'location' => $ev['location'],
                    'event_date' => $ev['event_date'],
                    'start_time' => $ev['start_time'],
                    'end_time' => $ev['end_time'],
                    'duration_minutes' => $ev['duration_minutes'],
                    'sync_status' => 'synced',
                ];
                if (empty($existing['google_event_id'])) {
                    $upd['google_event_id'] = $ev['google_event_id'];
                }
                $this->scheduleRepo->update((int) $existing['id'], $userId, $upd);
                continue;
            }

            $scheduleId = $this->scheduleRepo->create([
                'user_id' => $userId,
                'title' => $ev['title'],
                'description' => $ev['description'],
                'location' => $ev['location'],
                'event_date' => $ev['event_date'],
                'start_time' => $ev['start_time'],
                'end_time' => $ev['end_time'],
                'duration_minutes' => $ev['duration_minutes'],
                'reminder_minutes' => $this->defaultReminderMinutes,
                'google_event_id' => $ev['google_event_id'],
                'sync_status' => 'synced',
                'status' => 'active',
            ]);

            $eventStart = new DateTimeImmutable("{$ev['event_date']} {$ev['start_time']}", $this->timezone);
            foreach ($this->buildReminderTimes($eventStart, null, $now) as $remindAt) {
                $this->reminderRepo->create($scheduleId, $userId, $remindAt);
            }

            $imported++;
        }

        return $imported;
    }

    /**
     * Build reminder timestamps: always H-1 day (24h) and H-5 hours before event start,
     * plus optional custom reminder minutes if specified.
     *
     * @return list<string>
     */
    private function buildReminderTimes(DateTimeImmutable $eventStart, ?int $customMinutes, DateTimeImmutable $now): array
    {
        $times = [];

        $h1 = $eventStart->modify('-1 day');
        if ($h1 > $now) {
            $times[] = $h1->format('Y-m-d H:i:s');
        }

        $h5 = $eventStart->modify('-5 hours');
        if ($h5 > $now) {
            $times[] = $h5->format('Y-m-d H:i:s');
        }

        if ($customMinutes !== null) {
            $custom = $eventStart->modify("-{$customMinutes} minutes");
            if ($custom >= $now) {
                $times[] = $custom->format('Y-m-d H:i:s');
            }
        }

        // If event is less than 5 hours away and no reminder was scheduled yet, remind 15m before (or now)
        if ($times === [] && $eventStart > $now) {
            $fallback = $eventStart->modify('-15 minutes');
            $times[] = ($fallback > $now ? $fallback : $now)->format('Y-m-d H:i:s');
        }

        return array_values(array_unique($times));
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function formatScheduleList(string $header, array $items, bool $showDate): string
    {
        $now = new DateTimeImmutable('now', $this->timezone);
        $lines = [];
        foreach ($items as $idx => $item) {
            $num = $idx + 1;
            $icon = match ($item['category'] ?? 'schedule') {
                'task' => '📝 ',
                'class' => '🎓 ',
                default => ResponseFormatter::timePeriodIcon((string) $item['start_time']) . ' ',
            };
            $time = substr((string) $item['start_time'], 0, 5) . ' - ' . substr((string) $item['end_time'], 0, 5);
            $datePrefix = $showDate ? $this->formatDateIndonesian((string) $item['event_date']) . ' • ' : '';
            $badge = ($item['category'] ?? 'schedule') === 'task'
                ? ' (' . ResponseFormatter::urgencyBadge((string) $item['event_date'], $now) . ')'
                : '';
            $loc = !empty($item['location']) ? "\n   📍 " . htmlspecialchars((string) $item['location']) : '';
            $lines[] = "{$num}. {$icon}<b>" . htmlspecialchars((string) $item['title']) . "</b>{$badge}\n   🕒 {$datePrefix}{$time} WIB{$loc}";
        }

        return ResponseFormatter::card($header, implode("\n\n", $lines));
    }

    private function formatDateIndonesian(string $isoDate): string
    {
        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $dt = new DateTimeImmutable($isoDate, $this->timezone);
        $dayName = $days[(int) $dt->format('w')];
        $monthName = $months[(int) $dt->format('n')];
        return "{$dayName}, " . $dt->format('j') . " {$monthName} " . $dt->format('Y');
    }

    private function buildHelpMessage(?string $firstName, bool $isOwner = false): string
    {
        $greet = $firstName ? 'Halo <b>' . htmlspecialchars($firstName) . '</b>! ' : 'Halo! ';
        $roleTag = $isOwner ? '👑 <b>Role: Owner</b>' : '👤 <b>Role: User</b>';
        $body = $greet . "Saya <b>Fernova AI Secretary</b> ({$roleTag}).\n\n"
            . "🗣️ <b>Contoh Perintah Alami:</b>\n"
            . "• <i>\"Deadline tugas Statkom besok jam 23:59\"</i>\n"
            . "• <i>\"Setiap hari Senin jam 08:00 kuliah AI di Ruang B201\"</i>\n"
            . "• <i>\"Tugas Statkom sudah selesai\"</i>\n"
            . "• <i>\"Catatan: bawa jas almamater besok\"</i>\n"
            . "• <i>\"Besok jam 10 pagi ada rapat proyek\"</i>\n"
            . "• 📷 <i>Kirim foto jadwal KRS untuk impor otomatis!</i>";

        $footer = 'Gunakan tombol cepat di bawah pesan atau menu tombol di bawah layar.';
        return ResponseFormatter::card('✨ <b>Fernova Personal AI Assistant</b>', $body, $footer);
    }

    /**
     * @param array<string, mixed> $entities
     */
    private function logActivity(int $userId, string $rawMessage, string $intent, array $entities): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO activity_logs (user_id, raw_message, detected_intent, extracted_entities)
                 VALUES (:user_id, :raw, :intent, :entities)'
            );
            $stmt->execute([
                'user_id' => $userId,
                'raw' => $rawMessage,
                'intent' => $intent,
                'entities' => json_encode($entities, JSON_UNESCAPED_UNICODE),
            ]);
        } catch (Throwable) {
            // Non-blocking audit log
        }
    }
}
