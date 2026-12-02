<?php

declare(strict_types=1);

namespace App\NLP;

/**
 * Loads and applies the extensible Indonesian synonym dictionary.
 */
final class SynonymDictionary
{
    /** @var array<string, list<string>> */
    private array $phrases;

    /** @var array<string, string> */
    private array $wordMap = [];

    /** @var list<string> */
    private array $activityNouns;

    public function __construct(?array $dictionary = null)
    {
        if ($dictionary === null) {
            $path = dirname(__DIR__, 2) . '/config/synonyms.php';
            $dictionary = file_exists($path) ? require $path : [];
        }

        $this->phrases = $dictionary['phrases'] ?? [];
        $this->activityNouns = $dictionary['activity_nouns'] ?? [];

        foreach (($dictionary['words'] ?? []) as $canonical => $synonyms) {
            $this->wordMap[$canonical] = $canonical;
            foreach ($synonyms as $synonym) {
                $this->wordMap[mb_strtolower($synonym)] = $canonical;
            }
        }
    }

    /**
     * Replace multi-word phrases and single-word synonyms with canonical forms.
     */
    public function apply(string $text): string
    {
        $result = $text;

        // 1. Replace multi-word phrases (longest first to avoid partial overlaps)
        $replacements = [];
        foreach ($this->phrases as $canonical => $synonyms) {
            foreach ($synonyms as $synonym) {
                $replacements[$synonym] = $canonical;
            }
        }
        uksort($replacements, static fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($replacements as $synonym => $canonical) {
            $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($synonym, '/') . '(?![\p{L}\p{N}])/iu';
            $result = preg_replace($pattern, $canonical, $result) ?? $result;
        }

        // 2. Replace single-word synonyms
        $tokens = preg_split('/(\s+)/u', $result, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($tokens === false) {
            return $result;
        }

        foreach ($tokens as &$token) {
            $trimmed = trim($token);
            if ($trimmed === '') {
                continue;
            }
            $lower = mb_strtolower($trimmed);
            if (isset($this->wordMap[$lower])) {
                $token = $this->wordMap[$lower];
            }
        }

        return implode('', $tokens);
    }

    public function addWordSynonym(string $canonical, string $synonym): void
    {
        $this->wordMap[mb_strtolower($synonym)] = mb_strtolower($canonical);
    }

    /**
     * @return list<string>
     */
    public function getActivityNouns(): array
    {
        return $this->activityNouns;
    }
}
