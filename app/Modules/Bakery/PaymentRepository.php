<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Database;
use App\Core\DateTimeHelper;
use PDO;
use RuntimeException;

final class PaymentRepository
{
    public const METHODS = ['cash', 'transfer', 'qris', 'other'];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByOrder(int $orderId): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT op.*, u.full_name AS receiver_name
             FROM order_payments op
             JOIN users u ON u.id = op.received_by
             WHERE op.order_id = :order_id
             ORDER BY op.paid_at DESC, op.id DESC'
        );
        $stmt->execute([':order_id' => $orderId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAll(string $statusFilter = '', string $methodFilter = '', string $search = ''): array
    {
        $where = [];
        $params = [];

        if (in_array($statusFilter, ['valid', 'voided'], true)) {
            $where[] = 'op.status = :status';
            $params[':status'] = $statusFilter;
        }

        if (in_array($methodFilter, self::METHODS, true)) {
            $where[] = 'op.payment_method = :method';
            $params[':method'] = $methodFilter;
        }

        if ($search !== '') {
            $where[] = '(o.order_no LIKE :q1 OR c.name LIKE :q2 OR op.reference_note LIKE :q3)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $this->db->pdo()->prepare(
            "SELECT op.*,
                    o.order_no,
                    o.status AS order_status,
                    c.name AS customer_name,
                    u.full_name AS receiver_name
             FROM order_payments op
             JOIN orders o ON o.id = op.order_id
             JOIN customers c ON c.id = o.customer_id
             JOIN users u ON u.id = op.received_by
             {$whereSql}
             ORDER BY op.paid_at DESC, op.id DESC
             LIMIT 250"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Record a customer payment AND its cash_transactions ledger row in one atomic transaction.
     * Rejects payments exceeding remaining balance or on cancelled orders.
     */
    public function recordPayment(
        int $orderId,
        int $amount,
        string $method,
        string $paidAtUtc,
        string $referenceNote,
        int $receivedBy
    ): int {
        if ($amount <= 0) {
            throw new RuntimeException('Nominal pembayaran harus lebih dari Rp 0.');
        }
        if (!in_array($method, self::METHODS, true)) {
            throw new RuntimeException('Metode pembayaran tidak valid.');
        }

        return $this->db->transaction(static function (PDO $pdo) use ($orderId, $amount, $method, $paidAtUtc, $referenceNote, $receivedBy): int {
            $stmtOrder = $pdo->prepare(
                "SELECT o.id, o.order_no, o.status,
                        COALESCE((SELECT SUM(oi.line_total) FROM order_items oi WHERE oi.order_id = o.id), 0) AS order_total,
                        COALESCE((SELECT SUM(op.amount) FROM order_payments op WHERE op.order_id = o.id AND op.status = 'valid'), 0) AS paid_total
                 FROM orders o
                 WHERE o.id = :id
                 LIMIT 1"
            );
            $stmtOrder->execute([':id' => $orderId]);
            $order = $stmtOrder->fetch();

            if (!is_array($order)) {
                throw new RuntimeException('Pesanan tidak ditemukan.');
            }
            if ((string) $order['status'] === 'cancelled') {
                throw new RuntimeException('Pesanan yang sudah dibatalkan tidak dapat menerima pembayaran.');
            }

            $remaining = ((int) $order['order_total']) - ((int) $order['paid_total']);
            if ($remaining <= 0) {
                throw new RuntimeException('Pesanan ini sudah lunas.');
            }
            if ($amount > $remaining) {
                throw new RuntimeException('Nominal pembayaran melebihi sisa tagihan (' . $remaining . ').');
            }

            $now = DateTimeHelper::nowUtc();

            $insPay = $pdo->prepare(
                "INSERT INTO order_payments
                   (order_id, amount, payment_method, paid_at, reference_note, status, received_by, created_at)
                 VALUES
                   (:order_id, :amount, :method, :paid_at, :note, 'valid', :received_by, :created_at)"
            );
            $insPay->execute([
                ':order_id' => $orderId,
                ':amount' => $amount,
                ':method' => $method,
                ':paid_at' => $paidAtUtc,
                ':note' => trim($referenceNote) !== '' ? trim($referenceNote) : null,
                ':received_by' => $receivedBy,
                ':created_at' => $now,
            ]);
            $paymentId = (int) $pdo->lastInsertId();

            // Atomic cash ledger entry
            $desc = 'Pembayaran pesanan ' . (string) $order['order_no'];
            if (trim($referenceNote) !== '') {
                $desc .= ' — ' . trim($referenceNote);
            }

            $insCash = $pdo->prepare(
                "INSERT INTO cash_transactions
                   (source_key, direction, category, source_type, source_id, amount, payment_method, occurred_at, description, created_by, created_at)
                 VALUES
                   (:source_key, 'in', 'order_payment', 'order_payment', :source_id, :amount, :method, :occurred_at, :description, :created_by, :created_at)"
            );
            $insCash->execute([
                ':source_key' => 'order_payment:' . $paymentId,
                ':source_id' => $paymentId,
                ':amount' => $amount,
                ':method' => $method,
                ':occurred_at' => $paidAtUtc,
                ':description' => $desc,
                ':created_by' => $receivedBy,
                ':created_at' => $now,
            ]);

            return $paymentId;
        });
    }

    /**
     * Void/reverse a payment without deleting history, writing an opposite cash_transactions ledger entry.
     *
     * @return array{order_id: int, amount: int}
     */
    public function voidPayment(int $paymentId, string $voidReason, int $actorId): array
    {
        $cleanReason = trim($voidReason);
        if ($cleanReason === '') {
            throw new RuntimeException('Alasan pembatalan (void) pembayaran wajib diisi.');
        }

        return $this->db->transaction(static function (PDO $pdo) use ($paymentId, $cleanReason, $actorId): array {
            $stmt = $pdo->prepare(
                'SELECT op.*, o.order_no
                 FROM order_payments op
                 JOIN orders o ON o.id = op.order_id
                 WHERE op.id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $paymentId]);
            $payment = $stmt->fetch();

            if (!is_array($payment)) {
                throw new RuntimeException('Data pembayaran tidak ditemukan.');
            }
            if ((string) $payment['status'] !== 'valid') {
                throw new RuntimeException('Pembayaran ini sudah dibatalkan (void) sebelumnya.');
            }

            $now = DateTimeHelper::nowUtc();

            $upd = $pdo->prepare(
                "UPDATE order_payments SET status = 'voided', void_reason = :reason WHERE id = :id"
            );
            $upd->execute([
                ':reason' => $cleanReason,
                ':id' => $paymentId,
            ]);

            $insReversal = $pdo->prepare(
                "INSERT INTO cash_transactions
                   (source_key, direction, category, source_type, source_id, amount, payment_method, occurred_at, description, created_by, created_at)
                 VALUES
                   (:source_key, 'out', 'order_payment_void', 'order_payment', :source_id, :amount, :method, :occurred_at, :description, :created_by, :created_at)"
            );
            $insReversal->execute([
                ':source_key' => 'order_payment_void:' . $paymentId,
                ':source_id' => $paymentId,
                ':amount' => (int) $payment['amount'],
                ':method' => (string) $payment['payment_method'],
                ':occurred_at' => $now,
                ':description' => 'Void pembayaran #' . $paymentId . ' (' . (string) $payment['order_no'] . '): ' . $cleanReason,
                ':created_by' => $actorId,
                ':created_at' => $now,
            ]);

            return [
                'order_id' => (int) $payment['order_id'],
                'amount' => (int) $payment['amount'],
            ];
        });
    }

    /**
     * Net cash received from order_payments ledger (in minus void out).
     */
    public function totalNetReceipts(): int
    {
        $stmt = $this->db->pdo()->query(
            "SELECT COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0)
             FROM cash_transactions
             WHERE source_type = 'order_payment'"
        );
        return $stmt !== false ? (int) $stmt->fetchColumn() : 0;
    }
}
