<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Database;
use App\Core\DateTimeHelper;
use App\Shared\FormatHelper;
use PDO;
use RuntimeException;

final class PurchaseRepository
{
    public const STATUSES = ['draft', 'received', 'cancelled'];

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
            $where[] = 'ip.status = :status';
            $params[':status'] = $statusFilter;
        }
        if ($search !== '') {
            $where[] = '(ip.purchase_no LIKE :q1 OR ip.supplier_name LIKE :q2 OR ip.notes LIKE :q3)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT ip.*,
                    u.full_name AS creator_name,
                    COALESCE((SELECT SUM(pi.line_total) FROM purchase_items pi WHERE pi.purchase_id = ip.id), 0) AS purchase_total,
                    COALESCE((SELECT SUM(pp.amount) FROM ingredient_purchase_payments pp WHERE pp.purchase_id = ip.id AND pp.status = 'valid'), 0) AS paid_total,
                    (SELECT COUNT(*) FROM purchase_items pi WHERE pi.purchase_id = ip.id) AS item_count
             FROM ingredient_purchases ip
             JOIN users u ON u.id = ip.created_by
             {$whereSql}
             ORDER BY ip.purchased_at DESC, ip.id DESC
             LIMIT 250"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['purchase_total'] = (int) $row['purchase_total'];
            $row['paid_total'] = (int) $row['paid_total'];
            $row['remaining_payable'] = max(0, $row['purchase_total'] - $row['paid_total']);
        }
        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT ip.*,
                    u.full_name AS creator_name,
                    COALESCE((SELECT SUM(pi.line_total) FROM purchase_items pi WHERE pi.purchase_id = ip.id), 0) AS purchase_total,
                    COALESCE((SELECT SUM(pp.amount) FROM ingredient_purchase_payments pp WHERE pp.purchase_id = ip.id AND pp.status = 'valid'), 0) AS paid_total
             FROM ingredient_purchases ip
             JOIN users u ON u.id = ip.created_by
             WHERE ip.id = :id
             LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $row['purchase_total'] = (int) $row['purchase_total'];
        $row['paid_total'] = (int) $row['paid_total'];
        $row['remaining_payable'] = max(0, $row['purchase_total'] - $row['paid_total']);
        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findItems(int $purchaseId): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT pi.*, i.name AS ingredient_name, i.base_unit
             FROM purchase_items pi
             JOIN ingredients i ON i.id = pi.ingredient_id
             WHERE pi.purchase_id = :purchase_id
             ORDER BY pi.id ASC'
        );
        $stmt->execute([':purchase_id' => $purchaseId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findPayments(int $purchaseId): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT pp.*, u.full_name AS payer_name
             FROM ingredient_purchase_payments pp
             JOIN users u ON u.id = pp.paid_by
             WHERE pp.purchase_id = :purchase_id
             ORDER BY pp.paid_at DESC, pp.id DESC'
        );
        $stmt->execute([':purchase_id' => $purchaseId]);
        return $stmt->fetchAll();
    }

    /**
     * Create ingredient purchase + items (+ stock_movements if status='received') atomically.
     *
     * @param array{supplier_name: string, purchased_at: string, notes: string, status: string, created_by: int} $data
     * @param list<array{ingredient_id: int, quantity_milli: int, unit_cost: int, notes: string}> $items
     * @return array{id: int, purchase_no: string, purchase_total: int}
     */
    public function createWithItems(array $data, array $items): array
    {
        if ($items === []) {
            throw new RuntimeException('Pembelian harus memiliki minimal satu item bahan.');
        }

        $status = $data['status'] === 'draft' ? 'draft' : 'received';

        return $this->db->transaction(function (PDO $pdo) use ($data, $items, $status): array {
            $now = DateTimeHelper::nowUtc();
            $purchaseNo = $this->generateUniquePurchaseNo($pdo);

            $insP = $pdo->prepare(
                'INSERT INTO ingredient_purchases (purchase_no, supplier_name, purchased_at, notes, status, created_by, created_at)
                 VALUES (:no, :supplier, :purchased_at, :notes, :status, :created_by, :created_at)'
            );
            $insP->execute([
                ':no' => $purchaseNo,
                ':supplier' => $data['supplier_name'] !== '' ? $data['supplier_name'] : null,
                ':purchased_at' => $data['purchased_at'],
                ':notes' => $data['notes'] !== '' ? $data['notes'] : null,
                ':status' => $status,
                ':created_by' => $data['created_by'],
                ':created_at' => $now,
            ]);
            $purchaseId = (int) $pdo->lastInsertId();

            $insItem = $pdo->prepare(
                'INSERT INTO purchase_items (purchase_id, ingredient_id, quantity_milli, unit_cost, line_total, notes)
                 VALUES (:purchase_id, :ingredient_id, :qty, :unit_cost, :line_total, :notes)'
            );

            $total = 0;
            $insertedItems = [];
            foreach ($items as $it) {
                $lineTotal = FormatHelper::computeLineTotal($it['quantity_milli'], $it['unit_cost']);
                $total += $lineTotal;

                $insItem->execute([
                    ':purchase_id' => $purchaseId,
                    ':ingredient_id' => $it['ingredient_id'],
                    ':qty' => $it['quantity_milli'],
                    ':unit_cost' => $it['unit_cost'],
                    ':line_total' => $lineTotal,
                    ':notes' => $it['notes'] !== '' ? $it['notes'] : null,
                ]);
                $insertedItems[] = [
                    'id' => (int) $pdo->lastInsertId(),
                    'ingredient_id' => $it['ingredient_id'],
                    'quantity_milli' => $it['quantity_milli'],
                    'unit_cost' => $it['unit_cost'],
                ];
            }

            if ($status === 'received') {
                $this->recordStockIns($pdo, $purchaseNo, $insertedItems, $data['created_by'], $now);
            }

            return ['id' => $purchaseId, 'purchase_no' => $purchaseNo, 'purchase_total' => $total];
        });
    }

    /**
     * Mark a draft purchase as received and atomically post purchase_in stock movements.
     */
    public function receiveDraft(int $purchaseId, int $actorId): void
    {
        $this->db->transaction(function (PDO $pdo) use ($purchaseId, $actorId): void {
            $stmt = $pdo->prepare('SELECT id, purchase_no, status FROM ingredient_purchases WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $purchaseId]);
            $p = $stmt->fetch();
            if (!is_array($p)) {
                throw new RuntimeException('Pembelian tidak ditemukan.');
            }
            if ((string) $p['status'] !== 'draft') {
                throw new RuntimeException('Hanya pembelian berstatus draft yang dapat diterima.');
            }

            $pdo->prepare("UPDATE ingredient_purchases SET status = 'received' WHERE id = :id")
                ->execute([':id' => $purchaseId]);

            $itStmt = $pdo->prepare('SELECT id, ingredient_id, quantity_milli, unit_cost FROM purchase_items WHERE purchase_id = :pid ORDER BY id ASC');
            $itStmt->execute([':pid' => $purchaseId]);
            $items = $itStmt->fetchAll();

            $this->recordStockIns($pdo, (string) $p['purchase_no'], $items, $actorId, DateTimeHelper::nowUtc());
        });
    }

    /**
     * Cancel a draft purchase (cannot cancel received purchase directly to protect stock ledger integrity).
     */
    public function cancelDraft(int $purchaseId): void
    {
        $this->db->transaction(static function (PDO $pdo) use ($purchaseId): void {
            $stmt = $pdo->prepare('SELECT status FROM ingredient_purchases WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $purchaseId]);
            $status = $stmt->fetchColumn();
            if ($status === false) {
                throw new RuntimeException('Pembelian tidak ditemukan.');
            }
            if ($status !== 'draft') {
                throw new RuntimeException('Pembelian yang sudah diterima tidak dapat dibatalkan langsung; gunakan penyesuaian/retur stok.');
            }
            $pdo->prepare("UPDATE ingredient_purchases SET status = 'cancelled' WHERE id = :id")
                ->execute([':id' => $purchaseId]);
        });
    }

    /**
     * Record staged payment for an ingredient purchase + cash_transactions (direction='out') atomically.
     */
    public function recordPayment(
        int $purchaseId,
        int $amount,
        string $method,
        string $paidAtUtc,
        string $referenceNote,
        int $actorId
    ): int {
        if ($amount <= 0) {
            throw new RuntimeException('Nominal pembayaran pembelian harus lebih dari Rp 0.');
        }
        if (!in_array($method, PaymentRepository::METHODS, true)) {
            throw new RuntimeException('Metode pembayaran tidak valid.');
        }

        return $this->db->transaction(static function (PDO $pdo) use ($purchaseId, $amount, $method, $paidAtUtc, $referenceNote, $actorId): int {
            $stmt = $pdo->prepare(
                "SELECT ip.id, ip.purchase_no, ip.status,
                        COALESCE((SELECT SUM(pi.line_total) FROM purchase_items pi WHERE pi.purchase_id = ip.id), 0) AS purchase_total,
                        COALESCE((SELECT SUM(pp.amount) FROM ingredient_purchase_payments pp WHERE pp.purchase_id = ip.id AND pp.status = 'valid'), 0) AS paid_total
                 FROM ingredient_purchases ip
                 WHERE ip.id = :id
                 LIMIT 1"
            );
            $stmt->execute([':id' => $purchaseId]);
            $p = $stmt->fetch();
            if (!is_array($p)) {
                throw new RuntimeException('Pembelian tidak ditemukan.');
            }
            if ((string) $p['status'] === 'cancelled') {
                throw new RuntimeException('Pembelian yang dibatalkan tidak dapat dibayar.');
            }

            $remaining = ((int) $p['purchase_total']) - ((int) $p['paid_total']);
            if ($remaining <= 0) {
                throw new RuntimeException('Pembelian ini sudah lunas.');
            }
            if ($amount > $remaining) {
                throw new RuntimeException('Nominal pembayaran melebihi sisa tagihan pembelian (' . $remaining . ').');
            }

            $now = DateTimeHelper::nowUtc();
            $ins = $pdo->prepare(
                "INSERT INTO ingredient_purchase_payments
                   (purchase_id, amount, payment_method, paid_at, reference_note, status, paid_by, created_at)
                 VALUES
                   (:purchase_id, :amount, :method, :paid_at, :note, 'valid', :paid_by, :created_at)"
            );
            $ins->execute([
                ':purchase_id' => $purchaseId,
                ':amount' => $amount,
                ':method' => $method,
                ':paid_at' => $paidAtUtc,
                ':note' => trim($referenceNote) !== '' ? trim($referenceNote) : null,
                ':paid_by' => $actorId,
                ':created_at' => $now,
            ]);
            $paymentId = (int) $pdo->lastInsertId();

            $desc = 'Pembayaran pembelian bahan ' . (string) $p['purchase_no'];
            if (trim($referenceNote) !== '') {
                $desc .= ' — ' . trim($referenceNote);
            }

            $pdo->prepare(
                "INSERT INTO cash_transactions
                   (source_key, direction, category, source_type, source_id, amount, payment_method, occurred_at, description, created_by, created_at)
                 VALUES
                   (:source_key, 'out', 'ingredient_purchase', 'ingredient_purchase_payment', :source_id, :amount, :method, :occurred_at, :description, :created_by, :created_at)"
            )->execute([
                ':source_key' => 'purchase_payment:' . $paymentId,
                ':source_id' => $paymentId,
                ':amount' => $amount,
                ':method' => $method,
                ':occurred_at' => $paidAtUtc,
                ':description' => $desc,
                ':created_by' => $actorId,
                ':created_at' => $now,
            ]);

            return $paymentId;
        });
    }

    /**
     * Void a purchase payment with mandatory reason and opposite cash_transactions reversal (direction='in').
     *
     * @return array{purchase_id: int, amount: int}
     */
    public function voidPayment(int $paymentId, string $reason, int $actorId): array
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new RuntimeException('Alasan void pembayaran pembelian wajib diisi.');
        }

        return $this->db->transaction(static function (PDO $pdo) use ($paymentId, $cleanReason, $actorId): array {
            $stmt = $pdo->prepare(
                'SELECT pp.*, ip.purchase_no
                 FROM ingredient_purchase_payments pp
                 JOIN ingredient_purchases ip ON ip.id = pp.purchase_id
                 WHERE pp.id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $paymentId]);
            $pay = $stmt->fetch();
            if (!is_array($pay)) {
                throw new RuntimeException('Pembayaran pembelian tidak ditemukan.');
            }
            if ((string) $pay['status'] !== 'valid') {
                throw new RuntimeException('Pembayaran pembelian ini sudah di-void sebelumnya.');
            }

            $now = DateTimeHelper::nowUtc();
            $pdo->prepare("UPDATE ingredient_purchase_payments SET status = 'voided', void_reason = :reason WHERE id = :id")
                ->execute([':reason' => $cleanReason, ':id' => $paymentId]);

            $pdo->prepare(
                "INSERT INTO cash_transactions
                   (source_key, direction, category, source_type, source_id, amount, payment_method, occurred_at, description, created_by, created_at)
                 VALUES
                   (:source_key, 'in', 'ingredient_purchase_void', 'ingredient_purchase_payment', :source_id, :amount, :method, :occurred_at, :description, :created_by, :created_at)"
            )->execute([
                ':source_key' => 'purchase_payment_void:' . $paymentId,
                ':source_id' => $paymentId,
                ':amount' => (int) $pay['amount'],
                ':method' => (string) $pay['payment_method'],
                ':occurred_at' => $now,
                ':description' => 'Void pembayaran pembelian #' . $paymentId . ' (' . (string) $pay['purchase_no'] . '): ' . $cleanReason,
                ':created_by' => $actorId,
                ':created_at' => $now,
            ]);

            return ['purchase_id' => (int) $pay['purchase_id'], 'amount' => (int) $pay['amount']];
        });
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function recordStockIns(PDO $pdo, string $purchaseNo, array $items, int $actorId, string $now): void
    {
        $stmt = $pdo->prepare(
            "INSERT OR IGNORE INTO stock_movements
               (ingredient_id, movement_type, quantity_delta_milli, source_key, unit_cost_snapshot, source_type, source_id, reason, created_by, created_at)
             VALUES
               (:ingredient_id, 'purchase_in', :qty, :source_key, :unit_cost, 'purchase_item', :source_id, :reason, :created_by, :created_at)"
        );

        foreach ($items as $it) {
            $itemId = (int) $it['id'];
            $stmt->execute([
                ':ingredient_id' => (int) $it['ingredient_id'],
                ':qty' => (int) $it['quantity_milli'],
                ':source_key' => 'purchase_item:' . $itemId,
                ':unit_cost' => (int) $it['unit_cost'],
                ':source_id' => $itemId,
                ':reason' => 'Pembelian bahan ' . $purchaseNo,
                ':created_by' => $actorId,
                ':created_at' => $now,
            ]);
        }
    }

    private function generateUniquePurchaseNo(PDO $pdo): string
    {
        $prefix = 'PUR-' . gmdate('Ymd') . '-';
        $stmt = $pdo->prepare('SELECT purchase_no FROM ingredient_purchases WHERE purchase_no LIKE :p ORDER BY purchase_no DESC LIMIT 1');
        $stmt->execute([':p' => $prefix . '%']);
        $last = $stmt->fetchColumn();

        $seq = 1;
        if (is_string($last) && str_starts_with($last, $prefix)) {
            $tail = substr($last, strlen($prefix));
            if (ctype_digit($tail)) {
                $seq = ((int) $tail) + 1;
            }
        }

        for ($i = 0; $i < 20; $i++) {
            $candidate = $prefix . str_pad((string) ($seq + $i), 4, '0', STR_PAD_LEFT);
            $chk = $pdo->prepare('SELECT 1 FROM ingredient_purchases WHERE purchase_no = :no LIMIT 1');
            $chk->execute([':no' => $candidate]);
            if ($chk->fetchColumn() === false) {
                return $candidate;
            }
        }

        return $prefix . strtoupper(bin2hex(random_bytes(3)));
    }
}
