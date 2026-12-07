<?php

declare(strict_types=1);

namespace App\Service;

use App\NLP\FinanceParser;
use App\NLP\IntentDetector;
use App\NLP\NlpEngine;
use App\Repository\ContextRepository;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Component G: Context Manager.
 *
 * Manages multi-turn conversations persisted in MySQL, e.g.:
 * User: "Besok saya ada rapat."
 * Bot:  "Jam berapa rapatnya?"
 * User: "Jam 10 pagi"
 * -> Merges into complete CREATE_SCHEDULE payload.
 */
final class ContextManager
{
    private DateTimeZone $timezone;

    public function __construct(
        private ContextRepository $contextRepo,
        private NlpEngine $nlp,
        private int $ttlMinutes = 15,
        string $timezone = 'Asia/Jakarta'
    ) {
        $this->timezone = new DateTimeZone($timezone);
    }

    /**
     * Check if user has an active pending context and resolve their follow-up message.
     *
     * @return ?array{
     *   status: 'completed'|'needs_more'|'cancelled',
     *   intent: string,
     *   entities: array<string, mixed>,
     *   prompt: ?string
     * }
     */
    public function handleFollowUp(int $userId, int $chatId, string $message, ?DateTimeImmutable $reference = null): ?array
    {
        $now = $reference ?? new DateTimeImmutable('now', $this->timezone);
        $context = $this->contextRepo->getActive($userId, $chatId, $now->format('Y-m-d H:i:s'));
        if ($context === null) {
            return null;
        }

        $trimmed = mb_strtolower(trim($message));
        if (in_array($trimmed, ['batal', 'cancel', 'tidak jadi', 'gak jadi', 'ga jadi', '/cancel'], true)) {
            $this->contextRepo->clear($userId, $chatId);
            return [
                'status' => 'cancelled',
                'intent' => $context['intent'],
                'entities' => [],
                'prompt' => 'Baik, proses sebelumnya sudah dibatalkan.',
            ];
        }

        $pending = $context['pending_entities'];
        $awaiting = $context['awaiting_field'];

        // Handle multi-turn Finance entry (amount -> description)
        if ($context['intent'] === IntentDetector::FINANCE) {
            if ($awaiting === 'finance_entry') {
                $parsed = (new FinanceParser())->parseEntryWithKnownType($message);
                if ($parsed === null) {
                    return [
                        'status' => 'needs_more',
                        'intent' => IntentDetector::FINANCE,
                        'entities' => $pending,
                        'awaiting_field' => 'finance_entry',
                        'prompt' => '⚠️ Format nominal belum terbaca. Ketik misalnya <code>25rb makan siang</code> atau pilih tombol nominal.',
                    ];
                }
                $pending['amount'] = $parsed['amount'];
                if ($parsed['description'] !== null) {
                    $pending['description'] = $parsed['description'];
                    $this->contextRepo->clear($userId, $chatId);
                    return [
                        'status' => 'completed',
                        'intent' => IntentDetector::FINANCE,
                        'entities' => $pending,
                        'awaiting_field' => null,
                        'prompt' => null,
                    ];
                }
                $expiresAt = $now->modify("+{$this->ttlMinutes} minutes")->format('Y-m-d H:i:s');
                $this->contextRepo->upsert($userId, $chatId, IntentDetector::FINANCE, $pending, 'finance_desc', $expiresAt);
                $rp = 'Rp ' . number_format($parsed['amount'], 0, ',', '.');
                return [
                    'status' => 'needs_more',
                    'intent' => IntentDetector::FINANCE,
                    'entities' => $pending,
                    'awaiting_field' => 'finance_desc',
                    'prompt' => "📝 <b>Keterangan untuk {$rp}?</b>\n<i>Ketik keterangannya atau pilih kategori di bawah:</i>",
                ];
            }

            if ($awaiting === 'finance_desc') {
                $pending['description'] = trim($message);
                $this->contextRepo->clear($userId, $chatId);
                return [
                    'status' => 'completed',
                    'intent' => IntentDetector::FINANCE,
                    'entities' => $pending,
                    'awaiting_field' => null,
                    'prompt' => null,
                ];
            }
        }

        $extracted = $this->nlp->extractEntitiesOnly($message, $context['intent'], $now);

        // Merge newly extracted entities into pending entities
        foreach (['event_date', 'start_time', 'end_time', 'duration_minutes', 'location', 'description', 'reminder_minutes'] as $field) {
            if (!empty($extracted[$field])) {
                $pending[$field] = $extracted[$field];
            }
        }

        // If we were specifically awaiting title and extractor returned null, use raw trimmed message
        if ($awaiting === 'title') {
            $pending['title'] = $extracted['title'] ?? trim($message);
        } elseif (empty($pending['title']) && !empty($extracted['title'])) {
            $pending['title'] = $extracted['title'];
        }

        // Check if required fields are now complete
        $missing = $this->findMissingField($context['intent'], $pending);
        if ($missing !== null) {
            $expiresAt = $now->modify("+{$this->ttlMinutes} minutes")->format('Y-m-d H:i:s');
            $this->contextRepo->upsert($userId, $chatId, $context['intent'], $pending, $missing, $expiresAt);

            return [
                'status' => 'needs_more',
                'intent' => $context['intent'],
                'entities' => $pending,
                'awaiting_field' => $missing,
                'prompt' => $this->buildQuestion($missing, $pending),
            ];
        }

        $this->contextRepo->clear($userId, $chatId);
        return [
            'status' => 'completed',
            'intent' => $context['intent'],
            'entities' => $pending,
            'awaiting_field' => null,
            'prompt' => null,
        ];
    }

