<?php

declare(strict_types=1);

namespace App;

use App\Database\Connection;
use App\NLP\ClassScheduleImageParser;
use App\NLP\NlpEngine;
use App\NLP\SynonymDictionary;
use App\Repository\ContextRepository;
use App\Repository\GoogleTokenRepository;
use App\Repository\NoteRepository;
use App\Repository\ReminderRepository;
use App\Repository\ScheduleRepository;
use App\Repository\TransactionRepository;
use App\Repository\UserRepository;
use App\Service\ContextManager;
use App\Service\GoogleCalendarService;
use App\Service\IcsSyncService;
use App\Service\LineClient;
use App\Service\OcrService;
use App\Service\SecretaryService;
use App\Service\TelegramClient;
use App\Service\WhatsAppClient;
use PDO;

/**
 * Lightweight dependency factory (shared-hosting friendly, zero framework overhead).
 */
final class Container
{
    /** @var array<string, mixed> */
    private array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? require dirname(__DIR__) . '/config/app.php';
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->config;
    }

    public function pdo(): PDO
    {
        return Connection::getInstance($this->config['db']);
    }

    public function telegram(): TelegramClient
    {
        return new TelegramClient($this->config['telegram']['bot_token']);
    }

    public function whatsapp(): WhatsAppClient
    {
        $wa = $this->config['whatsapp'] ?? [];
        return new WhatsAppClient(
            (string) ($wa['access_token'] ?? ''),
            (string) ($wa['phone_number_id'] ?? '')
        );
    }

    public function line(): LineClient
    {
        $line = $this->config['line'] ?? [];
        return new LineClient(
            (string) ($line['channel_access_token'] ?? ''),
            (string) ($line['channel_secret'] ?? '')
        );
    }

    public function googleCalendar(): GoogleCalendarService
    {
        $pdo = $this->pdo();
        return new GoogleCalendarService(
            $this->config['google'],
            new GoogleTokenRepository($pdo),
            new UserRepository($pdo),
            $this->config['app']['timezone']
        );
    }

    public function secretary(): SecretaryService
    {
        $pdo = $this->pdo();
        $tz = $this->config['app']['timezone'];
        $nlp = new NlpEngine(new SynonymDictionary(), $tz);
        $contextManager = new ContextManager(
            new ContextRepository($pdo),
            $nlp,
            $this->config['schedule']['context_ttl_minutes'],
            $tz
        );

        $googleCalendar = $this->googleCalendar();

        $sec = new SecretaryService(
            $pdo,
            $nlp,
            $contextManager,
            new UserRepository($pdo),
            new ScheduleRepository($pdo),
            new ReminderRepository($pdo),
            $googleCalendar,
            $this->config['schedule']['default_duration_minutes'],
            $this->config['schedule']['default_reminder_minutes'],
            $tz,
            new OcrService((string) ($this->config['ocr']['ocr_space_api_key'] ?? 'helloworld')),
            new ClassScheduleImageParser($tz),
            (int) ($this->config['telegram']['admin_telegram_id'] ?? 0),
            new NoteRepository($pdo),
            new TransactionRepository($pdo),
            new IcsSyncService($tz)
        );
        $sec->setTelegramClient($this->telegram());
        return $sec;
    }
}
