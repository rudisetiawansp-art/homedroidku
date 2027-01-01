<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Database;
use App\Core\DateTimeHelper;

final class CustomerRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(string $search = '', string $activeFilter = '1'): array
    {
        $where = [];
        $params = [];

        if ($activeFilter === '1' || $activeFilter === '0') {
            $where[] = 'c.is_active = :active';
            $params[':active'] = (int) $activeFilter;
        }

        if ($search !== '') {
            $where[] = '(c.name LIKE :q1 OR c.phone LIKE :q2 OR c.email LIKE :q3 OR c.notes LIKE :q4)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT c.*,
                    u.full_name AS creator_name,
                    (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS order_count
             FROM customers c
             JOIN users u ON u.id = c.created_by
             {$whereSql}
             ORDER BY c.is_active DESC, c.name COLLATE NOCASE ASC
             LIMIT 300"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allActive(): array
    {
        $stmt = $this->db->pdo()->query(
            'SELECT id, name, phone FROM customers WHERE is_active = 1 ORDER BY name COLLATE NOCASE ASC'
        );
        return $stmt !== false ? $stmt->fetchAll() : [];
    }

    public function countActive(): int
    {
        $stmt = $this->db->pdo()->query('SELECT COUNT(*) FROM customers WHERE is_active = 1');
        return $stmt !== false ? (int) $stmt->fetchColumn() : 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare('SELECT * FROM customers WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $now = DateTimeHelper::nowUtc();
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO customers (name, phone, email, address, notes, is_active, created_by, created_at, updated_at)
             VALUES (:name, :phone, :email, :address, :notes, 1, :created_by, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':name' => (string) $data['name'],
            ':phone' => $data['phone'] !== '' ? (string) $data['phone'] : null,
            ':email' => $data['email'] !== '' ? (string) $data['email'] : null,
            ':address' => $data['address'] !== '' ? (string) $data['address'] : null,
            ':notes' => $data['notes'] !== '' ? (string) $data['notes'] : null,
            ':created_by' => (int) $data['created_by'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE customers
             SET name = :name, phone = :phone, email = :email, address = :address, notes = :notes, updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':name' => (string) $data['name'],
            ':phone' => $data['phone'] !== '' ? (string) $data['phone'] : null,
            ':email' => $data['email'] !== '' ? (string) $data['email'] : null,
            ':address' => $data['address'] !== '' ? (string) $data['address'] : null,
            ':notes' => $data['notes'] !== '' ? (string) $data['notes'] : null,
            ':updated_at' => DateTimeHelper::nowUtc(),
            ':id' => $id,
        ]);
    }

    public function setActive(int $id, bool $isActive): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE customers SET is_active = :active, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            ':active' => $isActive ? 1 : 0,
            ':updated_at' => DateTimeHelper::nowUtc(),
            ':id' => $id,
        ]);
    }
}
