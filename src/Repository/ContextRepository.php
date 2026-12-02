<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * Component G: MySQL persistence for Conversation Context Manager.
 */
final class ContextRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return ?array{
     *   id: int,
     *   user_id: int,
     *   chat_id: int,
     *   intent: string,
     *   pending_entities: array<string, mixed>,
     *   awaiting_field: ?string,
     *   expires_at: string
     * }
     */
    public function getActive(int $userId, int $chatId, string $now): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM conversation_contexts
             WHERE user_id = :user_id AND chat_id = :chat_id AND expires_at > :now
             LIMIT 1'
        );
        $stmt->execute([
            'user_id' => $userId,
            'chat_id' => $chatId,
            'now' => $now,
        ]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $row['id'] = (int) $row['id'];
        $row['user_id'] = (int) $row['user_id'];
        $row['chat_id'] = (int) $row['chat_id'];
        $row['pending_entities'] = json_decode((string) $row['pending_entities'], true) ?: [];
        return $row;
    }

    /**
     * @param array<string, mixed> $pendingEntities
     */
    public function upsert(
        int $userId,
        int $chatId,
        string $intent,
        array $pendingEntities,
        ?string $awaitingField,
        string $expiresAt
    ): void {
        $json = json_encode($pendingEntities, JSON_UNESCAPED_UNICODE);
        $stmt = $this->pdo->prepare(
            'INSERT INTO conversation_contexts (user_id, chat_id, intent, pending_entities, awaiting_field, expires_at)
             VALUES (:user_id, :chat_id, :intent, :entities, :awaiting, :expires_at)
             ON DUPLICATE KEY UPDATE
               intent = VALUES(intent),
               pending_entities = VALUES(pending_entities),
               awaiting_field = VALUES(awaiting_field),
               expires_at = VALUES(expires_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'chat_id' => $chatId,
            'intent' => $intent,
            'entities' => $json,
            'awaiting' => $awaitingField,
            'expires_at' => $expiresAt,
        ]);
    }

    public function clear(int $userId, int $chatId): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM conversation_contexts WHERE user_id = :user_id AND chat_id = :chat_id'
        );
        $stmt->execute(['user_id' => $userId, 'chat_id' => $chatId]);
    }

    public function purgeExpired(string $now): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM conversation_contexts WHERE expires_at <= :now');
        $stmt->execute(['now' => $now]);
        return $stmt->rowCount();
    }
}
