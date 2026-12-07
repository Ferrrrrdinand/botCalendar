<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class NoteRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(int $userId, string $content): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO notes (user_id, content) VALUES (:user_id, :content)');
        $stmt->execute(['user_id' => $userId, 'content' => $content]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findByUser(int $userId, int $limit = 15): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, content, created_at FROM notes WHERE user_id = :user_id ORDER BY id DESC LIMIT :lim'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM notes WHERE id = :id AND user_id = :user_id');
        return $stmt->execute(['id' => $id, 'user_id' => $userId]);
    }
}
