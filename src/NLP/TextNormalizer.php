<?php

declare(strict_types=1);

namespace App\NLP;

/**
 * Component A: Text Normalization.
 *
 * - Converts text to lowercase for analysis
 * - Removes unnecessary punctuation/noise characters
 * - Normalizes Indonesian time notation variations (e.g., 10.30 -> 10:30)
 * - Applies SynonymDictionary
 * - Preserves original text for activity title extraction
 */
final class TextNormalizer
{
    private SynonymDictionary $synonyms;

    public function __construct(?SynonymDictionary $synonyms = null)
    {
        $this->synonyms = $synonyms ?? new SynonymDictionary();
    }

    /**
     * @return array{
     *   original: string,
     *   cleaned: string,
     *   normalized: string,
     *   tokens: list<string>
     * }
     */
    public function normalize(string $input): array
    {
        // Preserve original text (trimmed, single spaces) for activity title
        $original = trim((string) preg_replace('/\s+/u', ' ', $input));

        // Lowercase for analysis
        $lower = mb_strtolower($original);

        // Normalize common time abbreviations like "pkl." or "pk." before stripping dots
        $lower = (string) preg_replace('/\b(pkl|pk|pukul)\.\s*/iu', 'jam ', $lower);
        $lower = (string) preg_replace('/\b(stgh|set)\.\s*/iu', 'setengah ', $lower);
        $lower = (string) preg_replace('/\bs\/d\b/iu', 'sampai', $lower);

        // Convert HH.MM time format (e.g., 10.30, 7.15) into HH:MM
        $lower = (string) preg_replace('/(?<!\d)(\d{1,2})\.(\d{2})(?!\d)/u', '$1:$2', $lower);

        // Remove unnecessary punctuation while keeping :, -, /, @, # and alphanumeric/spaces
        $cleaned = (string) preg_replace('/[^\p{L}\p{N}\s:\-\/@#]/u', ' ', $lower);
        $cleaned = trim((string) preg_replace('/\s+/u', ' ', $cleaned));

        // Apply Indonesian synonym dictionary
        $normalized = $this->synonyms->apply($cleaned);
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $normalized));

        $tokens = $normalized === '' ? [] : (preg_split('/\s+/u', $normalized) ?: []);

        return [
            'original' => $original,
            'cleaned' => $cleaned,
            'normalized' => $normalized,
            'tokens' => $tokens,
        ];
    }
}
