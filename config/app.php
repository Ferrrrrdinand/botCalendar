<?php

declare(strict_types=1);

return [
    'app' => [
        'env' => getenv('APP_ENV') ?: 'production',
        'debug' => filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN),
        'timezone' => getenv('APP_TIMEZONE') ?: 'Asia/Jakarta',
        'base_url' => rtrim(getenv('APP_BASE_URL') ?: '', '/'),
        'setup_secret_key' => getenv('SETUP_SECRET_KEY') ?: '',
    ],
    'db' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('DB_PORT') ?: 3306),
        'database' => getenv('DB_DATABASE') ?: 'ai_secretary_bot',
        'username' => getenv('DB_USERNAME') ?: 'root',
        'password' => getenv('DB_PASSWORD') ?: '',
        'charset' => getenv('DB_CHARSET') ?: 'utf8mb4',
    ],
    'telegram' => [
        'bot_token' => getenv('TELEGRAM_BOT_TOKEN') ?: '',
        'webhook_secret' => getenv('TELEGRAM_WEBHOOK_SECRET') ?: '',
        'admin_telegram_id' => (int) (getenv('TELEGRAM_ADMIN_ID') ?: 0),
    ],
    'whatsapp' => [
        'access_token' => getenv('WHATSAPP_ACCESS_TOKEN') ?: '',
        'phone_number_id' => getenv('WHATSAPP_PHONE_NUMBER_ID') ?: '',
        'verify_token' => getenv('WHATSAPP_VERIFY_TOKEN') ?: '',
        'app_secret' => getenv('WHATSAPP_APP_SECRET') ?: '',
    ],
    'line' => [
        'channel_access_token' => getenv('LINE_CHANNEL_ACCESS_TOKEN') ?: '',
        'channel_secret' => getenv('LINE_CHANNEL_SECRET') ?: '',
    ],
    'google' => [
        'client_id' => getenv('GOOGLE_CLIENT_ID') ?: '',
        'client_secret' => getenv('GOOGLE_CLIENT_SECRET') ?: '',
        'redirect_uri' => getenv('GOOGLE_REDIRECT_URI') ?: '',
        'calendar_id' => getenv('GOOGLE_CALENDAR_ID') ?: 'primary',
    ],
    'schedule' => [
        'default_duration_minutes' => (int) (getenv('DEFAULT_DURATION_MINUTES') ?: 60),
        'default_reminder_minutes' => (int) (getenv('DEFAULT_REMINDER_MINUTES') ?: 15),
        'context_ttl_minutes' => (int) (getenv('CONTEXT_TTL_MINUTES') ?: 15),
    ],
    'ocr' => [
        'ocr_space_api_key' => getenv('OCR_SPACE_API_KEY') ?: 'helloworld',
    ],
];
