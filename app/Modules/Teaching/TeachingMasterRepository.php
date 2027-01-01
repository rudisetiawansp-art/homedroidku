<?php

declare(strict_types=1);

namespace App\Modules\Teaching;

use App\Core\Database;
use App\Core\DateTimeHelper;
use PDO;

final class TeachingMasterRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    // --- Academic Periods ---

    /**
     * @return list<array<string, mixed>>
     */
    public function listPeriods(int $ownerId): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT * FROM academic_periods
             WHERE owner_user_id = :owner_id
             ORDER BY is_active DESC, academic_year DESC, id DESC'
        );
        $stmt->execute([':owner_id' => $ownerId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActivePeriod(int $ownerId): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT * FROM academic_periods
             WHERE owner_user_id = :owner_id AND is_active = 1
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([':owner_id' => $ownerId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findPeriodById(int $ownerId, int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT * FROM academic_periods WHERE owner_user_id = :owner_id AND id = :id LIMIT 1'
        );
        $stmt->execute([':owner_id' => $ownerId, ':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function periodExists(int $ownerId, string $academicYear, string $semester): bool
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT 1 FROM academic_periods WHERE owner_user_id = :owner_id AND academic_year = :year AND semester = :sem LIMIT 1'
        );
        $stmt->execute([':owner_id' => $ownerId, ':year' => $academicYear, ':sem' => $semester]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createPeriod(int $ownerId, array $data): int
    {
        return $this->db->transaction(static function (PDO $pdo) use ($ownerId, $data): int {
            $isActive = !empty($data['is_active']) ? 1 : 0;
            if ($isActive === 1) {
                $pdo->prepare('UPDATE academic_periods SET is_active = 0 WHERE owner_user_id = :owner_id')
                    ->execute([':owner_id' => $ownerId]);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO academic_periods (owner_user_id, label, academic_year, semester, starts_on, ends_on, is_active, created_at)
                 VALUES (:owner_id, :label, :academic_year, :semester, :starts_on, :ends_on, :is_active, :created_at)'
            );
            $stmt->execute([
                ':owner_id' => $ownerId,
                ':label' => (string) $data['label'],
                ':academic_year' => (string) $data['academic_year'],
                ':semester' => (string) $data['semester'],
                ':starts_on' => $data['starts_on'] !== '' ? (string) $data['starts_on'] : null,
                ':ends_on' => $data['ends_on'] !== '' ? (string) $data['ends_on'] : null,
                ':is_active' => $isActive,
                ':created_at' => DateTimeHelper::nowUtc(),
            ]);
            return (int) $pdo->lastInsertId();
        });
    }

    public function setActivePeriod(int $ownerId, int $periodId): void
    {
        $this->db->transaction(static function (PDO $pdo) use ($ownerId, $periodId): void {
            $pdo->prepare('UPDATE academic_periods SET is_active = 0 WHERE owner_user_id = :owner_id')
                ->execute([':owner_id' => $ownerId]);
            $pdo->prepare('UPDATE academic_periods SET is_active = 1 WHERE owner_user_id = :owner_id AND id = :id')
                ->execute([':owner_id' => $ownerId, ':id' => $periodId]);
        });
    }

    // --- Subjects ---

    /**
     * @return list<array<string, mixed>>
     */
    public function listSubjects(int $ownerId, bool $onlyActive = false): array
    {
        $activeClause = $onlyActive ? 'AND is_active = 1' : '';
        $stmt = $this->db->pdo()->prepare(
            "SELECT * FROM subjects
             WHERE owner_user_id = :owner_id {$activeClause}
             ORDER BY is_active DESC, name COLLATE NOCASE ASC"
        );
        $stmt->execute([':owner_id' => $ownerId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findSubjectById(int $ownerId, int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT * FROM subjects WHERE owner_user_id = :owner_id AND id = :id LIMIT 1'
        );
        $stmt->execute([':owner_id' => $ownerId, ':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function subjectNameExists(int $ownerId, string $name): bool
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT 1 FROM subjects WHERE owner_user_id = :owner_id AND lower(name) = lower(:name) LIMIT 1'
        );
        $stmt->execute([':owner_id' => $ownerId, ':name' => trim($name)]);
        return $stmt->fetchColumn() !== false;
    }

    public function createSubject(int $ownerId, string $name, string $code): int
    {
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO subjects (owner_user_id, name, code, is_active, created_at)
             VALUES (:owner_id, :name, :code, 1, :created_at)'
        );
        $stmt->execute([
            ':owner_id' => $ownerId,
            ':name' => trim($name),
            ':code' => trim($code) !== '' ? trim($code) : null,
            ':created_at' => DateTimeHelper::nowUtc(),
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    public function setSubjectActive(int $ownerId, int $id, bool $active): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE subjects SET is_active = :active WHERE owner_user_id = :owner_id AND id = :id'
        );
        $stmt->execute([':active' => $active ? 1 : 0, ':owner_id' => $ownerId, ':id' => $id]);
    }

    // --- Classes ---

    /**
     * @return list<array<string, mixed>>
     */
    public function listClasses(int $ownerId, bool $onlyActive = false): array
    {
        $activeClause = $onlyActive ? 'AND is_active = 1' : '';
        $stmt = $this->db->pdo()->prepare(
            "SELECT * FROM classes
             WHERE owner_user_id = :owner_id {$activeClause}
             ORDER BY is_active DESC, academic_year DESC, name COLLATE NOCASE ASC"
        );
        $stmt->execute([':owner_id' => $ownerId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findClassById(int $ownerId, int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT * FROM classes WHERE owner_user_id = :owner_id AND id = :id LIMIT 1'
        );
        $stmt->execute([':owner_id' => $ownerId, ':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function classExists(int $ownerId, string $name, string $academicYear): bool
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT 1 FROM classes
             WHERE owner_user_id = :owner_id
               AND lower(name) = lower(:name)
               AND COALESCE(academic_year, '') = :year
             LIMIT 1"
        );
        $stmt->execute([
            ':owner_id' => $ownerId,
            ':name' => trim($name),
            ':year' => trim($academicYear),
        ]);
        return $stmt->fetchColumn() !== false;
    }

    public function createClass(int $ownerId, string $name, string $gradeLevel, string $academicYear, string $notes): int
    {
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO classes (owner_user_id, name, grade_level, academic_year, notes, is_active, created_at)
             VALUES (:owner_id, :name, :grade, :year, :notes, 1, :created_at)'
        );
        $stmt->execute([
            ':owner_id' => $ownerId,
            ':name' => trim($name),
            ':grade' => trim($gradeLevel) !== '' ? trim($gradeLevel) : null,
            ':year' => trim($academicYear) !== '' ? trim($academicYear) : null,
            ':notes' => trim($notes) !== '' ? trim($notes) : null,
            ':created_at' => DateTimeHelper::nowUtc(),
        ]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    public function setClassActive(int $ownerId, int $id, bool $active): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE classes SET is_active = :active WHERE owner_user_id = :owner_id AND id = :id'
        );
        $stmt->execute([':active' => $active ? 1 : 0, ':owner_id' => $ownerId, ':id' => $id]);
    }
}
