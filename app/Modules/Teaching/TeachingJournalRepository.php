<?php

declare(strict_types=1);

namespace App\Modules\Teaching;

use App\Core\Database;
use App\Core\DateTimeHelper;
use PDO;

final class TeachingJournalRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(int $ownerId, ?int $lessonPlanId = null, string $search = ''): array
    {
        $where = ['tj.owner_user_id = :owner_id'];
        $params = [':owner_id' => $ownerId];

        if ($lessonPlanId !== null && $lessonPlanId > 0) {
            $where[] = 'tj.lesson_plan_id = :plan_id';
            $params[':plan_id'] = $lessonPlanId;
        }

        if ($search !== '') {
            $where[] = '(tj.actual_topic LIKE :q1 OR tj.implementation_notes LIKE :q2 OR tj.learning_outcomes LIKE :q3 OR tj.reflection LIKE :q4 OR lp.title LIKE :q5)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }

        $whereSql = implode(' AND ', $where);

        $stmt = $this->db->pdo()->prepare(
            "SELECT tj.*,
                    lp.title AS plan_title,
                    s.name AS subject_name,
                    c.name AS class_name
             FROM teaching_journals tj
             LEFT JOIN lesson_plans lp ON lp.id = tj.lesson_plan_id
             LEFT JOIN subjects s ON s.id = lp.subject_id
             LEFT JOIN classes c ON c.id = lp.class_id
             WHERE {$whereSql}
             ORDER BY tj.teaching_date DESC, tj.id DESC
             LIMIT 250"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRecent(int $ownerId, int $limit = 5): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT tj.*, lp.title AS plan_title
             FROM teaching_journals tj
             LEFT JOIN lesson_plans lp ON lp.id = tj.lesson_plan_id
             WHERE tj.owner_user_id = :owner_id
             ORDER BY tj.teaching_date DESC, tj.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':owner_id', $ownerId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function countAll(int $ownerId): int
    {
        $stmt = $this->db->pdo()->prepare('SELECT COUNT(*) FROM teaching_journals WHERE owner_user_id = :owner_id');
        $stmt->execute([':owner_id' => $ownerId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $ownerId, int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT tj.*, lp.title AS plan_title
             FROM teaching_journals tj
             LEFT JOIN lesson_plans lp ON lp.id = tj.lesson_plan_id
             WHERE tj.owner_user_id = :owner_id AND tj.id = :id
             LIMIT 1'
        );
        $stmt->execute([':owner_id' => $ownerId, ':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $ownerId, array $data): int
    {
        $now = DateTimeHelper::nowUtc();
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO teaching_journals
               (owner_user_id, lesson_plan_id, teaching_date, actual_topic, implementation_notes, learning_outcomes, reflection, created_at, updated_at)
             VALUES
               (:owner_id, :plan_id, :teaching_date, :actual_topic, :impl_notes, :outcomes, :reflection, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':owner_id' => $ownerId,
            ':plan_id' => $data['lesson_plan_id'] ?: null,
            ':teaching_date' => (string) $data['teaching_date'],
            ':actual_topic' => $data['actual_topic'] !== '' ? (string) $data['actual_topic'] : null,
            ':impl_notes' => $data['implementation_notes'] !== '' ? (string) $data['implementation_notes'] : null,
            ':outcomes' => $data['learning_outcomes'] !== '' ? (string) $data['learning_outcomes'] : null,
            ':reflection' => $data['reflection'] !== '' ? (string) $data['reflection'] : null,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $ownerId, int $id, array $data): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE teaching_journals
             SET lesson_plan_id = :plan_id,
                 teaching_date = :teaching_date,
                 actual_topic = :actual_topic,
                 implementation_notes = :impl_notes,
                 learning_outcomes = :outcomes,
                 reflection = :reflection,
                 updated_at = :updated_at
             WHERE owner_user_id = :owner_id AND id = :id'
        );
        $stmt->execute([
            ':plan_id' => $data['lesson_plan_id'] ?: null,
            ':teaching_date' => (string) $data['teaching_date'],
            ':actual_topic' => $data['actual_topic'] !== '' ? (string) $data['actual_topic'] : null,
            ':impl_notes' => $data['implementation_notes'] !== '' ? (string) $data['implementation_notes'] : null,
            ':outcomes' => $data['learning_outcomes'] !== '' ? (string) $data['learning_outcomes'] : null,
            ':reflection' => $data['reflection'] !== '' ? (string) $data['reflection'] : null,
            ':updated_at' => DateTimeHelper::nowUtc(),
            ':owner_id' => $ownerId,
            ':id' => $id,
        ]);
    }

    public function delete(int $ownerId, int $id): void
    {
        $stmt = $this->db->pdo()->prepare(
            'DELETE FROM teaching_journals WHERE owner_user_id = :owner_id AND id = :id'
        );
        $stmt->execute([':owner_id' => $ownerId, ':id' => $id]);
    }
}
