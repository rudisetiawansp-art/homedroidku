<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Database;
use App\Core\DateTimeHelper;
use PDO;
use RuntimeException;

final class ProductionRepository
{
    public const STATUSES = ['queued', 'in_progress', 'done', 'cancelled'];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(string $statusFilter = '', string $search = ''): array
    {
        $where = [];
        $params = [];

        if (in_array($statusFilter, self::STATUSES, true)) {
            $where[] = 'pt.status = :status';
            $params[':status'] = $statusFilter;
        }

        if ($search !== '') {
            $where[] = '(o.order_no LIKE :q1 OR c.name LIKE :q2 OR oi.product_name_snapshot LIKE :q3 OR pt.notes LIKE :q4)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT pt.*,
                    o.order_no,
                    o.status AS order_status,
                    o.pickup_at,
                    c.name AS customer_name,
                    oi.product_name_snapshot,
                    oi.unit_name_snapshot,
                    oi.item_notes,
                    assignee.full_name AS assignee_name
             FROM production_tasks pt
             JOIN orders o ON o.id = pt.order_id
             JOIN customers c ON c.id = o.customer_id
             JOIN order_items oi ON oi.id = pt.order_item_id
             LEFT JOIN users assignee ON assignee.id = pt.assigned_to
             {$whereSql}
             ORDER BY
               CASE pt.status WHEN 'in_progress' THEN 0 WHEN 'queued' THEN 1 WHEN 'done' THEN 2 ELSE 3 END,
               pt.due_at ASC,
               pt.id ASC
             LIMIT 250"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listOpenQueue(int $limit = 6): array
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT pt.*,
                    o.order_no,
                    c.name AS customer_name,
                    oi.product_name_snapshot,
                    oi.unit_name_snapshot,
                    assignee.full_name AS assignee_name
             FROM production_tasks pt
             JOIN orders o ON o.id = pt.order_id
             JOIN customers c ON c.id = o.customer_id
             JOIN order_items oi ON oi.id = pt.order_item_id
             LEFT JOIN users assignee ON assignee.id = pt.assigned_to
             WHERE pt.status IN ('queued', 'in_progress')
             ORDER BY pt.due_at ASC, pt.id ASC
             LIMIT :limit"
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT pt.*, o.order_no, o.status AS order_status, oi.product_name_snapshot, oi.unit_name_snapshot
             FROM production_tasks pt
             JOIN orders o ON o.id = pt.order_id
             JOIN order_items oi ON oi.id = pt.order_item_id
             WHERE pt.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Update production task and synchronize parent order status atomically:
     * - If task becomes in_progress while order is confirmed -> order becomes in_production.
     * - If all non-cancelled tasks of the order are done while order is confirmed/in_production -> order becomes ready.
     *
     * @return array{order_id: int, order_status_synced: ?string}
     */
    public function updateTask(
        int $taskId,
        string $status,
        int $completedQuantityMilli,
        ?int $assignedTo,
        string $notes
    ): array {
        if (!in_array($status, self::STATUSES, true)) {
            throw new RuntimeException('Status produksi tidak valid.');
        }
        if ($completedQuantityMilli < 0) {
            throw new RuntimeException('Jumlah selesai tidak boleh negatif.');
        }

        return $this->db->transaction(static function (PDO $pdo) use ($taskId, $status, $completedQuantityMilli, $assignedTo, $notes): array {
            $stmt = $pdo->prepare(
                'SELECT pt.id, pt.order_id, pt.planned_quantity_milli, o.status AS order_status
                 FROM production_tasks pt
                 JOIN orders o ON o.id = pt.order_id
                 WHERE pt.id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $taskId]);
            $task = $stmt->fetch();

            if (!is_array($task)) {
                throw new RuntimeException('Pekerjaan produksi tidak ditemukan.');
            }

            $finalCompleted = $completedQuantityMilli;
            if ($status === 'done' && $finalCompleted === 0) {
                $finalCompleted = (int) $task['planned_quantity_milli'];
            }

            $now = DateTimeHelper::nowUtc();
            $upd = $pdo->prepare(
                'UPDATE production_tasks
                 SET status = :status,
                     completed_quantity_milli = :completed_qty,
                     assigned_to = :assigned_to,
                     notes = :notes,
                     updated_at = :updated_at
                 WHERE id = :id'
            );
            $upd->execute([
                ':status' => $status,
                ':completed_qty' => $finalCompleted,
                ':assigned_to' => $assignedTo,
                ':notes' => trim($notes) !== '' ? trim($notes) : null,
                ':updated_at' => $now,
                ':id' => $taskId,
            ]);

            $orderId = (int) $task['order_id'];
            $orderStatus = (string) $task['order_status'];
            $syncedStatus = null;

            if ($status === 'in_progress' && $orderStatus === 'confirmed') {
                $pdo->prepare("UPDATE orders SET status = 'in_production', updated_at = :now WHERE id = :id")
                    ->execute([':now' => $now, ':id' => $orderId]);
                $syncedStatus = 'in_production';
            } elseif ($status === 'done' && in_array($orderStatus, ['confirmed', 'in_production'], true)) {
                $remStmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM production_tasks WHERE order_id = :order_id AND status IN ('queued', 'in_progress')"
                );
                $remStmt->execute([':order_id' => $orderId]);
                if ((int) $remStmt->fetchColumn() === 0) {
                    $pdo->prepare("UPDATE orders SET status = 'ready', updated_at = :now WHERE id = :id")
                        ->execute([':now' => $now, ':id' => $orderId]);
                    $syncedStatus = 'ready';
                }
            }

            return ['order_id' => $orderId, 'order_status_synced' => $syncedStatus];
        });
    }
}
