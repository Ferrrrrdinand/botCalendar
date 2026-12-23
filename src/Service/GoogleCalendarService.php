<?php

declare(strict_types=1);

namespace App\Service;

use App\Repository\GoogleTokenRepository;
use App\Repository\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Google OAuth 2.0 & Google Calendar v3 REST API integration (pure cURL, shared-hosting friendly).
 */
final class GoogleCalendarService
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const CALENDAR_BASE = 'https://www.googleapis.com/calendar/v3';
    private const SCOPE = 'https://www.googleapis.com/auth/calendar.events';

    private DateTimeZone $timezone;

    /**
     * @param array{client_id: string, client_secret: string, redirect_uri: string, calendar_id: string} $config
     */
    public function __construct(
        private array $config,
        private GoogleTokenRepository $tokenRepo,
        private UserRepository $userRepo,
        string $timezone = 'Asia/Jakarta'
    ) {
        $this->timezone = new DateTimeZone($timezone);
    }

    public function isConfigured(): bool
    {
        return $this->config['client_id'] !== ''
            && $this->config['client_secret'] !== ''
            && $this->config['redirect_uri'] !== '';
    }

    public function createAuthorizationUrl(int $userId): string
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Google OAuth credentials are not configured.');
        }

        $state = bin2hex(random_bytes(24));
        $expiresAt = (new DateTimeImmutable('+15 minutes', $this->timezone))->format('Y-m-d H:i:s');
        $this->tokenRepo->createOAuthState($userId, $state, $expiresAt);

        $params = [
            'client_id' => $this->config['client_id'],
            'redirect_uri' => $this->config['redirect_uri'],
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ];

        return self::AUTH_URL . '?' . http_build_query($params);
    }

    /**
     * Handle OAuth 2.0 callback: validate state, exchange code, persist tokens.
     */
    public function handleCallback(string $code, string $state): int
    {
        $now = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d H:i:s');
        $userId = $this->tokenRepo->consumeOAuthState($state, $now);
        if ($userId === null) {
            throw new RuntimeException('State OAuth tidak valid atau sudah kedaluwarsa.');
        }

        $tokenData = $this->httpPostForm(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'redirect_uri' => $this->config['redirect_uri'],
            'grant_type' => 'authorization_code',
        ]);

        if (empty($tokenData['access_token'])) {
            throw new RuntimeException('Gagal mendapatkan access token dari Google.');
        }

        $expiresIn = (int) ($tokenData['expires_in'] ?? 3600);
        $expiresAt = (new DateTimeImmutable('+' . max(60, $expiresIn - 60) . ' seconds', $this->timezone))->format('Y-m-d H:i:s');

        $this->tokenRepo->saveToken(
            $userId,
            (string) $tokenData['access_token'],
            $tokenData['refresh_token'] ?? null,
            $expiresAt,
            (string) ($tokenData['token_type'] ?? 'Bearer'),
            $this->config['calendar_id'] ?: 'primary'
        );
        $this->userRepo->setGoogleConnected($userId, true);

        return $userId;
    }

    /**
     * Create or update a schedule event in Google Calendar.
     *
     * @param array<string, mixed> $schedule
     */
    public function upsertEvent(int $userId, array $schedule): ?string
    {
        $token = $this->getValidAccessToken($userId);
        if ($token === null) {
            return null;
        }

        $calendarId = urlencode($token['calendar_id'] ?: 'primary');
        $startIso = $schedule['event_date'] . 'T' . $schedule['start_time'] . '+07:00';
        $endIso = $schedule['event_date'] . 'T' . $schedule['end_time'] . '+07:00';

        $body = [
            'summary' => $schedule['title'],
            'description' => $schedule['description'] ?? '',
            'location' => $schedule['location'] ?? '',
            'start' => [
                'dateTime' => $startIso,
                'timeZone' => 'Asia/Jakarta',
            ],
            'end' => [
                'dateTime' => $endIso,
                'timeZone' => 'Asia/Jakarta',
            ],
            'reminders' => [
                'useDefault' => false,
                'overrides' => [
                    ['method' => 'popup', 'minutes' => (int) ($schedule['reminder_minutes'] ?? 15)],
                ],
            ],
        ];

        $googleEventId = $schedule['google_event_id'] ?? null;
        if (!empty($schedule['is_recurring']) && empty($googleEventId)) {
            $freq = strtoupper((string) ($schedule['recurrence_type'] ?? 'weekly'));
            if (!in_array($freq, ['DAILY', 'WEEKLY', 'MONTHLY'], true)) {
                $freq = 'WEEKLY';
            }
            $count = max(2, (int) ($schedule['recurrence_count'] ?? 16));
            $body['recurrence'] = ["RRULE:FREQ={$freq};COUNT={$count}"];
        }

        if (!empty($googleEventId)) {
            $url = self::CALENDAR_BASE . "/calendars/{$calendarId}/events/" . urlencode((string) $googleEventId);
            $res = $this->httpJson('PATCH', $url, $body, $token['access_token']);
        } else {
            $url = self::CALENDAR_BASE . "/calendars/{$calendarId}/events";
            $res = $this->httpJson('POST', $url, $body, $token['access_token']);
        }

        return $res['id'] ?? null;
    }

    public function deleteEvent(int $userId, string $googleEventId): bool
    {
        $token = $this->getValidAccessToken($userId);
        if ($token === null) {
            return false;
        }

        $calendarId = urlencode($token['calendar_id'] ?: 'primary');
        $url = self::CALENDAR_BASE . "/calendars/{$calendarId}/events/" . urlencode($googleEventId);
        $this->httpJson('DELETE', $url, null, $token['access_token']);
        return true;
    }

    /**
     * Fetch events from Google Calendar within [startDate, endDate] (inclusive, Asia/Jakarta).
     *
     * @return list<array{
     *   google_event_id: string,
     *   title: string,
     *   description: ?string,
     *   location: ?string,
     *   event_date: string,
     *   start_time: string,
     *   end_time: string,
     *   duration_minutes: int
     * }>
     */
    public function listEvents(int $userId, string $startDate, string $endDate): array
    {
        $token = $this->getValidAccessToken($userId);
        if ($token === null) {
            return [];
        }

        $calendarId = urlencode($token['calendar_id'] ?: 'primary');
        $query = http_build_query([
            'timeMin' => $startDate . 'T00:00:00+07:00',
            'timeMax' => $endDate . 'T23:59:59+07:00',
            'singleEvents' => 'true',
            'orderBy' => 'startTime',
            'maxResults' => 100,
            'timeZone' => 'Asia/Jakarta',
        ]);

        $url = self::CALENDAR_BASE . "/calendars/{$calendarId}/events?{$query}";
        $res = $this->httpJson('GET', $url, null, $token['access_token']);
        $items = $res['items'] ?? [];
        if (!is_array($items)) {
            return [];
        }

        $events = [];
        foreach ($items as $item) {
            if (($item['status'] ?? '') === 'cancelled' || empty($item['id'])) {
                continue;
            }

            $startRaw = $item['start']['dateTime'] ?? null;
            $endRaw = $item['end']['dateTime'] ?? null;

            if ($startRaw !== null && $endRaw !== null) {
                $startDt = (new DateTimeImmutable((string) $startRaw))->setTimezone($this->timezone);
                $endDt = (new DateTimeImmutable((string) $endRaw))->setTimezone($this->timezone);
                $eventDate = $startDt->format('Y-m-d');
                $startTime = $startDt->format('H:i:s');
                $endTime = $endDt->format('H:i:s');
                $duration = max(1, (int) round(($endDt->getTimestamp() - $startDt->getTimestamp()) / 60));
            } elseif (!empty($item['start']['date'])) {
                // All-day event
                $eventDate = (string) $item['start']['date'];
                $startTime = '00:00:00';
                $endTime = '23:59:00';
                $duration = 1439;
            } else {
                continue;
            }

            $events[] = [
                'google_event_id' => (string) $item['id'],
                'title' => (string) ($item['summary'] ?? '(Tanpa Judul)'),
                'description' => isset($item['description']) && $item['description'] !== '' ? (string) $item['description'] : null,
                'location' => isset($item['location']) && $item['location'] !== '' ? (string) $item['location'] : null,
                'event_date' => $eventDate,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'duration_minutes' => $duration,
            ];
        }

        return $events;
    }

    /**
     * @return ?array{access_token: string, calendar_id: string}
     */
    private function getValidAccessToken(int $userId): ?array
    {
        $row = $this->tokenRepo->findByUserId($userId);
        if ($row === null) {
            return null;
        }

        $now = new DateTimeImmutable('now', $this->timezone);
        $expiresAt = new DateTimeImmutable((string) $row['expires_at'], $this->timezone);

        if ($expiresAt > $now) {
            return [
                'access_token' => (string) $row['access_token'],
                'calendar_id' => (string) ($row['calendar_id'] ?: 'primary'),
            ];
        }

        if (empty($row['refresh_token'])) {
            $this->userRepo->setGoogleConnected($userId, false);
            return null;
        }

        $refreshed = $this->httpPostForm(self::TOKEN_URL, [
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
            'refresh_token' => $row['refresh_token'],
            'grant_type' => 'refresh_token',
        ]);

        if (empty($refreshed['access_token'])) {
            if (($refreshed['error'] ?? '') === 'invalid_grant') {
                $this->userRepo->setGoogleConnected($userId, false);
            }
            return null;
        }

        $expiresIn = (int) ($refreshed['expires_in'] ?? 3600);
        $newExpiresAt = $now->modify('+' . max(60, $expiresIn - 60) . ' seconds')->format('Y-m-d H:i:s');

        $this->tokenRepo->saveToken(
            $userId,
            (string) $refreshed['access_token'],
            null,
            $newExpiresAt,
            (string) ($refreshed['token_type'] ?? 'Bearer'),
            (string) ($row['calendar_id'] ?: 'primary')
        );

        return [
            'access_token' => (string) $refreshed['access_token'],
            'calendar_id' => (string) ($row['calendar_id'] ?: 'primary'),
        ];
    }

    /**
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    private function httpPostForm(string $url, array $params): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => http_build_query($params),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_TIMEOUT => 15,
        ]);

        $response = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('Google OAuth HTTP error: ' . $err);
        }

        return json_decode($response, true) ?: [];
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    private function httpJson(string $method, string $url, ?array $body, string $accessToken): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        $headers = [
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json',
        ];

        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 15,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
        }

        curl_setopt_array($ch, $opts);
        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode >= 400) {
            throw new RuntimeException("Google Calendar API error (HTTP {$httpCode}): " . ($response ?: 'empty'));
        }

        return json_decode($response, true) ?: [];
    }
}
