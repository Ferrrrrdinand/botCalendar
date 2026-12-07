<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;

/**
 * Pure OCR service (NO LLM / NO generative AI API).
 * Prefers local Tesseract OCR binary if available on the server,
 * with fallback to OCR.space free table-OCR endpoint for shared hosting.
 */
final class OcrService
{
    public function __construct(private string $ocrSpaceApiKey = 'helloworld')
    {
    }

    public function extractTextFromImageBytes(string $imageBytes, string $extension = 'jpg'): string
    {
        if ($imageBytes === '') {
            throw new RuntimeException('File gambar kosong.');
        }

        // 1. Try local Tesseract OCR if exec() and tesseract binary exist
        $localText = $this->tryLocalTesseract($imageBytes, $extension);
        if ($localText !== null && trim($localText) !== '') {
            return $localText;
        }

        // 2. Fallback to pure OCR engine (OCR.space) for shared hosting without Tesseract
        return $this->callOcrSpace($imageBytes, $extension);
    }

    private function tryLocalTesseract(string $imageBytes, string $extension): ?string
    {
        if (!function_exists('exec')) {
            return null;
        }

        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (in_array('exec', $disabled, true)) {
            return null;
        }

        $whichOut = [];
        $code = 1;
        @exec('command -v tesseract 2>/dev/null', $whichOut, $code);
        if ($code !== 0 || empty($whichOut[0])) {
            return null;
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'ocr_') . '.' . $extension;
        if (@file_put_contents($tmpFile, $imageBytes) === false) {
            return null;
        }

        $outLines = [];
        $retCode = 1;
        @exec('tesseract ' . escapeshellarg($tmpFile) . ' stdout --psm 6 2>/dev/null', $outLines, $retCode);
        @unlink($tmpFile);

        if ($retCode !== 0 || $outLines === []) {
            return null;
        }

        return implode("\n", $outLines);
    }

    private function callOcrSpace(string $imageBytes, string $extension): string
    {
        $mime = match (strtolower($extension)) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        $base64 = 'data:' . $mime . ';base64,' . base64_encode($imageBytes);

        $ch = curl_init('https://api.ocr.space/parse/image');
        if ($ch === false) {
            throw new RuntimeException('Gagal menginisialisasi cURL OCR.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'apikey: ' . ($this->ocrSpaceApiKey !== '' ? $this->ocrSpaceApiKey : 'helloworld'),
            ],
            CURLOPT_POSTFIELDS => [
                'base64Image' => $base64,
                'language' => 'eng',
                'isTable' => 'true',
                'OCREngine' => '2',
                'scale' => 'true',
            ],
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('OCR gagal menghubungi layanan pembaca gambar: ' . $err);
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded) || !empty($decoded['IsErroredOnProcessing'])) {
            $errMsg = is_array($decoded['ErrorMessage'] ?? null)
                ? implode('; ', $decoded['ErrorMessage'])
                : ($decoded['ErrorMessage'] ?? 'OCR gagal memproses gambar.');
            throw new RuntimeException((string) $errMsg);
        }

        $texts = [];
        foreach (($decoded['ParsedResults'] ?? []) as $res) {
            if (!empty($res['ParsedText'])) {
                $texts[] = (string) $res['ParsedText'];
            }
        }

        return trim(implode("\n", $texts));
    }
}
