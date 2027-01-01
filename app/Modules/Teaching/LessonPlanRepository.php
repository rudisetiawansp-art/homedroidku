<?php

declare(strict_types=1);

namespace App\Modules\Teaching;

use App\Core\Database;
use App\Core\DateTimeHelper;
use PDO;

final class LessonPlanRepository
{
    public const STATUSES = ['draft', 'ready', 'used', 'archived'];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(
        int $ownerId,
        string $status = '',
        string $subjectId = '',
        string $classId = '',
        string $periodId = '',
        string $search = ''
    ): array {
        $where = ['lp.owner_user_id = :owner_id'];
        $params = [':owner_id' => $ownerId];

        if (in_array($status, self::STATUSES, true)) {
            $where[] = 'lp.status = :status';
            $params[':status'] = $status;
        }
        if ($subjectId !== '' && ctype_digit($subjectId)) {
            $where[] = 'lp.subject_id = :subject_id';
            $params[':subject_id'] = (int) $subjectId;
        }
        if ($classId !== '' && ctype_digit($classId)) {
            $where[] = 'lp.class_id = :class_id';
            $params[':class_id'] = (int) $classId;
        }
        if ($periodId !== '' && ctype_digit($periodId)) {
            $where[] = 'lp.academic_period_id = :period_id';
            $params[':period_id'] = (int) $periodId;
        }
        if ($search !== '') {
            $where[] = '(lp.title LIKE :q1 OR lp.topic LIKE :q2 OR lp.learning_objectives LIKE :q3 OR lp.learning_materials LIKE :q4)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        $whereSql = implode(' AND ', $where);

        $stmt = $this->db->pdo()->prepare(
            "SELECT lp.*,
                    s.name AS subject_name,
                    c.name AS class_name,
                    ap.label AS period_label,
                    (SELECT COUNT(*) FROM lesson_plan_documents lpd WHERE lpd.lesson_plan_id = lp.id) AS attachment_count,
                    (SELECT COUNT(*) FROM teaching_journals tj WHERE tj.lesson_plan_id = lp.id) AS journal_count
             FROM lesson_plans lp
             LEFT JOIN subjects s ON s.id = lp.subject_id
             LEFT JOIN classes c ON c.id = lp.class_id
             LEFT JOIN academic_periods ap ON ap.id = lp.academic_period_id
             WHERE {$whereSql}
             ORDER BY
               CASE WHEN lp.plan_date IS NULL THEN 1 ELSE 0 END,
               lp.plan_date DESC,
               lp.id DESC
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
            'SELECT lp.id, lp.title, lp.topic, lp.plan_date, lp.status,
                    s.name AS subject_name, c.name AS class_name
             FROM lesson_plans lp
             LEFT JOIN subjects s ON s.id = lp.subject_id
             LEFT JOIN classes c ON c.id = lp.class_id
             WHERE lp.owner_user_id = :owner_id AND lp.status <> \'archived\'
             ORDER BY CASE WHEN lp.plan_date IS NULL THEN 1 ELSE 0 END, lp.plan_date DESC, lp.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':owner_id', $ownerId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $ownerId, int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT lp.*,
                    s.name AS subject_name,
                    c.name AS class_name,
                    ap.label AS period_label,
                    ts.weekday AS schedule_weekday,
                    ts.start_time AS schedule_start,
                    ts.end_time AS schedule_end
             FROM lesson_plans lp
             LEFT JOIN subjects s ON s.id = lp.subject_id
             LEFT JOIN classes c ON c.id = lp.class_id
             LEFT JOIN academic_periods ap ON ap.id = lp.academic_period_id
             LEFT JOIN teaching_schedules ts ON ts.id = lp.teaching_schedule_id
             WHERE lp.owner_user_id = :owner_id AND lp.id = :id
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
            'INSERT INTO lesson_plans
               (owner_user_id, academic_period_id, teaching_schedule_id, subject_id, class_id, plan_date,
                title, topic, learning_objectives, learning_materials, learning_activities, assessment_plan, reflection,
                status, created_at, updated_at)
             VALUES
               (:owner_id, :period_id, :schedule_id, :subject_id, :class_id, :plan_date,
                :title, :topic, :objectives, :materials, :activities, :assessment, :reflection,
                :status, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':owner_id' => $ownerId,
            ':period_id' => $data['academic_period_id'] ?: null,
            ':schedule_id' => $data['teaching_schedule_id'] ?: null,
            ':subject_id' => $data['subject_id'] ?: null,
            ':class_id' => $data['class_id'] ?: null,
            ':plan_date' => $data['plan_date'] !== '' ? (string) $data['plan_date'] : null,
            ':title' => (string) $data['title'],
            ':topic' => $data['topic'] !== '' ? (string) $data['topic'] : null,
            ':objectives' => $data['learning_objectives'] !== '' ? (string) $data['learning_objectives'] : null,
            ':materials' => $data['learning_materials'] !== '' ? (string) $data['learning_materials'] : null,
            ':activities' => $data['learning_activities'] !== '' ? (string) $data['learning_activities'] : null,
            ':assessment' => $data['assessment_plan'] !== '' ? (string) $data['assessment_plan'] : null,
            ':reflection' => $data['reflection'] !== '' ? (string) $data['reflection'] : null,
            ':status' => (string) $data['status'],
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
            'UPDATE lesson_plans
             SET academic_period_id = :period_id,
                 teaching_schedule_id = :schedule_id,
                 subject_id = :subject_id,
                 class_id = :class_id,
                 plan_date = :plan_date,
                 title = :title,
                 topic = :topic,
                 learning_objectives = :objectives,
                 learning_materials = :materials,
                 learning_activities = :activities,
                 assessment_plan = :assessment,
                 reflection = :reflection,
                 status = :status,
                 updated_at = :updated_at
             WHERE owner_user_id = :owner_id AND id = :id'
        );
        $stmt->execute([
            ':period_id' => $data['academic_period_id'] ?: null,
            ':schedule_id' => $data['teaching_schedule_id'] ?: null,
            ':subject_id' => $data['subject_id'] ?: null,
            ':class_id' => $data['class_id'] ?: null,
            ':plan_date' => $data['plan_date'] !== '' ? (string) $data['plan_date'] : null,
            ':title' => (string) $data['title'],
            ':topic' => $data['topic'] !== '' ? (string) $data['topic'] : null,
            ':objectives' => $data['learning_objectives'] !== '' ? (string) $data['learning_objectives'] : null,
            ':materials' => $data['learning_materials'] !== '' ? (string) $data['learning_materials'] : null,
            ':activities' => $data['learning_activities'] !== '' ? (string) $data['learning_activities'] : null,
            ':assessment' => $data['assessment_plan'] !== '' ? (string) $data['assessment_plan'] : null,
            ':reflection' => $data['reflection'] !== '' ? (string) $data['reflection'] : null,
            ':status' => (string) $data['status'],
            ':updated_at' => DateTimeHelper::nowUtc(),
            ':owner_id' => $ownerId,
            ':id' => $id,
        ]);
    }

    public function markUsed(int $ownerId, int $id): void
    {
        $stmt = $this->db->pdo()->prepare(
            "UPDATE lesson_plans SET status = 'used', updated_at = :now
             WHERE owner_user_id = :owner_id AND id = :id AND status IN ('draft', 'ready')"
        );
        $stmt->execute([':now' => DateTimeHelper::nowUtc(), ':owner_id' => $ownerId, ':id' => $id]);
    }

    public function duplicateAsDraft(int $ownerId, int $sourceId): ?int
    {
        $src = $this->findById($ownerId, $sourceId);
        if ($src === null) {
            return null;
        }

        return $this->create($ownerId, [
            'academic_period_id' => $src['academic_period_id'],
            'teaching_schedule_id' => null,
            'subject_id' => $src['subject_id'],
            'class_id' => $src['class_id'],
            'plan_date' => '',
            'title' => (string) $src['title'] . ' (Salinan)',
            'topic' => (string) ($src['topic'] ?? ''),
            'learning_objectives' => (string) ($src['learning_objectives'] ?? ''),
            'learning_materials' => (string) ($src['learning_materials'] ?? ''),
            'learning_activities' => (string) ($src['learning_activities'] ?? ''),
            'assessment_plan' => (string) ($src['assessment_plan'] ?? ''),
            'reflection' => '',
            'status' => 'draft',
        ]);
    }

    public function delete(int $ownerId, int $id): void
    {
        $stmt = $this->db->pdo()->prepare(
            'DELETE FROM lesson_plans WHERE owner_user_id = :owner_id AND id = :id'
        );
        $stmt->execute([':owner_id' => $ownerId, ':id' => $id]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAttachments(int $lessonPlanId): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT d.*
             FROM documents d
             JOIN lesson_plan_documents lpd ON lpd.document_id = d.id
             WHERE lpd.lesson_plan_id = :plan_id
             ORDER BY lpd.created_at DESC'
        );
        $stmt->execute([':plan_id' => $lessonPlanId]);
        return $stmt->fetchAll();
    }

    public function attachDocument(int $lessonPlanId, int $documentId): void
    {
        $stmt = $this->db->pdo()->prepare(
            'INSERT OR IGNORE INTO lesson_plan_documents (lesson_plan_id, document_id, created_at)
             VALUES (:plan_id, :doc_id, :created_at)'
        );
        $stmt->execute([
            ':plan_id' => $lessonPlanId,
            ':doc_id' => $documentId,
            ':created_at' => DateTimeHelper::nowUtc(),
        ]);
    }

    public function detachDocument(int $lessonPlanId, int $documentId): void
    {
        $stmt = $this->db->pdo()->prepare(
            'DELETE FROM lesson_plan_documents WHERE lesson_plan_id = :plan_id AND document_id = :doc_id'
        );
        $stmt->execute([':plan_id' => $lessonPlanId, ':doc_id' => $documentId]);
    }

    /**
     * @return array{draft: int, ready: int, used: int, archived: int, total: int}
     */
    public function statusCounts(int $ownerId): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT status, COUNT(*) AS cnt FROM lesson_plans WHERE owner_user_id = :owner_id GROUP BY status'
        );
        $stmt->execute([':owner_id' => $ownerId]);
        $counts = ['draft' => 0, 'ready' => 0, 'used' => 0, 'archived' => 0, 'total' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $st = (string) $row['status'];
            $cnt = (int) $row['cnt'];
            if (isset($counts[$st])) {
                $counts[$st] = $cnt;
            }
            $counts['total'] += $cnt;
        }
        return $counts;
    }
}
