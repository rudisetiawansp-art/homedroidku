<?php

declare(strict_types=1);

namespace App\Modules\Teaching;

use App\Core\Database;
use App\Core\DateTimeHelper;

final class TeachingScheduleRepository
{
    public const WEEKDAYS = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(int $ownerId, ?int $periodId = null, bool $onlyActive = false): array
    {
        $where = ['ts.owner_user_id = :owner_id'];
        $params = [':owner_id' => $ownerId];

        if ($periodId !== null && $periodId > 0) {
            $where[] = 'ts.academic_period_id = :period_id';
            $params[':period_id'] = $periodId;
        }
        if ($onlyActive) {
            $where[] = 'ts.is_active = 1';
        }

        $whereSql = implode(' AND ', $where);

        $stmt = $this->db->pdo()->prepare(
            "SELECT ts.*,
                    s.name AS subject_name,
                    s.code AS subject_code,
                    c.name AS class_name,
                    c.grade_level,
                    ap.label AS period_label
             FROM teaching_schedules ts
             JOIN subjects s ON s.id = ts.subject_id
             JOIN classes c ON c.id = ts.class_id
             LEFT JOIN academic_periods ap ON ap.id = ts.academic_period_id
             WHERE {$whereSql}
             ORDER BY ts.weekday ASC, ts.start_time ASC, ts.id ASC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByWeekday(int $ownerId, int $weekday, ?int $activePeriodId = null): array
    {
        $params = [':owner_id' => $ownerId, ':weekday' => $weekday];
        $periodClause = '';
        if ($activePeriodId !== null) {
            $periodClause = 'AND (ts.academic_period_id = :period_id OR ts.academic_period_id IS NULL)';
            $params[':period_id'] = $activePeriodId;
        }

        $stmt = $this->db->pdo()->prepare(
            "SELECT ts.*,
                    s.name AS subject_name,
                    c.name AS class_name,
                    ap.label AS period_label
             FROM teaching_schedules ts
             JOIN subjects s ON s.id = ts.subject_id
             JOIN classes c ON c.id = ts.class_id
             LEFT JOIN academic_periods ap ON ap.id = ts.academic_period_id
             WHERE ts.owner_user_id = :owner_id AND ts.weekday = :weekday AND ts.is_active = 1 {$periodClause}
             ORDER BY ts.start_time ASC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $ownerId, int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT ts.*, s.name AS subject_name, c.name AS class_name
             FROM teaching_schedules ts
             JOIN subjects s ON s.id = ts.subject_id
             JOIN classes c ON c.id = ts.class_id
             WHERE ts.owner_user_id = :owner_id AND ts.id = :id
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
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO teaching_schedules
               (owner_user_id, academic_period_id, subject_id, class_id, weekday, start_time, end_time, room, notes, is_active, created_at)
             VALUES
               (:owner_id, :period_id, :subject_id, :class_id, :weekday, :start_time, :end_time, :room, :notes, 1, :created_at)'
        );
        $stmt->execute([
            ':owner_id' => $ownerId,
            ':period_id' => $data['academic_period_id'] ?: null,
            ':subject_id' => (int) $data['subject_id'],
            ':class_id' => (int) $data['class_id'],
            ':weekday' => (int) $data['weekday'],
            ':start_time' => (string) $data['start_time'],
            ':end_time' => (string) $data['end_time'],
            ':room' => $data['room'] !== '' ? (string) $data['room'] : null,
            ':notes' => $data['notes'] !== '' ? (string) $data['notes'] : null,
            ':created_at' => DateTimeHelper::nowUtc(),
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $ownerId, int $id, array $data): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE teaching_schedules
             SET academic_period_id = :period_id,
                 subject_id = :subject_id,
                 class_id = :class_id,
                 weekday = :weekday,
                 start_time = :start_time,
                 end_time = :end_time,
                 room = :room,
                 notes = :notes
             WHERE owner_user_id = :owner_id AND id = :id'
        );
        $stmt->execute([
            ':period_id' => $data['academic_period_id'] ?: null,
            ':subject_id' => (int) $data['subject_id'],
            ':class_id' => (int) $data['class_id'],
            ':weekday' => (int) $data['weekday'],
            ':start_time' => (string) $data['start_time'],
            ':end_time' => (string) $data['end_time'],
            ':room' => $data['room'] !== '' ? (string) $data['room'] : null,
            ':notes' => $data['notes'] !== '' ? (string) $data['notes'] : null,
            ':owner_id' => $ownerId,
            ':id' => $id,
        ]);
    }

    public function setActive(int $ownerId, int $id, bool $active): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE teaching_schedules SET is_active = :active WHERE owner_user_id = :owner_id AND id = :id'
        );
        $stmt->execute([':active' => $active ? 1 : 0, ':owner_id' => $ownerId, ':id' => $id]);
    }

    public function delete(int $ownerId, int $id): void
    {
        $stmt = $this->db->pdo()->prepare(
            'DELETE FROM teaching_schedules WHERE owner_user_id = :owner_id AND id = :id'
        );
        $stmt->execute([':owner_id' => $ownerId, ':id' => $id]);
    }
}
