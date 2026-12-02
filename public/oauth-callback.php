<?php

declare(strict_types=1);

/**
 * Google OAuth 2.0 Callback Endpoint.
 * URL: https://yourdomain.com/.../public/oauth-callback.php
 */

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Container;
use App\Repository\UserRepository;

header('Content-Type: text/html; charset=utf-8');

$code = $_GET['code'] ?? '';
$state = $_GET['state'] ?? '';
$error = $_GET['error'] ?? '';

if ($error !== '') {
    http_response_code(400);
    echo '<h2>Otorisasi Google Dibatalkan</h2><p>Alasan: ' . htmlspecialchars((string) $error) . '</p>';
    exit;
}

if ($code === '' || $state === '') {
    http_response_code(400);
    echo '<h2>Parameter Tidak Lengkap</h2><p>Kode otorisasi atau state tidak ditemukan.</p>';
    exit;
}

try {
    $container = new Container();
    $googleCalendar = $container->googleCalendar();
    $userId = $googleCalendar->handleCallback((string) $code, (string) $state);

    $userRepo = new UserRepository($container->pdo());
    $user = $userRepo->findById($userId);

    if ($user !== null) {
        $msg = "✅ <b>Google Calendar Berhasil Terhubung!</b>\n\nSemua jadwal baru Anda sekarang otomatis tersinkronisasi ke Google Calendar. Ketik /sync kapan saja untuk menyinkronkan jadwal lama.";
        if (!empty($user['chat_id'])) {
            try {
                $container->telegram()->sendMessage((int) $user['chat_id'], $msg);
            } catch (Throwable) {
            }
        }
        if (!empty($user['whatsapp_phone']) && $container->whatsapp()->isConfigured()) {
            try {
                $container->whatsapp()->sendTextMessage((string) $user['whatsapp_phone'], $msg);
            } catch (Throwable) {
            }
        }
    }

    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Google Calendar Terhubung</title></head>'
        . '<body style="font-family:sans-serif;max-width:520px;margin:60px auto;text-align:center;">'
        . '<h2>✅ Google Calendar Berhasil Terhubung!</h2>'
        . '<p>Anda dapat menutup halaman ini dan kembali ke Telegram Bot.</p>'
        . '</body></html>';
} catch (Throwable $e) {
    http_response_code(400);
    echo '<h2>❌ Gagal Menghubungkan Google Calendar</h2><p>' . htmlspecialchars($e->getMessage()) . '</p>';
}