    /**
     * Save a new context when a message is missing required entities.
     *
     * @param array<string, mixed> $entities
     * @return ?array{awaiting_field: string, prompt: string}
     */
    public function startContextWithField(
        int $userId,
        int $chatId,
        string $intent,
        array $entities,
        ?DateTimeImmutable $reference = null
    ): ?array {
        $missing = $this->findMissingField($intent, $entities);
        if ($missing === null) {
            return null;
        }

        $now = $reference ?? new DateTimeImmutable('now', $this->timezone);
        $expiresAt = $now->modify("+{$this->ttlMinutes} minutes")->format('Y-m-d H:i:s');
        $this->contextRepo->upsert($userId, $chatId, $intent, $entities, $missing, $expiresAt);

        return [
            'awaiting_field' => $missing,
            'prompt' => $this->buildQuestion($missing, $entities),
        ];
    }

    /**
     * @param array<string, mixed> $entities
     */
    public function startContext(
        int $userId,
        int $chatId,
        string $intent,
        array $entities,
        ?DateTimeImmutable $reference = null
    ): ?string {
        $res = $this->startContextWithField($userId, $chatId, $intent, $entities, $reference);
        return $res['prompt'] ?? null;
    }

    /**
     * @param array<string, mixed> $pendingEntities
     */
    public function startCustomContext(
        int $userId,
        int $chatId,
        string $intent,
        array $pendingEntities,
        string $awaitingField,
        ?DateTimeImmutable $reference = null
    ): void {
        $now = $reference ?? new DateTimeImmutable('now', $this->timezone);
        $expiresAt = $now->modify("+{$this->ttlMinutes} minutes")->format('Y-m-d H:i:s');
        $this->contextRepo->upsert($userId, $chatId, $intent, $pendingEntities, $awaitingField, $expiresAt);
    }

    public function clear(int $userId, int $chatId): void
    {
        $this->contextRepo->clear($userId, $chatId);
    }

    /**
     * @param array<string, mixed> $entities
     */
    private function findMissingField(string $intent, array $entities): ?string
    {
        if (!in_array($intent, [IntentDetector::CREATE_SCHEDULE, IntentDetector::SET_REMINDER], true)) {
            return null;
        }

        if (empty($entities['title'])) {
            return 'title';
        }
        if (empty($entities['event_date'])) {
            return 'event_date';
        }
        // For task deadlines, start_time can default to 23:59:00 without asking
        if (empty($entities['start_time']) && ($entities['category'] ?? 'schedule') !== 'task') {
            return 'start_time';
        }

        return null;
    }

    /**
     * @param array<string, mixed> $entities
     */
    private function buildQuestion(string $missingField, array $entities): string
    {
        $title = $entities['title'] ?? 'kegiatan ini';

        return match ($missingField) {
            'title' => 'Apa nama kegiatan atau jadwalnya?',
            'event_date' => "Tanggal berapa {$title} dilaksanakan? (contoh: besok, senin depan, atau 15 Desember)",
            'start_time' => "Jam berapa {$title}?",
            default => 'Bisa lengkapi detail jadwalnya?',
        };
    }
}
