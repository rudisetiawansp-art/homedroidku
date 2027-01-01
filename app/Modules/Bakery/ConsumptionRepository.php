<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Database;
use App\Core\DateTimeHelper;
use App\Shared\FormatHelper;
use PDO;
use RuntimeException;

final class ConsumptionRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findTaskWithProduct(int $productionTaskId): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT pt.*,
                    o.order_no,
                    o.status AS order_status,
                    c.name AS customer_name,
                    oi.product_id,
                    oi.product_name_snapshot,
                    oi.unit_name_snapshot
             FROM production_tasks pt
             JOIN orders o ON o.id = pt.order_id
             JOIN customers c ON c.id = o.customer_id
             JOIN order_items oi ON oi.id = pt.order_item_id
             WHERE pt.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $productionTaskId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByTask(int $productionTaskId): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT pc.*, i.name AS ingredient_name, i.base_unit, u.full_name AS recorder_name
             FROM production_consumptions pc
             JOIN ingredients i ON i.id = pc.ingredient_id
             JOIN users u ON u.id = pc.recorded_by
             WHERE pc.production_task_id = :task_id
             ORDER BY pc.id ASC'
        );
        $stmt->execute([':task_id' => $productionTaskId]);
        return $stmt->fetchAll();
    }

    /**
     * Build draft ingredient requirements scaled from the active recipe for a production task.
     *
     * @return list<array{
     *   ingredient_id: int,
     *   ingredient_name: string,
     *   base_unit: string,
     *   suggested_quantity_milli: int,
     *   current_stock_milli: int,
     *   latest_unit_cost: int
     * }>
     */
    public function buildDraftFromRecipe(RecipeRepository $recipes, array $task): array
    {
        $productId = isset($task['product_id']) ? (int) $task['product_id'] : 0;
        if ($productId <= 0) {
            return [];
        }

        $recipe = $recipes->findActiveForProduct($productId);
        if ($recipe === null) {
            return [];
        }

        $items = $recipes->findItemsWithLatestCost((int) $recipe['id']);
        $outputMilli = max(1, (int) $recipe['output_quantity_milli']);
        $plannedMilli = max(1, (int) $task['planned_quantity_milli']);

        $draft = [];
        foreach ($items as $it) {
            $recipeItemQty = (int) $it['quantity_milli'];
            $scaled = intdiv(($recipeItemQty * $plannedMilli) + intdiv($outputMilli, 2), $outputMilli);
            if ($scaled <= 0) {
                $scaled = 1;
            }
            $draft[] = [
                'ingredient_id' => (int) $it['ingredient_id'],
                'ingredient_name' => (string) $it['ingredient_name'],
                'base_unit' => (string) $it['base_unit'],
                'suggested_quantity_milli' => $scaled,
                'current_stock_milli' => (int) $it['current_stock_milli'],
                'latest_unit_cost' => (int) $it['latest_unit_cost'],
            ];
        }

        return $draft;
    }

    /**
     * Atomically record actual production consumptions and outbound stock_movements (production_out).
     * Enforces non-negative stock and preserves historical unit_cost_snapshot for HPP.
     *
     * @param list<array{ingredient_id: int, quantity_used_milli: int}> $entries
     * @return array{count: int, total_cost: int}
     */
    public function commitConsumptions(int $productionTaskId, array $entries, int $actorId): array
    {
        if ($entries === []) {
            throw new RuntimeException('Masukkan minimal satu bahan dengan jumlah pemakaian > 0.');
        }

        return $this->db->transaction(static function (PDO $pdo) use ($productionTaskId, $entries, $actorId): array {
            $taskStmt = $pdo->prepare(
                'SELECT pt.id, pt.status, o.order_no
                 FROM production_tasks pt
                 JOIN orders o ON o.id = pt.order_id
                 WHERE pt.id = :id LIMIT 1'
            );
            $taskStmt->execute([':id' => $productionTaskId]);
            $task = $taskStmt->fetch();
            if (!is_array($task)) {
                throw new RuntimeException('Pekerjaan produksi tidak ditemukan.');
            }
            if ((string) $task['status'] === 'cancelled') {
                throw new RuntimeException('Tidak dapat mencatat konsumsi bahan pada produksi yang dibatalkan.');
            }

            $now = DateTimeHelper::nowUtc();
            $insCons = $pdo->prepare(
                'INSERT INTO production_consumptions
                   (production_task_id, ingredient_id, quantity_used_milli, unit_cost_snapshot, total_cost, recorded_by, recorded_at)
                 VALUES
                   (:task_id, :ingredient_id, :qty_used, :unit_cost, :total_cost, :recorded_by, :recorded_at)'
            );
            $insMove = $pdo->prepare(
                "INSERT INTO stock_movements
                   (ingredient_id, movement_type, quantity_delta_milli, source_key, unit_cost_snapshot, source_type, source_id, reason, created_by, created_at)
                 VALUES
                   (:ingredient_id, 'production_out', :delta, :source_key, :unit_cost, 'production_consumption', :source_id, :reason, :created_by, :created_at)"
            );

            $ingStmt = $pdo->prepare('SELECT id, name, base_unit FROM ingredients WHERE id = :id LIMIT 1');
            $balStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity_delta_milli), 0) FROM stock_movements WHERE ingredient_id = :id');
            $costStmt = $pdo->prepare(
                'SELECT unit_cost_snapshot FROM stock_movements
                 WHERE ingredient_id = :id AND unit_cost_snapshot IS NOT NULL
                 ORDER BY id DESC LIMIT 1'
            );

            $totalCost = 0;
            $count = 0;

            foreach ($entries as $entry) {
                $ingId = (int) $entry['ingredient_id'];
                $qtyMilli = (int) $entry['quantity_used_milli'];
                if ($qtyMilli <= 0) {
                    continue;
                }

                $ingStmt->execute([':id' => $ingId]);
                $ing = $ingStmt->fetch();
                if (!is_array($ing)) {
                    throw new RuntimeException("Bahan baku #{$ingId} tidak ditemukan.");
                }

                $balStmt->execute([':id' => $ingId]);
                $available = (int) $balStmt->fetchColumn();
                if ($available < $qtyMilli) {
                    throw new RuntimeException(
                        'Stok ' . (string) $ing['name'] . ' tidak cukup (tersedia '
                        . FormatHelper::formatMilli($available) . ' ' . (string) $ing['base_unit']
                        . ', dibutuhkan ' . FormatHelper::formatMilli($qtyMilli) . ' ' . (string) $ing['base_unit']
                        . '). Stok tidak boleh negatif.'
                    );
                }

                $costStmt->execute([':id' => $ingId]);
                $unitCost = (int) ($costStmt->fetchColumn() ?: 0);
                $lineCost = FormatHelper::computeLineTotal($qtyMilli, $unitCost);
                $totalCost += $lineCost;

                $insCons->execute([
                    ':task_id' => $productionTaskId,
                    ':ingredient_id' => $ingId,
                    ':qty_used' => $qtyMilli,
                    ':unit_cost' => $unitCost,
                    ':total_cost' => $lineCost,
                    ':recorded_by' => $actorId,
                    ':recorded_at' => $now,
                ]);
                $consumptionId = (int) $pdo->lastInsertId();

                $insMove->execute([
                    ':ingredient_id' => $ingId,
                    ':delta' => -$qtyMilli,
                    ':source_key' => 'production_consumption:' . $consumptionId,
                    ':unit_cost' => $unitCost,
                    ':source_id' => $consumptionId,
                    ':reason' => 'Konsumsi produksi ' . (string) $task['order_no'],
                    ':created_by' => $actorId,
                    ':created_at' => $now,
                ]);

                $count++;
            }

            if ($count === 0) {
                throw new RuntimeException('Tidak ada baris pemakaian bahan valid untuk disimpan.');
            }

            return ['count' => $count, 'total_cost' => $totalCost];
        });
    }
}
