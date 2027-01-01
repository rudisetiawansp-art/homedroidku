<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Database;
use App\Core\DateTimeHelper;
use PDO;
use RuntimeException;

final class ExpenseRepository
{
    public const DEFAULT_CATEGORIES = [
        'Listrik & Gas',
        'Kemasan & Kotak',
        'Transportasi & Kirim',
        'Peralatan & Perawatan',
        'Tenaga Kerja',
        'Lainnya',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(string $categoryFilter = '', string $search = ''): array
    {
        $where = [];
        $params = [];

        if ($categoryFilter !== '') {
            $where[] = 'e.category = :cat';
            $params[':cat'] = $categoryFilter;
        }
        if ($search !== '') {
            $where[] = '(e.description LIKE :q1 OR e.category LIKE :q2 OR e.notes LIKE :q3)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT e.*, u.full_name AS creator_name
             FROM expenses e
             JOIN users u ON u.id = e.created_by
             {$whereSql}
             ORDER BY e.expense_date DESC, e.id DESC
             LIMIT 250"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Atomically record operational expense and cash_transactions (direction='out').
     *
     * @param array{expense_date: string, category: string, description: string, amount: int, payment_method: string, paid_at: string, notes: string, created_by: int} $data
     */
    public function create(array $data): int
    {
        if ($data['amount'] <= 0) {
            throw new RuntimeException('Nominal pengeluaran harus lebih dari Rp 0.');
        }
        if (!in_array($data['payment_method'], PaymentRepository::METHODS, true)) {
            throw new RuntimeException('Metode pembayaran tidak valid.');
        }

        return $this->db->transaction(static function (PDO $pdo) use ($data): int {
            $now = DateTimeHelper::nowUtc();
            $ins = $pdo->prepare(
                'INSERT INTO expenses (expense_date, category, description, amount, payment_method, paid_at, notes, created_by, created_at)
                 VALUES (:expense_date, :category, :description, :amount, :method, :paid_at, :notes, :created_by, :created_at)'
            );
            $ins->execute([
                ':expense_date' => $data['expense_date'],
                ':category' => $data['category'],
                ':description' => $data['description'],
                ':amount' => $data['amount'],
                ':method' => $data['payment_method'],
                ':paid_at' => $data['paid_at'],
                ':notes' => $data['notes'] !== '' ? $data['notes'] : null,
                ':created_by' => $data['created_by'],
                ':created_at' => $now,
            ]);
            $expenseId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                "INSERT INTO cash_transactions
                   (source_key, direction, category, source_type, source_id, amount, payment_method, occurred_at, description, created_by, created_at)
                 VALUES
                   (:source_key, 'out', 'expense', 'expense', :source_id, :amount, :method, :occurred_at, :description, :created_by, :created_at)"
            )->execute([
                ':source_key' => 'expense:' . $expenseId,
                ':source_id' => $expenseId,
                ':amount' => $data['amount'],
                ':method' => $data['payment_method'],
                ':occurred_at' => $data['paid_at'],
                ':description' => '[' . $data['category'] . '] ' . $data['description'],
                ':created_by' => $data['created_by'],
                ':created_at' => $now,
            ]);

            return $expenseId;
        });
    }
}
