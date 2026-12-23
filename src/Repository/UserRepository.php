<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function findOrCreateByTelegram(
        int $telegramUserId,
        int $chatId,
        ?string $username = null,
        ?string $firstName = null,
        ?string $lastName = null
    ): array {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE telegram_user_id = :tg_id LIMIT 1');
        $stmt->execute(['tg_id' => $telegramUserId]);
        $user = $stmt->fetch();

        if ($user !== false) {
            $update = $this->pdo->prepare(
                'UPDATE users SET chat_id = :chat_id, username = :username, first_name = :first_name, last_name = :last_name WHERE id = :id'
            );
            $update->execute([
                'chat_id' => $chatId,
                'username' => $username,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'id' => $user['id'],
            ]);
            $user['chat_id'] = $chatId;
            return $user;
        }

        $insert = $this->pdo->prepare(
            "INSERT INTO users (telegram_user_id, chat_id, username, first_name, role, last_name, timezone)
             VALUES (:tg_id, :chat_id, :username, :first_name, 'user', :last_name, :tz)"
        );
        $insert->execute([
            'tg_id' => $telegramUserId,
            'chat_id' => $chatId,
            'username' => $username,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'tz' => 'Asia/Jakarta',
        ]);

        $id = (int) $this->pdo->lastInsertId();
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: [];
    }

    public function setGoogleConnected(int $userId, bool $connected): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET google_connected = :connected WHERE id = :id');
        $stmt->execute(['connected' => $connected ? 1 : 0, 'id' => $userId]);
    }

    public function setIlmuIcsUrl(int $userId, ?string $url): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET ilmu_ics_url = :url WHERE id = :id');
        $stmt->execute(['url' => $url, 'id' => $userId]);
    }

    public function setMorningBriefing(int $userId, bool $enabled): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET morning_briefing = :b WHERE id = :id');
        $stmt->execute(['b' => $enabled ? 1 : 0, 'id' => $userId]);
    }

    /**
     * @return ?array<string, mixed>
     */
    public function findById(int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * Find or create a user identified by WhatsApp E.164 phone number (without +).
     *
     * @return array<string, mixed>
     */
    public function findOrCreateByWhatsApp(string $phone, ?string $firstName = null): array
    {
        $normalized = preg_replace('/[^0-9]/', '', $phone) ?: $phone;
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE whatsapp_phone = :phone LIMIT 1');
        $stmt->execute(['phone' => $normalized]);
        $user = $stmt->fetch();

        if ($user !== false) {
            if ($firstName !== null && $firstName !== '' && empty($user['first_name'])) {
                $upd = $this->pdo->prepare('UPDATE users SET first_name = :name WHERE id = :id');
                $upd->execute(['name' => $firstName, 'id' => $user['id']]);
                $user['first_name'] = $firstName;
            }
            return $user;
        }

        $insert = $this->pdo->prepare(
            'INSERT INTO users (telegram_user_id, chat_id, whatsapp_phone, first_name, timezone)
             VALUES (NULL, 0, :phone, :first_name, :tz)'
        );
        $insert->execute([
            'phone' => $normalized,
            'first_name' => $firstName,
            'tz' => 'Asia/Jakarta',
        ]);

        $id = (int) $this->pdo->lastInsertId();
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: [];
    }

    /**
     * Find or create a user identified by LINE userId.
     *
     * @return array<string, mixed>
     */
    public function findOrCreateByLine(string $lineUserId, ?string $firstName = null): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE line_user_id = :lid LIMIT 1');
        $stmt->execute(['lid' => $lineUserId]);
        $user = $stmt->fetch();

        if ($user !== false) {
            if ($firstName !== null && $firstName !== '' && empty($user['first_name'])) {
                $upd = $this->pdo->prepare('UPDATE users SET first_name = :name WHERE id = :id');
                $upd->execute(['name' => $firstName, 'id' => $user['id']]);
                $user['first_name'] = $firstName;
            }
            return $user;
        }

        $insert = $this->pdo->prepare(
            'INSERT INTO users (telegram_user_id, chat_id, line_user_id, first_name, timezone)
             VALUES (NULL, 0, :lid, :first_name, :tz)'
        );
        $insert->execute([
            'lid' => $lineUserId,
            'first_name' => $firstName,
            'tz' => 'Asia/Jakarta',
        ]);

        $id = (int) $this->pdo->lastInsertId();
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: [];
    }
}
