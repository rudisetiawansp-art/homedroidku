<?php

declare(strict_types=1);

namespace App\Modules\Calendar;

use App\Core\Database;
use App\Core\DateTimeHelper;

final class CalendarRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $user
     * @return list<array<string, mixed>>
     */
    public function listForUser(array $user, string $moduleFilter = '', string $search = ''): array
    {
        $isOwner = ($user['role'] ?? '') === 'owner';
        $where = [];
        $params = [];

        if (!$isOwner) {
            $where[] = "e.visibility = 'shared'";
            $where[] = "e.module <> 'teaching'";
        }

        if ($moduleFilter !== '' && in_array($moduleFilter, ['general', 'teaching', 'bakery'], true)) {
            if ($isOwner || $moduleFilter !== 'teaching') {
                $where[] = 'e.module = :module';
                $params[':module'] = $moduleFilter;
            }
        }

        if ($search !== '') {
            $where[] = '(e.title LIKE :q OR e.description LIKE :q OR e.location LIKE :q)';
            $params[':q'] = '%' . $search . '%';
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT e.*, u.full_name AS creator_name
             FROM calendar_events e
             JOIN users u ON u.id = e.created_by
             {$whereSql}
             ORDER BY e.starts_at ASC, e.id DESC
             LIMIT 200"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $user
     * @return list<array<string, mixed>>
     */
    public function listUpcomingForUser(array $user, string $fromUtc, int $limit = 6): array
    {
        $isOwner = ($user['role'] ?? '') === 'owner';
        $roleClause = $isOwner ? '1=1' : "e.visibility = 'shared' AND e.module <> 'teaching'";

        $stmt = $this->db->pdo()->prepare(
            "SELECT e.*, u.full_name AS creator_name
             FROM calendar_events e
             JOIN users u ON u.id = e.created_by
             WHERE {$roleClause} AND (e.starts_at >= :from_utc OR (e.ends_at IS NOT NULL AND e.ends_at >= :from_utc))
             ORDER BY e.starts_at ASC
             LIMIT :limit"
        );
        $stmt->bindValue(':from_utc', $fromUtc);
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $user
     * @return list<array<string, mixed>>
     */
    public function listTodayForUser(array $user, string $startUtc, string $endUtc): array
    {
        $isOwner = ($user['role'] ?? '') === 'owner';
        $roleClause = $isOwner ? '1=1' : "e.visibility = 'shared' AND e.module <> 'teaching'";

        $stmt = $this->db->pdo()->prepare(
            "SELECT e.*, u.full_name AS creator_name
             FROM calendar_events e
             JOIN users u ON u.id = e.created_by
             WHERE {$roleClause}
               AND e.starts_at <= :end_utc
               AND (e.ends_at IS NULL AND e.starts_at >= :start_utc OR e.ends_at >= :start_utc)
             ORDER BY e.starts_at ASC"
        );
        $stmt->execute([
            ':start_utc' => $startUtc,
            ':end_utc' => $endUtc,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT e.*, u.full_name AS creator_name
             FROM calendar_events e
             JOIN users u ON u.id = e.created_by
             WHERE e.id = :id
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
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO calendar_events
               (created_by, module, visibility, title, description, location, starts_at, ends_at, all_day, color_key, created_at, updated_at)
             VALUES
               (:created_by, :module, :visibility, :title, :description, :location, :starts_at, :ends_at, :all_day, :color_key, :now, :now)'
        );
        $stmt->execute([
            ':created_by' => (int) $data['created_by'],
            ':module' => (string) $data['module'],
            ':visibility' => (string) $data['visibility'],
            ':title' => (string) $data['title'],
            ':description' => $data['description'] !== '' ? (string) $data['description'] : null,
            ':location' => $data['location'] !== '' ? (string) $data['location'] : null,
            ':starts_at' => (string) $data['starts_at'],
            ':ends_at' => $data['ends_at'],
            ':all_day' => !empty($data['all_day']) ? 1 : 0,
            ':color_key' => (string) ($data['color_key'] ?? $data['module']),
            ':now' => $now,
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE calendar_events
             SET module = :module,
                 visibility = :visibility,
                 title = :title,
                 description = :description,
                 location = :location,
                 starts_at = :starts_at,
                 ends_at = :ends_at,
                 all_day = :all_day,
                 color_key = :color_key,
                 updated_at = :now
             WHERE id = :id'
        );
        $stmt->execute([
            ':module' => (string) $data['module'],
            ':visibility' => (string) $data['visibility'],
            ':title' => (string) $data['title'],
            ':description' => $data['description'] !== '' ? (string) $data['description'] : null,
            ':location' => $data['location'] !== '' ? (string) $data['location'] : null,
            ':starts_at' => (string) $data['starts_at'],
            ':ends_at' => $data['ends_at'],
            ':all_day' => !empty($data['all_day']) ? 1 : 0,
            ':color_key' => (string) ($data['color_key'] ?? $data['module']),
            ':now' => DateTimeHelper::nowUtc(),
            ':id' => $id,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->db->pdo()->prepare('DELETE FROM calendar_events WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }
}
