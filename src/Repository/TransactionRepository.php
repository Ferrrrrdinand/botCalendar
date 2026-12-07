<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class TransactionRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(int $userId, string $type, int $amount, string $description, string $transDate): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO transactions (user_id, type, amount, description, trans_date)
             VALUES (:uid, :type, :amount, :desc, :tdate)'
        );
        $stmt->execute([
            'uid' => $userId,
            'type' => $type,
            'amount' => $amount,
            'desc' => $description,
            'tdate' => $transDate,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array{income: int, expense: int, balance: int}
     */
    public function getSummaryByDateRange(int $userId, string $startDate, string $endDate): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT type, COALESCE(SUM(amount), 0) AS total
             FROM transactions
             WHERE user_id = :uid AND trans_date BETWEEN :start AND :end
             GROUP BY type'
        );
        $stmt->execute(['uid' => $userId, 'start' => $startDate, 'end' => $endDate]);

        $income = 0;
        $expense = 0;
        foreach ($stmt->fetchAll() as $row) {
            if ($row['type'] === 'income') {
                $income = (int) $row['total'];
            } elseif ($row['type'] === 'expense') {
                $expense = (int) $row['total'];
            }
        }

        return [
            'income' => $income,
            'expense' => $expense,
            'balance' => $income - $expense,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findRecent(int $userId, int $limit = 8): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM transactions WHERE user_id = :uid ORDER BY trans_date DESC, id DESC LIMIT :lim'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function deleteLast(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM transactions WHERE user_id = :uid ORDER BY id DESC LIMIT 1');
        $stmt->execute(['uid' => $userId]);
        $id = $stmt->fetchColumn();
        if (!$id) {
            return false;
        }
        $del = $this->pdo->prepare('DELETE FROM transactions WHERE id = :id AND user_id = :uid');
        return $del->execute(['id' => $id, 'uid' => $userId]);
    }
}
