<?php

declare(strict_types=1);

namespace App\NLP;

use DateTimeImmutable;

/**
 * Main Rule-Based NLP Engine orchestrator.
 */
final class NlpEngine
{
    private TextNormalizer $normalizer;
    private IntentDetector $intentDetector;
    private EntityExtractor $entityExtractor;

    public function __construct(
        ?SynonymDictionary $synonyms = null,
        string $timezone = 'Asia/Jakarta'
    ) {
        $dict = $synonyms ?? new SynonymDictionary();
        $this->normalizer = new TextNormalizer($dict);
        $this->intentDetector = new IntentDetector($dict);
        $this->entityExtractor = new EntityExtractor(
            new DateParser($timezone),
            new TimeParser($timezone)
        );
    }

    /**
     * Analyze raw user message locally without external AI APIs.
     *
     * @return array{
     *   original: string,
     *   normalized: string,
     *   intent: string,
     *   entities: array{
     *     title: ?string,
     *     event_date: ?string,
     *     end_date: ?string,
     *     start_time: ?string,
     *     end_time: ?string,
     *     duration_minutes: ?int,
     *     location: ?string,
     *     description: ?string,
     *     reminder_minutes: ?int
     *   }
     * }
     */
    public function analyze(string $message, ?DateTimeImmutable $reference = null): array
    {
        $norm = $this->normalizer->normalize($message);
        $intent = $this->intentDetector->detect($norm['normalized'], $norm['original']);
        $entities = $this->entityExtractor->extract($norm, $intent, $reference);

        return [
            'original' => $norm['original'],
            'normalized' => $norm['normalized'],
            'intent' => $intent,
            'entities' => $entities,
        ];
    }

    /**
     * Parse only date/time/entities for a follow-up context answer (e.g., "Jam 10 pagi").
     *
     * @return array<string, mixed>
     */
    public function extractEntitiesOnly(string $message, string $contextIntent, ?DateTimeImmutable $reference = null): array
    {
        $norm = $this->normalizer->normalize($message);
        return $this->entityExtractor->extract($norm, $contextIntent, $reference);
    }
}
