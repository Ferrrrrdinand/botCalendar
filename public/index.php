<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok' => true,
    'service' => 'Personal AI Secretary Telegram Bot',
    'status' => 'running',
    'timezone' => 'Asia/Jakarta',
], JSON_PRETTY_PRINT);
