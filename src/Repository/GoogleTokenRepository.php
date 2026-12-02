<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class GoogleTokenRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return ?array<string, mixed>
     */
    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM google_tokens WHERE user_id = :user_id LIMIT 1');
        $stmt->execute(['user_id' => $userId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function saveToken(
        int $userId,
        string $accessToken,
        ?string $refreshToken,
        string $expiresAt,
        string $tokenType = 'Bearer',
        string $calendarId = 'primary'
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO google_tokens (user_id, access_token, refresh_token, token_type, expires_at, calendar_id)
             VALUES (:user_id, :access_token, :refresh_token, :token_type, :expires_at, :calendar_id)
             ON DUPLICATE KEY UPDATE
               access_token = VALUES(access_token),
               refresh_token = COALESCE(VALUES(refresh_token), refresh_token),
               token_type = VALUES(token_type),
               expires_at = VALUES(expires_at),
               calendar_id = VALUES(calendar_id)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'token_type' => $tokenType,
            'expires_at' => $expiresAt,
            'calendar_id' => $calendarId,
        ]);
    }

    public function createOAuthState(int $userId, string $stateToken, string $expiresAt): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO oauth_states (state_token, user_id, expires_at) VALUES (:token, :user_id, :expires_at)'
        );
        $stmt->execute([
            'token' => $stateToken,
            'user_id' => $userId,
            'expires_at' => $expiresAt,
        ]);
    }

    public function consumeOAuthState(string $stateToken, string $now): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, user_id FROM oauth_states WHERE state_token = :token AND expires_at > :now LIMIT 1'
        );
        $stmt->execute(['token' => $stateToken, 'now' => $now]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $del = $this->pdo->prepare('DELETE FROM oauth_states WHERE id = :id');
        $del->execute(['id' => $row['id']]);
        return (int) $row['user_id'];
    }
}
