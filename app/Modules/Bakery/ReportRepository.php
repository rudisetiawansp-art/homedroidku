<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\Database;
use PDO;

final class ReportRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Orders breakdown by status & gross sales (non-cancelled) within UTC date bounds.
     *
     * @return array{
     *   by_status: array<string, array{count: int, total: int}>,
     *   gross_sales: int,
     *   active_order_count: int
     * }
     */
    public function orderReport(string $startUtc, string $endUtc): array
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT o.status,
                    COUNT(*) AS order_count,
                    COALESCE(SUM((SELECT COALESCE(SUM(oi.line_total), 0) FROM order_items oi WHERE oi.order_id = o.id)), 0) AS total_amount
             FROM orders o
             WHERE o.order_date >= :start_utc AND o.order_date <= :end_utc
             GROUP BY o.status"
        );
        $stmt->execute([':start_utc' => $startUtc, ':end_utc' => $endUtc]);

        $byStatus = [];
        foreach (OrderRepository::STATUSES as $st) {
            $byStatus[$st] = ['count' => 0, 'total' => 0];
        }

        $grossSales = 0;
        $activeCount = 0;
        foreach ($stmt->fetchAll() as $row) {
            $st = (string) $row['status'];
            $cnt = (int) $row['order_count'];
            $tot = (int) $row['total_amount'];
            $byStatus[$st] = ['count' => $cnt, 'total' => $tot];
            if ($st !== 'cancelled') {
                $grossSales += $tot;
                $activeCount += $cnt;
            }
        }

        return [
            'by_status' => $byStatus,
            'gross_sales' => $grossSales,
            'active_order_count' => $activeCount,
        ];
    }

    /**
     * Cash flow strictly based on cash_transactions.occurred_at (actual cash date, not order creation date).
     *
     * @return array{
     *   cash_in: int,
     *   cash_out: int,
     *   net_cash: int,
     *   order_receipts_net: int,
     *   purchase_payments_net: int,
     *   expenses_total: int,
     *   ledger: list<array<string, mixed>>
     * }
     */
    public function cashReport(string $startUtc, string $endUtc): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT ct.*, u.full_name AS actor_name
             FROM cash_transactions ct
             JOIN users u ON u.id = ct.created_by
             WHERE ct.occurred_at >= :start_utc AND ct.occurred_at <= :end_utc
             ORDER BY ct.occurred_at DESC, ct.id DESC
             LIMIT 300'
        );
        $stmt->execute([':start_utc' => $startUtc, ':end_utc' => $endUtc]);
        $ledger = $stmt->fetchAll();

        $cashIn = 0;
        $cashOut = 0;
        $orderNet = 0;
        $purchaseNet = 0;
        $expensesTotal = 0;

        foreach ($ledger as $row) {
            $amt = (int) $row['amount'];
            $dir = (string) $row['direction'];
            $src = (string) $row['source_type'];

            if ($dir === 'in') {
                $cashIn += $amt;
            } else {
                $cashOut += $amt;
            }

            if ($src === 'order_payment') {
                $orderNet += ($dir === 'in' ? $amt : -$amt);
            } elseif ($src === 'ingredient_purchase_payment') {
                $purchaseNet += ($dir === 'out' ? $amt : -$amt);
            } elseif ($src === 'expense') {
                $expensesTotal += $amt;
            }
        }

        return [
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'net_cash' => $cashIn - $cashOut,
            'order_receipts_net' => $orderNet,
            'purchase_payments_net' => $purchaseNet,
            'expenses_total' => $expensesTotal,
            'ledger' => $ledger,
        ];
    }

    /**
     * Global net cash balance across all time (from cash_transactions).
     */
    public function totalCashBalance(): int
    {
        $stmt = $this->db->pdo()->query(
            "SELECT COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) FROM cash_transactions"
        );
        return $stmt !== false ? (int) $stmt->fetchColumn() : 0;
    }

    /**
     * Period ingredient purchases total, unpaid purchase payables (all time), operational expenses (period),
     * and recorded production HPP (period, from production_consumptions.total_cost).
     *
     * @return array{
     *   purchases_total_period: int,
     *   purchases_payable_all: int,
     *   expenses_total_period: int,
     *   recorded_hpp_period: int
     * }
     */
    public function costAndHppReport(string $startUtc, string $endUtc, string $startDate, string $endDate): array
    {
        $pPeriodStmt = $this->db->pdo()->prepare(
            "SELECT COALESCE(SUM(pi.line_total), 0)
             FROM purchase_items pi
             JOIN ingredient_purchases ip ON ip.id = pi.purchase_id
             WHERE ip.status <> 'cancelled' AND ip.purchased_at >= :s AND ip.purchased_at <= :e"
        );
        $pPeriodStmt->execute([':s' => $startUtc, ':e' => $endUtc]);
        $purchasesPeriod = (int) $pPeriodStmt->fetchColumn();

        $payableRows = $this->db->pdo()->query(
            "SELECT COALESCE((SELECT SUM(pi.line_total) FROM purchase_items pi WHERE pi.purchase_id = ip.id), 0) AS total,
                    COALESCE((SELECT SUM(pp.amount) FROM ingredient_purchase_payments pp WHERE pp.purchase_id = ip.id AND pp.status = 'valid'), 0) AS paid
             FROM ingredient_purchases ip
             WHERE ip.status <> 'cancelled'"
        );
        $payables = 0;
        if ($payableRows !== false) {
            foreach ($payableRows->fetchAll() as $r) {
                $payables += max(0, ((int) $r['total']) - ((int) $r['paid']));
            }
        }

        $expStmt = $this->db->pdo()->prepare(
            'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE expense_date >= :s AND expense_date <= :e'
        );
        $expStmt->execute([':s' => $startDate, ':e' => $endDate]);
        $expensesPeriod = (int) $expStmt->fetchColumn();

        $hppStmt = $this->db->pdo()->prepare(
            'SELECT COALESCE(SUM(total_cost), 0) FROM production_consumptions WHERE recorded_at >= :s AND recorded_at <= :e'
        );
        $hppStmt->execute([':s' => $startUtc, ':e' => $endUtc]);
        $hppPeriod = (int) $hppStmt->fetchColumn();

        return [
            'purchases_total_period' => $purchasesPeriod,
            'purchases_payable_all' => $payables,
            'expenses_total_period' => $expensesPeriod,
            'recorded_hpp_period' => $hppPeriod,
        ];
    }

    /**
     * Detailed orders list for period export (CSV/XLSX).
     *
     * @return list<array<string, mixed>>
     */
    public function exportOrders(string $startUtc, string $endUtc): array
    {
        $stmt = $this->db->pdo()->prepare(
            "SELECT o.order_no, o.order_date, o.pickup_at, o.status, c.name AS customer_name,
                    COALESCE((SELECT SUM(oi.line_total) FROM order_items oi WHERE oi.order_id = o.id), 0) AS order_total,
                    COALESCE((SELECT SUM(op.amount) FROM order_payments op WHERE op.order_id = o.id AND op.status = 'valid'), 0) AS paid_total
             FROM orders o
             JOIN customers c ON c.id = o.customer_id
             WHERE o.order_date >= :s AND o.order_date <= :e
             ORDER BY o.order_date ASC, o.id ASC"
        );
        $stmt->execute([':s' => $startUtc, ':e' => $endUtc]);
        return $stmt->fetchAll();
    }

    /**
     * Detailed recorded production consumptions (HPP) for period export.
     *
     * @return list<array<string, mixed>>
     */
    public function exportHppConsumptions(string $startUtc, string $endUtc): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT pc.recorded_at, o.order_no, oi.product_name_snapshot, i.name AS ingredient_name,
                    i.base_unit, pc.quantity_used_milli, pc.unit_cost_snapshot, pc.total_cost
             FROM production_consumptions pc
             JOIN production_tasks pt ON pt.id = pc.production_task_id
             JOIN orders o ON o.id = pt.order_id
             JOIN order_items oi ON oi.id = pt.order_item_id
             JOIN ingredients i ON i.id = pc.ingredient_id
             WHERE pc.recorded_at >= :s AND pc.recorded_at <= :e
             ORDER BY pc.recorded_at ASC, pc.id ASC'
        );
        $stmt->execute([':s' => $startUtc, ':e' => $endUtc]);
        return $stmt->fetchAll();
    }
}
