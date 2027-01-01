<?php

declare(strict_types=1);

namespace App\Modules\Documents;

use App\Core\Database;
use App\Core\DateTimeHelper;

final class DocumentRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAll(string $moduleFilter = '', string $search = ''): array
    {
        $where = [];
        $params = [];

        if ($moduleFilter !== '' && in_array($moduleFilter, ['personal', 'teaching', 'bakery', 'shared'], true)) {
            $where[] = 'd.module = :module';
            $params[':module'] = $moduleFilter;
        }

        if ($search !== '') {
            $where[] = '(d.original_name LIKE :q OR d.description LIKE :q)';
            $params[':q'] = '%' . $search . '%';
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT d.*, u.full_name AS owner_name
             FROM documents d
             JOIN users u ON u.id = d.owner_user_id
             {$whereSql}
             ORDER BY d.id DESC
             LIMIT 200"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function countAll(): int
    {
        $stmt = $this->db->pdo()->query('SELECT COUNT(*) FROM documents');
        return $stmt !== false ? (int) $stmt->fetchColumn() : 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT d.*, u.full_name AS owner_name
             FROM documents d
             JOIN users u ON u.id = d.owner_user_id
             WHERE d.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO documents
               (owner_user_id, module, visibility, original_name, stored_name, storage_path, mime_type, size_bytes, checksum_sha256, description, created_at)
             VALUES
               (:owner_user_id, :module, :visibility, :original_name, :stored_name, :storage_path, :mime_type, :size_bytes, :checksum_sha256, :description, :created_at)'
        );
        $stmt->execute([
            ':owner_user_id' => (int) $data['owner_user_id'],
            ':module' => (string) $data['module'],
            ':visibility' => (string) $data['visibility'],
            ':original_name' => (string) $data['original_name'],
            ':stored_name' => (string) $data['stored_name'],
            ':storage_path' => (string) $data['storage_path'],
            ':mime_type' => (string) $data['mime_type'],
            ':size_bytes' => (int) $data['size_bytes'],
            ':checksum_sha256' => $data['checksum_sha256'],
            ':description' => $data['description'] !== '' ? (string) $data['description'] : null,
            ':created_at' => DateTimeHelper::nowUtc(),
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    public function delete(int $id): void
    {
        $stmt = $this->db->pdo()->prepare('DELETE FROM documents WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }
}
