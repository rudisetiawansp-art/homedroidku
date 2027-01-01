<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Database;
use App\Core\DateTimeHelper;
use App\Shared\FormatHelper;
use PDO;
use RuntimeException;

final class IngredientRepository
{
    public const MANUAL_MOVEMENT_TYPES = ['adjustment_in', 'adjustment_out', 'waste_out', 'return_in'];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * List ingredients with computed stock from SUM(stock_movements.quantity_delta_milli)
     * and latest known unit_cost_snapshot.
     *
     * @return list<array<string, mixed>>
     */
    public function listWithStock(string $search = '', string $activeFilter = '1', bool $lowStockOnly = false): array
    {
        $where = [];
        $params = [];

        if ($activeFilter === '1' || $activeFilter === '0') {
            $where[] = 'i.is_active = :active';
            $params[':active'] = (int) $activeFilter;
        }
        if ($search !== '') {
            $where[] = '(i.name LIKE :q1 OR i.base_unit LIKE :q2 OR i.notes LIKE :q3)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT i.*,
                    COALESCE((SELECT SUM(sm.quantity_delta_milli) FROM stock_movements sm WHERE sm.ingredient_id = i.id), 0) AS current_stock_milli,
                    COALESCE((
                        SELECT sm.unit_cost_snapshot
                        FROM stock_movements sm
                        WHERE sm.ingredient_id = i.id AND sm.unit_cost_snapshot IS NOT NULL
                        ORDER BY sm.id DESC
                        LIMIT 1
                    ), 0) AS latest_unit_cost
             FROM ingredients i
             {$whereSql}
             ORDER BY i.is_active DESC, i.name COLLATE NOCASE ASC
             LIMIT 300"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $out = [];
        foreach ($rows as $row) {
            $stock = (int) $row['current_stock_milli'];
            $minStock = (int) $row['minimum_stock_milli'];
            $unitCost = (int) $row['latest_unit_cost'];
            $row['current_stock_milli'] = $stock;
            $row['minimum_stock_milli'] = $minStock;
            $row['latest_unit_cost'] = $unitCost;
            $row['is_low_stock'] = (int) $row['is_active'] === 1 && $stock <= $minStock;
            $row['stock_value'] = $stock > 0 ? FormatHelper::computeLineTotal($stock, $unitCost) : 0;

            if ($lowStockOnly && !$row['is_low_stock']) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allActive(): array
    {
        return $this->listWithStock('', '1', false);
    }

    public function countLowStock(): int
    {
        return count($this->listWithStock('', '1', true));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT i.*,
                    COALESCE((SELECT SUM(sm.quantity_delta_milli) FROM stock_movements sm WHERE sm.ingredient_id = i.id), 0) AS current_stock_milli,
                    COALESCE((
                        SELECT sm.unit_cost_snapshot
                        FROM stock_movements sm
                        WHERE sm.ingredient_id = i.id AND sm.unit_cost_snapshot IS NOT NULL
                        ORDER BY sm.id DESC
                        LIMIT 1
                    ), 0) AS latest_unit_cost
             FROM ingredients i
             WHERE i.id = :id
             LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $row['current_stock_milli'] = (int) $row['current_stock_milli'];
        $row['latest_unit_cost'] = (int) $row['latest_unit_cost'];
        return $row;
    }

    public function nameExists(string $name, ?int $excludeId = null): bool
    {
        $sql = 'SELECT 1 FROM ingredients WHERE lower(name) = lower(:name)';
        $params = [':name' => trim($name)];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $now = DateTimeHelper::nowUtc();
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO ingredients (name, base_unit, minimum_stock_milli, is_active, notes, created_at, updated_at)
             VALUES (:name, :base_unit, :min_stock, 1, :notes, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':name' => trim((string) $data['name']),
            ':base_unit' => trim((string) $data['base_unit']),
            ':min_stock' => (int) $data['minimum_stock_milli'],
            ':notes' => trim((string) ($data['notes'] ?? '')) !== '' ? trim((string) $data['notes']) : null,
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
            'UPDATE ingredients
             SET name = :name, base_unit = :base_unit, minimum_stock_milli = :min_stock, notes = :notes, updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':name' => trim((string) $data['name']),
            ':base_unit' => trim((string) $data['base_unit']),
            ':min_stock' => (int) $data['minimum_stock_milli'],
            ':notes' => trim((string) ($data['notes'] ?? '')) !== '' ? trim((string) $data['notes']) : null,
            ':updated_at' => DateTimeHelper::nowUtc(),
            ':id' => $id,
        ]);
    }

    public function setActive(int $id, bool $active): void
    {
        $stmt = $this->db->pdo()->prepare(
            'UPDATE ingredients SET is_active = :active, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            ':active' => $active ? 1 : 0,
            ':updated_at' => DateTimeHelper::nowUtc(),
            ':id' => $id,
        ]);
    }

    /**
     * Record a manual stock adjustment/waste/return movement atomically.
     * Enforces mandatory reason and strictly prohibits negative stock.
     */
    public function recordManualMovement(
        int $ingredientId,
        string $movementType,
        int $quantityAbsMilli,
        ?int $unitCostSnapshot,
        string $reason,
        int $actorId
    ): int {
        if (!in_array($movementType, self::MANUAL_MOVEMENT_TYPES, true)) {
            throw new RuntimeException('Jenis pergerakan stok manual tidak valid.');
        }
        if ($quantityAbsMilli <= 0) {
            throw new RuntimeException('Kuantitas mutasi stok harus lebih dari 0.');
        }
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new RuntimeException('Alasan penyesuaian/mutasi stok wajib diisi.');
        }

        $isInbound = in_array($movementType, ['adjustment_in', 'return_in'], true);
        $delta = $isInbound ? $quantityAbsMilli : -$quantityAbsMilli;

        return $this->db->transaction(static function (PDO $pdo) use ($ingredientId, $movementType, $delta, $isInbound, $unitCostSnapshot, $cleanReason, $actorId): int {
            $chk = $pdo->prepare('SELECT id, name, base_unit FROM ingredients WHERE id = :id LIMIT 1');
            $chk->execute([':id' => $ingredientId]);
            $ing = $chk->fetch();
            if (!is_array($ing)) {
                throw new RuntimeException('Bahan baku tidak ditemukan.');
            }

            if (!$isInbound) {
                $balStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity_delta_milli), 0) FROM stock_movements WHERE ingredient_id = :id');
                $balStmt->execute([':id' => $ingredientId]);
                $current = (int) $balStmt->fetchColumn();
                if (($current + $delta) < 0) {
                    throw new RuntimeException(
                        'Stok ' . (string) $ing['name'] . ' tidak mencukupi (tersedia '
                        . FormatHelper::formatMilli($current) . ' ' . (string) $ing['base_unit'] . '). Stok tidak boleh negatif.'
                    );
                }
            }

            $sourceKey = 'manual_stock:' . gmdate('YmdHis') . ':' . bin2hex(random_bytes(6));
            $stmt = $pdo->prepare(
                'INSERT INTO stock_movements
                   (ingredient_id, movement_type, quantity_delta_milli, source_key, unit_cost_snapshot, source_type, source_id, reason, created_by, created_at)
                 VALUES
                   (:ingredient_id, :movement_type, :delta, :source_key, :unit_cost, :source_type, NULL, :reason, :created_by, :created_at)'
            );
            $stmt->execute([
                ':ingredient_id' => $ingredientId,
                ':movement_type' => $movementType,
                ':delta' => $delta,
                ':source_key' => $sourceKey,
                ':unit_cost' => $unitCostSnapshot,
                ':source_type' => $movementType,
                ':reason' => $cleanReason,
                ':created_by' => $actorId,
                ':created_at' => DateTimeHelper::nowUtc(),
            ]);

            return (int) $pdo->lastInsertId();
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listMovements(?int $ingredientId = null, int $limit = 80): array
    {
        $where = '';
        $params = [];
        if ($ingredientId !== null && $ingredientId > 0) {
            $where = 'WHERE sm.ingredient_id = :ing_id';
            $params[':ing_id'] = $ingredientId;
        }

        $stmt = $this->db->pdo()->prepare(
            "SELECT sm.*, i.name AS ingredient_name, i.base_unit, u.full_name AS actor_name
             FROM stock_movements sm
             JOIN ingredients i ON i.id = sm.ingredient_id
             JOIN users u ON u.id = sm.created_by
             {$where}
             ORDER BY sm.id DESC
             LIMIT :limit"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', max(1, min(300, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
