<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Database;
use App\Core\DateTimeHelper;
use App\Shared\FormatHelper;
use PDO;
use RuntimeException;

final class OrderRepository
{
    public const STATUSES = ['draft', 'confirmed', 'in_production', 'ready', 'completed', 'cancelled'];

    /** @var array<string, list<string>> */
    public const ALLOWED_TRANSITIONS = [
        'draft' => ['confirmed', 'cancelled'],
        'confirmed' => ['in_production', 'ready', 'completed', 'cancelled'],
        'in_production' => ['ready', 'completed', 'cancelled'],
        'ready' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(string $statusFilter = '', string $paymentFilter = '', string $search = ''): array
    {
        $where = [];
        $params = [];

        if ($statusFilter !== '' && in_array($statusFilter, self::STATUSES, true)) {
            $where[] = 'o.status = :status';
            $params[':status'] = $statusFilter;
        }

        if ($search !== '') {
            $where[] = '(o.order_no LIKE :q1 OR c.name LIKE :q2 OR c.phone LIKE :q3 OR o.notes LIKE :q4)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT o.*,
                    c.name AS customer_name,
                    c.phone AS customer_phone,
                    u.full_name AS creator_name,
                    COALESCE((SELECT SUM(oi.line_total) FROM order_items oi WHERE oi.order_id = o.id), 0) AS order_total,
                    COALESCE((SELECT SUM(op.amount) FROM order_payments op WHERE op.order_id = o.id AND op.status = 'valid'), 0) AS paid_total,
                    (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             JOIN users u ON u.id = o.created_by
             {$whereSql}
             ORDER BY
               CASE WHEN o.status IN ('completed','cancelled') THEN 1 ELSE 0 END,
               o.pickup_at ASC,
               o.id DESC
             LIMIT 250"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $result = [];
        foreach ($rows as $row) {
            $orderTotal = (int) $row['order_total'];
            $paidTotal = (int) $row['paid_total'];
            $remaining = max(0, $orderTotal - $paidTotal);
            $row['order_total'] = $orderTotal;
            $row['paid_total'] = $paidTotal;
            $row['remaining_balance'] = $remaining;

            if ($paymentFilter === 'unpaid' && ($remaining <= 0 || $row['status'] === 'cancelled')) {
                continue;
            }
            if ($paymentFilter === 'paid' && ($remaining > 0 || $orderTotal <= 0)) {
                continue;
            }

            $result[] = $row;
        }

        return $result;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT o.*,
                    c.name AS customer_name,
                    c.phone AS customer_phone,
                    c.address AS customer_address,
                    u.full_name AS creator_name,
                    COALESCE((SELECT SUM(oi.line_total) FROM order_items oi WHERE oi.order_id = o.id), 0) AS order_total,
                    COALESCE((SELECT SUM(op.amount) FROM order_payments op WHERE op.order_id = o.id AND op.status = 'valid'), 0) AS paid_total
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             JOIN users u ON u.id = o.created_by
             WHERE o.id = :id
             LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $row['order_total'] = (int) $row['order_total'];
        $row['paid_total'] = (int) $row['paid_total'];
        $row['remaining_balance'] = max(0, $row['order_total'] - $row['paid_total']);
        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findItems(int $orderId): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT oi.*,
                    pt.id AS production_task_id,
                    pt.status AS production_status,
                    pt.completed_quantity_milli
             FROM order_items oi
             LEFT JOIN production_tasks pt ON pt.order_item_id = oi.id
             WHERE oi.order_id = :order_id
             ORDER BY oi.id ASC'
        );
        $stmt->execute([':order_id' => $orderId]);
        return $stmt->fetchAll();
    }

    /**
     * Create order + snapshot items (+ production tasks if confirmed) inside one atomic transaction.
     *
     * @param array{
     *   customer_id: int,
     *   order_date: string,
     *   pickup_at: string,
     *   status: string,
     *   notes: string,
     *   created_by: int
     * } $orderData
     * @param list<array{
     *   product_id: int,
     *   product_name_snapshot: string,
     *   unit_name_snapshot: string,
     *   quantity_milli: int,
     *   unit_price: int,
     *   item_notes: string
     * }> $items
     * @return array{id: int, order_no: string, order_total: int}
     */
    public function createWithItems(array $orderData, array $items): array
    {
        if ($items === []) {
            throw new RuntimeException('Pesanan harus memiliki minimal satu item produk.');
        }

        $initialStatus = $orderData['status'] === 'confirmed' ? 'confirmed' : 'draft';

        return $this->db->transaction(function (PDO $pdo) use ($orderData, $items, $initialStatus): array {
            $now = DateTimeHelper::nowUtc();
            $orderNo = $this->generateUniqueOrderNo($pdo);

            $stmtOrder = $pdo->prepare(
                'INSERT INTO orders
                   (order_no, customer_id, order_date, pickup_at, status, notes, created_by, confirmed_at, created_at, updated_at)
                 VALUES
                   (:order_no, :customer_id, :order_date, :pickup_at, :status, :notes, :created_by, :confirmed_at, :created_at, :updated_at)'
            );
            $stmtOrder->execute([
                ':order_no' => $orderNo,
                ':customer_id' => $orderData['customer_id'],
                ':order_date' => $orderData['order_date'],
                ':pickup_at' => $orderData['pickup_at'],
                ':status' => $initialStatus,
                ':notes' => $orderData['notes'] !== '' ? $orderData['notes'] : null,
                ':created_by' => $orderData['created_by'],
                ':confirmed_at' => $initialStatus === 'confirmed' ? $now : null,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $stmtItem = $pdo->prepare(
                'INSERT INTO order_items
                   (order_id, product_id, product_name_snapshot, unit_name_snapshot, quantity_milli, unit_price, line_total, item_notes, created_at)
                 VALUES
                   (:order_id, :product_id, :product_name_snapshot, :unit_name_snapshot, :quantity_milli, :unit_price, :line_total, :item_notes, :created_at)'
            );

            $orderTotal = 0;
            $insertedItems = [];
            foreach ($items as $item) {
                $lineTotal = FormatHelper::computeLineTotal($item['quantity_milli'], $item['unit_price']);
                $orderTotal += $lineTotal;

                $stmtItem->execute([
                    ':order_id' => $orderId,
                    ':product_id' => $item['product_id'],
                    ':product_name_snapshot' => $item['product_name_snapshot'],
                    ':unit_name_snapshot' => $item['unit_name_snapshot'],
                    ':quantity_milli' => $item['quantity_milli'],
                    ':unit_price' => $item['unit_price'],
                    ':line_total' => $lineTotal,
                    ':item_notes' => $item['item_notes'] !== '' ? $item['item_notes'] : null,
                    ':created_at' => $now,
                ]);
                $insertedItems[] = [
                    'id' => (int) $pdo->lastInsertId(),
                    'quantity_milli' => $item['quantity_milli'],
                ];
            }

            if ($initialStatus === 'confirmed') {
                $this->ensureProductionTasks($pdo, $orderId, $insertedItems, $orderData['pickup_at'], $orderData['created_by'], $now);
            }

            return ['id' => $orderId, 'order_no' => $orderNo, 'order_total' => $orderTotal];
        });
    }

    /**
     * Update a draft order (header + items). Non-draft orders cannot replace items.
     *
     * @param array{customer_id: int, pickup_at: string, notes: string} $orderData
     * @param list<array{
     *   product_id: int,
     *   product_name_snapshot: string,
     *   unit_name_snapshot: string,
     *   quantity_milli: int,
     *   unit_price: int,
     *   item_notes: string
     * }> $items
     */
    public function updateDraftWithItems(int $orderId, array $orderData, array $items): void
    {
        if ($items === []) {
            throw new RuntimeException('Pesanan harus memiliki minimal satu item produk.');
        }

        $this->db->transaction(static function (PDO $pdo) use ($orderId, $orderData, $items): void {
            $check = $pdo->prepare('SELECT status FROM orders WHERE id = :id LIMIT 1');
            $check->execute([':id' => $orderId]);
            $status = $check->fetchColumn();
            if ($status !== 'draft') {
                throw new RuntimeException('Hanya pesanan berstatus draft yang item-nya dapat diubah.');
            }

            $now = DateTimeHelper::nowUtc();

            $upd = $pdo->prepare(
                'UPDATE orders
                 SET customer_id = :customer_id, pickup_at = :pickup_at, notes = :notes, updated_at = :updated_at
                 WHERE id = :id'
            );
            $upd->execute([
                ':customer_id' => $orderData['customer_id'],
                ':pickup_at' => $orderData['pickup_at'],
                ':notes' => $orderData['notes'] !== '' ? $orderData['notes'] : null,
                ':updated_at' => $now,
                ':id' => $orderId,
            ]);

            $del = $pdo->prepare('DELETE FROM order_items WHERE order_id = :order_id');
            $del->execute([':order_id' => $orderId]);

            $stmtItem = $pdo->prepare(
                'INSERT INTO order_items
                   (order_id, product_id, product_name_snapshot, unit_name_snapshot, quantity_milli, unit_price, line_total, item_notes, created_at)
                 VALUES
                   (:order_id, :product_id, :product_name_snapshot, :unit_name_snapshot, :quantity_milli, :unit_price, :line_total, :item_notes, :created_at)'
            );

            foreach ($items as $item) {
                $lineTotal = FormatHelper::computeLineTotal($item['quantity_milli'], $item['unit_price']);
                $stmtItem->execute([
                    ':order_id' => $orderId,
                    ':product_id' => $item['product_id'],
                    ':product_name_snapshot' => $item['product_name_snapshot'],
                    ':unit_name_snapshot' => $item['unit_name_snapshot'],
                    ':quantity_milli' => $item['quantity_milli'],
                    ':unit_price' => $item['unit_price'],
                    ':line_total' => $lineTotal,
                    ':item_notes' => $item['item_notes'] !== '' ? $item['item_notes'] : null,
                    ':created_at' => $now,
                ]);
            }
        });
    }

    /**
     * Transition order status atomically:
     * - draft -> confirmed: auto-creates production_tasks per order_item
     * - * -> cancelled: requires reason, cancels non-done production_tasks, NEVER deletes payments
     */
    public function transitionStatus(int $orderId, string $nextStatus, int $actorId, string $cancellationReason = ''): void
    {
        $this->db->transaction(function (PDO $pdo) use ($orderId, $nextStatus, $actorId, $cancellationReason): void {
            $stmt = $pdo->prepare('SELECT id, status, pickup_at FROM orders WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $orderId]);
            $order = $stmt->fetch();
            if (!is_array($order)) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }

            $current = (string) $order['status'];
            $allowed = self::ALLOWED_TRANSITIONS[$current] ?? [];
            if (!in_array($nextStatus, $allowed, true)) {
                throw new RuntimeException("Transisi status dari {$current} ke {$nextStatus} tidak diizinkan.");
            }

            if ($nextStatus === 'cancelled' && trim($cancellationReason) === '') {
                throw new RuntimeException('Alasan pembatalan wajib diisi.');
            }

            $now = DateTimeHelper::nowUtc();

            $upd = $pdo->prepare(
                'UPDATE orders
                 SET status = :status,
                     confirmed_at = CASE WHEN :is_confirmed = 1 THEN COALESCE(confirmed_at, :ts1) ELSE confirmed_at END,
                     completed_at = CASE WHEN :is_completed = 1 THEN :ts2 ELSE completed_at END,
                     cancelled_at = CASE WHEN :is_cancelled = 1 THEN :ts3 ELSE cancelled_at END,
                     cancellation_reason = CASE WHEN :is_cancelled2 = 1 THEN :reason ELSE cancellation_reason END,
                     updated_at = :ts4
                 WHERE id = :id'
            );
            $upd->execute([
                ':status' => $nextStatus,
                ':is_confirmed' => $nextStatus === 'confirmed' ? 1 : 0,
                ':is_completed' => $nextStatus === 'completed' ? 1 : 0,
                ':is_cancelled' => $nextStatus === 'cancelled' ? 1 : 0,
                ':is_cancelled2' => $nextStatus === 'cancelled' ? 1 : 0,
                ':ts1' => $now,
                ':ts2' => $now,
                ':ts3' => $now,
                ':ts4' => $now,
                ':reason' => $nextStatus === 'cancelled' ? trim($cancellationReason) : null,
                ':id' => $orderId,
            ]);

            if ($nextStatus === 'confirmed') {
                $itemStmt = $pdo->prepare('SELECT id, quantity_milli FROM order_items WHERE order_id = :order_id ORDER BY id ASC');
                $itemStmt->execute([':order_id' => $orderId]);
                $items = $itemStmt->fetchAll();
                $this->ensureProductionTasks($pdo, $orderId, $items, (string) $order['pickup_at'], $actorId, $now);
            } elseif ($nextStatus === 'cancelled') {
                $cancelProd = $pdo->prepare(
                    "UPDATE production_tasks
                     SET status = 'cancelled', updated_at = :now
                     WHERE order_id = :order_id AND status IN ('queued', 'in_progress')"
                );
                $cancelProd->execute([':now' => $now, ':order_id' => $orderId]);
            }
        });
    }

    /**
     * Upcoming pickups for Dashboard & Bakery Summary.
     *
     * @return list<array<string, mixed>>
     */
    public function listUpcomingPickups(int $limit = 6): array
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT o.id, o.order_no, o.pickup_at, o.status, c.name AS customer_name,
                    COALESCE((SELECT SUM(oi.line_total) FROM order_items oi WHERE oi.order_id = o.id), 0) AS order_total,
                    COALESCE((SELECT SUM(op.amount) FROM order_payments op WHERE op.order_id = o.id AND op.status = 'valid'), 0) AS paid_total
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             WHERE o.status NOT IN ('completed', 'cancelled')
             ORDER BY o.pickup_at ASC
             LIMIT :limit"
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['order_total'] = (int) $row['order_total'];
            $row['paid_total'] = (int) $row['paid_total'];
            $row['remaining_balance'] = max(0, $row['order_total'] - $row['paid_total']);
        }
        return $rows;
    }

    /**
     * Live aggregate metrics for Dashboard & Bakery Summary (never dummy numbers).
     *
     * @return array{
     *   active_orders: int,
     *   unpaid_orders: int,
     *   total_receivables: int,
     *   open_production_tasks: int
     * }
     */
    public function summaryMetrics(): array
    {
        $stmt = $this->db->pdo()->query(
            "SELECT o.id,
                    COALESCE((SELECT SUM(oi.line_total) FROM order_items oi WHERE oi.order_id = o.id), 0) AS order_total,
                    COALESCE((SELECT SUM(op.amount) FROM order_payments op WHERE op.order_id = o.id AND op.status = 'valid'), 0) AS paid_total
             FROM orders o
             WHERE o.status <> 'cancelled'"
        );
        $rows = $stmt !== false ? $stmt->fetchAll() : [];

        $unpaidCount = 0;
        $totalReceivables = 0;
        foreach ($rows as $row) {
            $rem = max(0, ((int) $row['order_total']) - ((int) $row['paid_total']));
            if ($rem > 0) {
                $unpaidCount++;
                $totalReceivables += $rem;
            }
        }

        $activeOrders = (int) $this->db->pdo()
            ->query("SELECT COUNT(*) FROM orders WHERE status NOT IN ('completed', 'cancelled')")
            ->fetchColumn();

        $openProd = (int) $this->db->pdo()
            ->query("SELECT COUNT(*) FROM production_tasks WHERE status IN ('queued', 'in_progress')")
            ->fetchColumn();

        return [
            'active_orders' => $activeOrders,
            'unpaid_orders' => $unpaidCount,
            'total_receivables' => $totalReceivables,
            'open_production_tasks' => $openProd,
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function ensureProductionTasks(PDO $pdo, int $orderId, array $items, string $dueAt, int $createdBy, string $now): void
    {
        $stmt = $pdo->prepare(
            "INSERT OR IGNORE INTO production_tasks
               (order_id, order_item_id, planned_quantity_milli, completed_quantity_milli, due_at, status, created_by, created_at, updated_at)
             VALUES
               (:order_id, :order_item_id, :planned_qty, 0, :due_at, 'queued', :created_by, :created_at, :updated_at)"
        );

        foreach ($items as $item) {
            $stmt->execute([
                ':order_id' => $orderId,
                ':order_item_id' => (int) $item['id'],
                ':planned_qty' => (int) $item['quantity_milli'],
                ':due_at' => $dueAt,
                ':created_by' => $createdBy,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
        }
    }

    private function generateUniqueOrderNo(PDO $pdo): string
    {
        $datePrefix = 'ORD-' . gmdate('Ymd') . '-';
        $stmt = $pdo->prepare('SELECT order_no FROM orders WHERE order_no LIKE :prefix ORDER BY order_no DESC LIMIT 1');
        $stmt->execute([':prefix' => $datePrefix . '%']);
        $lastNo = $stmt->fetchColumn();

        $seq = 1;
        if (is_string($lastNo) && str_starts_with($lastNo, $datePrefix)) {
            $tail = substr($lastNo, strlen($datePrefix));
            if (ctype_digit($tail)) {
                $seq = ((int) $tail) + 1;
            }
        }

        // Guard against any collision
        for ($i = 0; $i < 20; $i++) {
            $candidate = $datePrefix . str_pad((string) ($seq + $i), 4, '0', STR_PAD_LEFT);
            $chk = $pdo->prepare('SELECT 1 FROM orders WHERE order_no = :no LIMIT 1');
            $chk->execute([':no' => $candidate]);
            if ($chk->fetchColumn() === false) {
                return $candidate;
            }
        }

        return $datePrefix . strtoupper(bin2hex(random_bytes(3)));
    }
}
