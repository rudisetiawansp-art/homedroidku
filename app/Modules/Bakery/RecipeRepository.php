<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Database;
use App\Core\DateTimeHelper;
use App\Shared\FormatHelper;
use PDO;
use RuntimeException;

final class RecipeRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAll(string $productId = '', string $search = ''): array
    {
        $where = [];
        $params = [];

        if ($productId !== '' && ctype_digit($productId)) {
            $where[] = 'r.product_id = :product_id';
            $params[':product_id'] = (int) $productId;
        }
        if ($search !== '') {
            $where[] = '(r.name LIKE :q1 OR p.name LIKE :q2 OR r.instructions LIKE :q3)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT r.*,
                    p.name AS product_name,
                    p.unit_name AS product_unit,
                    p.selling_price AS product_selling_price,
                    u.full_name AS creator_name,
                    (SELECT COUNT(*) FROM recipe_items ri WHERE ri.recipe_id = r.id) AS item_count
             FROM recipes r
             JOIN products p ON p.id = r.product_id
             JOIN users u ON u.id = r.created_by
             {$whereSql}
             ORDER BY p.name COLLATE NOCASE ASC, r.is_active DESC, r.version_no DESC
             LIMIT 250"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $items = $this->findItemsWithLatestCost((int) $row['id']);
            $estBatchCost = 0;
            foreach ($items as $it) {
                $estBatchCost += FormatHelper::computeLineTotal((int) $it['quantity_milli'], (int) $it['latest_unit_cost']);
            }
            $outQty = max(1, (int) $row['output_quantity_milli']);
            $row['items'] = $items;
            $row['estimated_batch_cost'] = $estBatchCost;
            $row['estimated_unit_cost'] = intdiv(($estBatchCost * 1000) + intdiv($outQty, 2), $outQty);
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT r.*, p.name AS product_name, p.unit_name AS product_unit
             FROM recipes r
             JOIN products p ON p.id = r.product_id
             WHERE r.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Find active recipe for a product (highest active version_no).
     *
     * @return array<string, mixed>|null
     */
    public function findActiveForProduct(int $productId): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT r.*, p.name AS product_name, p.unit_name AS product_unit
             FROM recipes r
             JOIN products p ON p.id = r.product_id
             WHERE r.product_id = :product_id AND r.is_active = 1
             ORDER BY r.version_no DESC
             LIMIT 1'
        );
        $stmt->execute([':product_id' => $productId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findItemsWithLatestCost(int $recipeId): array
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT ri.*,
                    i.name AS ingredient_name,
                    i.base_unit,
                    COALESCE((SELECT SUM(sm.quantity_delta_milli) FROM stock_movements sm WHERE sm.ingredient_id = i.id), 0) AS current_stock_milli,
                    COALESCE((
                        SELECT sm.unit_cost_snapshot
                        FROM stock_movements sm
                        WHERE sm.ingredient_id = i.id AND sm.unit_cost_snapshot IS NOT NULL
                        ORDER BY sm.id DESC
                        LIMIT 1
                    ), 0) AS latest_unit_cost
             FROM recipe_items ri
             JOIN ingredients i ON i.id = ri.ingredient_id
             WHERE ri.recipe_id = :recipe_id
             ORDER BY ri.id ASC"
        );
        $stmt->execute([':recipe_id' => $recipeId]);
        return $stmt->fetchAll();
    }

    /**
     * Create a new recipe version atomically (auto-increments version_no per product).
     *
     * @param array{product_id: int, name: string, output_quantity_milli: int, instructions: string, is_active: int, created_by: int} $data
     * @param list<array{ingredient_id: int, quantity_milli: int, notes: string}> $items
     * @return array{id: int, version_no: int}
     */
    public function createVersion(array $data, array $items): array
    {
        if ($items === []) {
            throw new RuntimeException('Resep harus memiliki minimal satu bahan baku.');
        }

        return $this->db->transaction(static function (PDO $pdo) use ($data, $items): array {
            $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(version_no), 0) FROM recipes WHERE product_id = :pid');
            $maxStmt->execute([':pid' => $data['product_id']]);
            $nextVersion = ((int) $maxStmt->fetchColumn()) + 1;

            if ($data['is_active'] === 1) {
                $pdo->prepare('UPDATE recipes SET is_active = 0 WHERE product_id = :pid')
                    ->execute([':pid' => $data['product_id']]);
            }

            $ins = $pdo->prepare(
                'INSERT INTO recipes (product_id, version_no, name, output_quantity_milli, instructions, is_active, created_by, created_at)
                 VALUES (:product_id, :version_no, :name, :output_qty, :instructions, :is_active, :created_by, :created_at)'
            );
            $ins->execute([
                ':product_id' => $data['product_id'],
                ':version_no' => $nextVersion,
                ':name' => $data['name'],
                ':output_qty' => $data['output_quantity_milli'],
                ':instructions' => $data['instructions'] !== '' ? $data['instructions'] : null,
                ':is_active' => $data['is_active'],
                ':created_by' => $data['created_by'],
                ':created_at' => DateTimeHelper::nowUtc(),
            ]);
            $recipeId = (int) $pdo->lastInsertId();

            $insItem = $pdo->prepare(
                'INSERT INTO recipe_items (recipe_id, ingredient_id, quantity_milli, notes)
                 VALUES (:recipe_id, :ingredient_id, :quantity_milli, :notes)'
            );
            foreach ($items as $it) {
                $insItem->execute([
                    ':recipe_id' => $recipeId,
                    ':ingredient_id' => $it['ingredient_id'],
                    ':quantity_milli' => $it['quantity_milli'],
                    ':notes' => $it['notes'] !== '' ? $it['notes'] : null,
                ]);
            }

            return ['id' => $recipeId, 'version_no' => $nextVersion];
        });
    }

    public function activateVersion(int $recipeId): void
    {
        $this->db->transaction(static function (PDO $pdo) use ($recipeId): void {
            $stmt = $pdo->prepare('SELECT product_id FROM recipes WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $recipeId]);
            $productId = $stmt->fetchColumn();
            if ($productId === false) {
                throw new RuntimeException('Resep tidak ditemukan.');
            }
            $pdo->prepare('UPDATE recipes SET is_active = 0 WHERE product_id = :pid')->execute([':pid' => (int) $productId]);
            $pdo->prepare('UPDATE recipes SET is_active = 1 WHERE id = :id')->execute([':id' => $recipeId]);
        });
    }
}
