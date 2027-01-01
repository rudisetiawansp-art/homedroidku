<?php

declare(strict_types=1);

namespace App\Modules\Users;

use App\Core\Auth;
use App\Core\Database;
use App\Core\DateTimeHelper;

final class UserRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $stmt = $this->db->pdo()->query(
            'SELECT id, full_name, username, role, is_active, must_change_password, last_login_at, created_at
             FROM users
             ORDER BY CASE role WHEN \'owner\' THEN 0 ELSE 1 END, id ASC'
        );
        return $stmt !== false ? $stmt->fetchAll() : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allActive(): array
    {
        $stmt = $this->db->pdo()->query(
            'SELECT id, full_name, username, role
             FROM users
             WHERE is_active = 1
             ORDER BY full_name COLLATE NOCASE ASC'
        );
        return $stmt !== false ? $stmt->fetchAll() : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT id, full_name, username, password_hash, role, is_active, must_change_password, last_login_at, created_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByUsername(string $username): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT id, full_name, username, role, is_active FROM users WHERE username = :username LIMIT 1'
        );
        $stmt->execute([':username' => trim($username)]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function countOwners(): int
    {
        $stmt = $this->db->pdo()->query("SELECT COUNT(*) FROM users WHERE role = 'owner'");
        return $stmt !== false ? (int) $stmt->fetchColumn() : 0;
    }

    public function create(
        string $fullName,
        string $username,
        string $plainPassword,
        string $role = 'family_member',
        bool $mustChangePassword = true
    ): int {
        $now = DateTimeHelper::nowUtc();
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO users (full_name, username, password_hash, role, is_active, must_change_password, created_at, updated_at)
             VALUES (:full_name, :username, :password_hash, :role, 1, :must_change, :now, :now)'
        );
        $stmt->execute([
            ':full_name' => trim($fullName),
            ':username' => trim($username),
            ':password_hash' => Auth::hashPassword($plainPassword),
            ':role' => $role,
            ':must_change' => $mustChangePassword ? 1 : 0,
            ':now' => $now,
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    public function setActive(int $id, bool $isActive): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE users SET is_active = :active, updated_at = :now WHERE id = :id'
        );
        $stmt->execute([
            ':active' => $isActive ? 1 : 0,
            ':now' => DateTimeHelper::nowUtc(),
            ':id' => $id,
        ]);
    }

    public function updatePassword(int $id, string $newPlainPassword, bool $mustChangePassword): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE users
             SET password_hash = :hash, must_change_password = :must_change, updated_at = :now
             WHERE id = :id'
        );
        $stmt->execute([
            ':hash' => Auth::hashPassword($newPlainPassword),
            ':must_change' => $mustChangePassword ? 1 : 0,
            ':now' => DateTimeHelper::nowUtc(),
            ':id' => $id,
        ]);
    }
}
