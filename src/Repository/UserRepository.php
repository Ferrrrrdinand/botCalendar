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
            'INSERT INTO users (telegram_user_id, chat_id, username, first_name, last_name, timezone)
             VALUES (:tg_id, :chat_id, :username, :first_name, :last_name, :tz)'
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
}
