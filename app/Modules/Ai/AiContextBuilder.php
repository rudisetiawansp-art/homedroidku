<?php

declare(strict_types=1);

namespace App\Modules\Ai;

use App\Core\DateTimeHelper;
use App\Modules\Bakery\OrderRepository;
use App\Modules\Bakery\ProductRepository;
use App\Modules\Bakery\ProductionRepository;
use App\Modules\Bakery\ReportRepository;
use App\Shared\FormatHelper;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Builds minimal, PII-stripped operational context for AI prompts.
 * Never includes customer names, phone numbers, emails, addresses, or student PII.
 */
final class AiContextBuilder
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly OrderRepository $orders,
        private readonly ProductionRepository $production,
        private readonly ReportRepository $reports
    ) {
    }

    public function buildProductContext(int $productId): string
    {
        $p = $this->products->findProductById($productId);
        if ($p === null) {
            return '';
        }
        $lines = [
            'Data Produk Terpilih:',
            '- Nama: ' . (string) $p['name'],
            '- Satuan: ' . (string) $p['unit_name'],
            '- Harga Jual: ' . FormatHelper::rupiah((int) $p['selling_price']),
        ];
        if (!empty($p['description'])) {
            $lines[] = '- Deskripsi saat ini: ' . mb_substr((string) $p['description'], 0, 300);
        }
        return implode("\n", $lines);
    }

    /**
     * Anonymized active production queue (NO customer names/phones/addresses).
     */
    public function buildAnonymizedProductionContext(int $limit = 15): string
    {
        $tasks = $this->production->listOpenQueue($limit);
        if ($tasks === []) {
            return 'Antrean produksi aktif saat ini kosong.';
        }

        $lines = ['Daftar Antrean Produksi Aktif (Anonim — tanpa data pribadi pelanggan):'];
        foreach ($tasks as $idx => $t) {
            $lines[] = sprintf(
                '%d. Pesanan %s | Produk: %s | Target: %s %s | Status: %s | Batas UTC: %s',
                $idx + 1,
                (string) $t['order_no'],
                (string) $t['product_name_snapshot'],
                FormatHelper::formatMilli((int) $t['planned_quantity_milli']),
                (string) $t['unit_name_snapshot'],
                (string) $t['status'],
                (string) $t['due_at']
            );
        }
        return implode("\n", $lines);
    }

    /**
     * Anonymized upcoming orders summary (NO customer PII).
     */
    public function buildAnonymizedOrdersContext(int $limit = 15): string
    {
        $orders = $this->orders->listUpcomingPickups($limit);
        if ($orders === []) {
            return 'Belum ada pesanan aktif.';
        }

        $lines = ['Ringkasan Pesanan Aktif (Anonim — tanpa nama/kontak pelanggan):'];
        foreach ($orders as $idx => $o) {
            $lines[] = sprintf(
                '%d. %s | Status: %s | Pengambilan UTC: %s | Total: %s | Sisa Tagihan: %s',
                $idx + 1,
                (string) $o['order_no'],
                (string) $o['status'],
                (string) $o['pickup_at'],
                FormatHelper::rupiah((int) $o['order_total']),
                FormatHelper::rupiah((int) $o['remaining_balance'])
            );
        }
        return implode("\n", $lines);
    }

    /**
     * Aggregate sales, cash flow, and recorded HPP for a date range (zero PII).
     */
    public function buildAggregateSalesContext(string $fromDate, string $toDate, string $timezone = 'Asia/Jakarta'): string
    {
        $tz = DateTimeHelper::safeTimezone($timezone);
        $startUtc = (new DateTimeImmutable($fromDate . ' 00:00:00', $tz))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format(DateTimeHelper::UTC_FORMAT);
        $endUtc = (new DateTimeImmutable($toDate . ' 23:59:59', $tz))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format(DateTimeHelper::UTC_FORMAT);

        $ord = $this->reports->orderReport($startUtc, $endUtc);
        $cash = $this->reports->cashReport($startUtc, $endUtc);
        $cost = $this->reports->costAndHppReport($startUtc, $endUtc, $fromDate, $toDate);
        $metrics = $this->orders->summaryMetrics();

        return implode("\n", [
            "Ringkasan Agregat Bisnis Bakery ({$fromDate} s.d. {$toDate}):",
            '- Pesanan non-batal: ' . $ord['active_order_count'] . ' | Penjualan bruto: ' . FormatHelper::rupiah($ord['gross_sales']),
            '- Kas masuk (aktual): ' . FormatHelper::rupiah($cash['cash_in']) . ' | Kas keluar: ' . FormatHelper::rupiah($cash['cash_out']) . ' | Arus kas bersih: ' . FormatHelper::rupiah($cash['net_cash']),
            '- Piutang pesanan aktif: ' . FormatHelper::rupiah($metrics['total_receivables']) . ' (' . $metrics['unpaid_orders'] . ' pesanan)',
            '- Pembelian bahan periode ini: ' . FormatHelper::rupiah($cost['purchases_total_period']) . ' | Pengeluaran operasional: ' . FormatHelper::rupiah($cost['expenses_total_period']),
            '- Estimasi HPP produksi tercatat: ' . FormatHelper::rupiah($cost['recorded_hpp_period']),
        ]);
    }
}
