<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Core\Database;
use App\Core\DateTimeHelper;

final class TaskRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $user
     * @return list<array<string, mixed>>
     */
    public function listForUser(
        array $user,
        string $statusFilter = '',
        string $moduleFilter = '',
        string $search = ''
    ): array {
        $isOwner = ($user['role'] ?? '') === 'owner';
        $where = [];
        $params = [];

        if (!$isOwner) {
            $where[] = "t.visibility = 'shared'";
            $where[] = "t.module <> 'teaching'";
        }

        if ($statusFilter !== '' && in_array($statusFilter, ['open', 'in_progress', 'done', 'cancelled'], true)) {
            $where[] = 't.status = :status';
            $params[':status'] = $statusFilter;
        }

        if ($moduleFilter !== '' && in_array($moduleFilter, ['general', 'teaching', 'bakery'], true)) {
            if ($isOwner || $moduleFilter !== 'teaching') {
                $where[] = 't.module = :module';
                $params[':module'] = $moduleFilter;
            }
        }

        if ($search !== '') {
            $where[] = '(t.title LIKE :q OR t.description LIKE :q)';
            $params[':q'] = '%' . $search . '%';
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT t.*, creator.full_name AS creator_name, assignee.full_name AS assignee_name
             FROM tasks t
             JOIN users creator ON creator.id = t.created_by
             LEFT JOIN users assignee ON assignee.id = t.assigned_to
             {$whereSql}
             ORDER BY
               CASE t.status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 WHEN 'done' THEN 2 ELSE 3 END,
               CASE WHEN t.due_at IS NULL THEN 1 ELSE 0 END,
               t.due_at ASC,
               t.id DESC
             LIMIT 200"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $user
     * @return list<array<string, mixed>>
     */
    public function listOpenForUser(array $user, int $limit = 8): array
    {
        $isOwner = ($user['role'] ?? '') === 'owner';
        $roleClause = $isOwner ? '1=1' : "t.visibility = 'shared' AND t.module <> 'teaching'";

        $stmt = $this->db->pdo()->prepare(
            "SELECT t.*, creator.full_name AS creator_name, assignee.full_name AS assignee_name
             FROM tasks t
             JOIN users creator ON creator.id = t.created_by
             LEFT JOIN users assignee ON assignee.id = t.assigned_to
             WHERE {$roleClause} AND t.status IN ('open', 'in_progress')
             ORDER BY
               CASE t.priority WHEN 'high' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END,
               CASE WHEN t.due_at IS NULL THEN 1 ELSE 0 END,
               t.due_at ASC
             LIMIT :limit"
        );
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT t.*, creator.full_name AS creator_name, assignee.full_name AS assignee_name
             FROM tasks t
             JOIN users creator ON creator.id = t.created_by
             LEFT JOIN users assignee ON assignee.id = t.assigned_to
             WHERE t.id = :id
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
        $now = DateTimeHelper::nowUtc();
        $status = (string) $data['status'];
        $completedAt = $status === 'done' ? $now : null;

        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO tasks
               (created_by, assigned_to, module, visibility, title, description, due_at, status, priority, completed_at, created_at, updated_at)
             VALUES
               (:created_by, :assigned_to, :module, :visibility, :title, :description, :due_at, :status, :priority, :completed_at, :now, :now)'
        );
        $stmt->execute([
            ':created_by' => (int) $data['created_by'],
            ':assigned_to' => $data['assigned_to'] ?: null,
            ':module' => (string) $data['module'],
            ':visibility' => (string) $data['visibility'],
            ':title' => (string) $data['title'],
            ':description' => $data['description'] !== '' ? (string) $data['description'] : null,
            ':due_at' => $data['due_at'],
            ':status' => $status,
            ':priority' => (string) $data['priority'],
            ':completed_at' => $completedAt,
            ':now' => $now,
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $now = DateTimeHelper::nowUtc();
        $status = (string) $data['status'];
        $completedAt = $status === 'done' ? $now : null;

        $stmt = $this->db->pdo()->prepare(
            'UPDATE tasks
             SET assigned_to = :assigned_to,
                 module = :module,
                 visibility = :visibility,
                 title = :title,
                 description = :description,
                 due_at = :due_at,
                 status = :status,
                 priority = :priority,
                 completed_at = CASE WHEN :status = \'done\' THEN COALESCE(completed_at, :completed_at) ELSE NULL END,
                 updated_at = :now
             WHERE id = :id'
        );
        $stmt->execute([
            ':assigned_to' => $data['assigned_to'] ?: null,
            ':module' => (string) $data['module'],
            ':visibility' => (string) $data['visibility'],
            ':title' => (string) $data['title'],
            ':description' => $data['description'] !== '' ? (string) $data['description'] : null,
            ':due_at' => $data['due_at'],
            ':status' => $status,
            ':priority' => (string) $data['priority'],
            ':completed_at' => $completedAt,
            ':now' => $now,
            ':id' => $id,
        ]);
    }

    public function updateStatus(int $id, string $status): void
    {
        $now = DateTimeHelper::nowUtc();
        $stmt = $this->db->pdo()->prepare(
            'UPDATE tasks
             SET status = :status,
                 completed_at = CASE WHEN :status = \'done\' THEN :now ELSE NULL END,
                 updated_at = :now
             WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':now' => $now,
            ':id' => $id,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->db->pdo()->prepare('DELETE FROM tasks WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }
}
