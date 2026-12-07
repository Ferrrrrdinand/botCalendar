<?php

declare(strict_types=1);

namespace App\NLP;

/**
 * Rule-based Indonesian Finance/Transaction parser.
 * Recognizes: "Keluar 25rb makan siang", "Beli kopi 18.000", "Masuk 500rb proyek", "Gaji 3jt".
 */
final class FinanceParser
{
    /**
     * @return ?array{type: 'income'|'expense', amount: int, description: string}
     */
    public function parse(string $input): ?array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $input));
        $lower = mb_strtolower($text);

        $isIncome = (bool) preg_match('/\b(masuk|pemasukan|terima|dapat|gaji|bonus|transfer masuk|income|jual)\b/u', $lower);
        $isExpense = (bool) preg_match('/\b(keluar|pengeluaran|beli|bayar|jajan|makan|minum|ongkir|bensin|parkir|belanja|expense)\b/u', $lower);

        if (!$isIncome && !$isExpense) {
            return null;
        }

        // Do not misinterpret schedule reminders or clock times as financial transactions
        if (preg_match('/\b(ingatkan|reminder|jadwal|setiap\s+tanggal)\b/u', $lower)) {
            return null;
        }

        // Extract amount: e.g. Rp 25.000, 25rb, 25k, 1.5jt, 150.000, 25000
        if (!preg_match('/(?:rp\.?\s*)?(\d+(?:[.,]\d{1,3})*)\s*(rb|ribu|k|jt|juta)?\b/iu', $lower, $m)) {
            return null;
        }

        $rawNum = $m[1];
        $unit = mb_strtolower($m[2] ?? '');
        $hasRp = str_contains(mb_strtolower($m[0]), 'rp');

        if ($unit === 'jt' || $unit === 'juta') {
            $num = (float) str_replace(',', '.', $rawNum);
            $amount = (int) round($num * 1000000);
        } elseif ($unit === 'rb' || $unit === 'ribu' || $unit === 'k') {
            $num = (float) str_replace(',', '.', $rawNum);
            $amount = (int) round($num * 1000);
        } else {
            // Strip thousand separators (25.000 or 25,000)
            $amount = (int) preg_replace('/[.,]/', '', $rawNum);
            // Bare small numbers without unit/Rp (e.g. "jam 8") are not Rupiah amounts
            if (!$hasRp && $amount < 100) {
                return null;
            }
        }

        if ($amount <= 0) {
            return null;
        }

        // Extract description by stripping amount & leading verb
        $desc = (string) preg_replace('/\b' . preg_quote($m[0], '/') . '\b/iu', '', $text, 1);
        $desc = (string) preg_replace('/^(?:\/keuangan|\/catat|catat|tolong\s+catat)?\s*(?:uang\s+)?(?:keluar|pengeluaran|masuk|pemasukan)?\s*/iu', '', trim($desc));
        $desc = trim((string) preg_replace('/\s+/u', ' ', $desc), " \t\n\r\0\x0B,-:");
        if ($desc === '') {
            $desc = $isIncome ? 'Pemasukan' : 'Pengeluaran';
        }

        return [
            'type' => $isIncome && !$isExpense ? 'income' : 'expense',
            'amount' => $amount,
            'description' => mb_strtoupper(mb_substr($desc, 0, 1)) . mb_substr($desc, 1),
        ];
    }

    /**
     * Parse amount + optional description when user is already inside a Finance context.
     *
     * @return ?array{amount: int, description: ?string}
     */
    public function parseEntryWithKnownType(string $input): ?array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $input));
        $lower = mb_strtolower($text);

        if (!preg_match('/(?:rp\.?\s*)?(\d+(?:[.,]\d{1,3})*)\s*(rb|ribu|k|jt|juta)?\b/iu', $lower, $m)) {
            return null;
        }

        $rawNum = $m[1];
        $unit = mb_strtolower($m[2] ?? '');
        if ($unit === 'jt' || $unit === 'juta') {
            $amount = (int) round((float) str_replace(',', '.', $rawNum) * 1000000);
        } elseif ($unit === 'rb' || $unit === 'ribu' || $unit === 'k') {
            $amount = (int) round((float) str_replace(',', '.', $rawNum) * 1000);
        } else {
            $amount = (int) preg_replace('/[.,]/', '', $rawNum);
        }

        if ($amount <= 0) {
            return null;
        }

        $desc = trim((string) preg_replace('/' . preg_quote($m[0], '/') . '/iu', '', $text, 1), " \t\n\r\0\x0B,-:");
        return [
            'amount' => $amount,
            'description' => $desc !== '' ? (mb_strtoupper(mb_substr($desc, 0, 1)) . mb_substr($desc, 1)) : null,
        ];
    }
}
