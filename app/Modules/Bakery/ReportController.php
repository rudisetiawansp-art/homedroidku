<?php

declare(strict_types=1);

namespace App\Modules\Bakery;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\DateTimeHelper;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Settings\SettingsRepository;
use App\Shared\FormatHelper;
use App\Shared\ReportExporter;
use DateTimeImmutable;
use DateTimeZone;

final class ReportController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
        private readonly ReportRepository $reports,
        private readonly OrderRepository $orders,
        private readonly IngredientRepository $ingredients,
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $data = $this->buildReportViewData($request);
        $data['title'] = 'Laporan & Arus Kas Bakery';
        $data['activeNav'] = 'bakery_reports';

        return Response::html($this->view->render('bakery/reports/index', $data));
    }

    /**
     * Clean print / Save-as-PDF report view.
     */
    public function printView(Request $request): Response
    {
        $data = $this->buildReportViewData($request);
        $data['title'] = 'Cetak Laporan Bakery (' . $data['fromDate'] . ' s.d. ' . $data['toDate'] . ')';

        $this->audit->log($this->auth->id(), 'report.print', 'report', 'bakery', 'success', $request, [
            'from' => $data['fromDate'],
            'to' => $data['toDate'],
        ]);

        return Response::html($this->view->render('bakery/reports/print', $data, null));
    }

    /**
     * Export Bakery reports in CSV or native OOXML XLSX format.
     */
    public function export(Request $request): Response
    {
        $type = $request->query('type', 'cash');
        $format = strtolower($request->query('format', 'csv'));

        if (!in_array($type, ['orders', 'cash', 'stock', 'hpp'], true)) {
            return Response::json(['error' => 'Tipe laporan ekspor tidak valid.'], 422);
        }
        if (!in_array($format, ['csv', 'xlsx'], true)) {
            return Response::json(['error' => 'Format ekspor harus csv atau xlsx.'], 422);
        }

        $appSettings = $this->settings->getAppSettings();
        $tzName = $appSettings['timezone'];
        $dateFmt = $appSettings['date_format'];
        [$fromDate, $toDate, $startUtc, $endUtc] = $this->resolvePeriodBounds($request, $tzName);

        if ($type === 'orders') {
            $sheetName = 'Pesanan';
            $headers = ['No Pesanan', 'Tanggal Pesan', 'Pengambilan', 'Pelanggan', 'Status', 'Total (Rp)', 'Dibayar (Rp)', 'Sisa (Rp)'];
            $rows = [];
            foreach ($this->reports->exportOrders($startUtc, $endUtc) as $r) {
                $tot = (int) $r['order_total'];
                $paid = (int) $r['paid_total'];
                $rows[] = [
                    (string) $r['order_no'],
                    DateTimeHelper::formatDisplay((string) $r['order_date'], $tzName, $dateFmt, true),
                    DateTimeHelper::formatDisplay((string) $r['pickup_at'], $tzName, $dateFmt, true),
                    (string) $r['customer_name'],
                    (string) $r['status'],
                    $tot,
                    $paid,
                    max(0, $tot - $paid),
                ];
            }
        } elseif ($type === 'stock') {
            $sheetName = 'Stok Bahan';
            $headers = ['Bahan Baku', 'Satuan Dasar', 'Saldo Stok', 'Stok Minimum', 'Biaya Terakhir (Rp)', 'Nilai Stok (Rp)', 'Status Stok'];
            $rows = [];
            foreach ($this->ingredients->listWithStock('', '1', false) as $s) {
                $rows[] = [
                    (string) $s['name'],
                    (string) $s['base_unit'],
                    FormatHelper::formatMilli((int) $s['current_stock_milli']),
                    FormatHelper::formatMilli((int) $s['minimum_stock_milli']),
                    (int) $s['latest_unit_cost'],
                    (int) $s['stock_value'],
                    !empty($s['is_low_stock']) ? 'RENDAH' : 'AMAN',
                ];
            }
        } elseif ($type === 'hpp') {
            $sheetName = 'HPP Produksi';
            $headers = ['Waktu Catat', 'No Pesanan', 'Produk', 'Bahan Baku', 'Qty Pakai', 'Satuan', 'Biaya Snapshot (Rp)', 'Total HPP (Rp)'];
            $rows = [];
            foreach ($this->reports->exportHppConsumptions($startUtc, $endUtc) as $h) {
                $rows[] = [
                    DateTimeHelper::formatDisplay((string) $h['recorded_at'], $tzName, $dateFmt, true),
                    (string) $h['order_no'],
                    (string) $h['product_name_snapshot'],
                    (string) $h['ingredient_name'],
                    FormatHelper::formatMilli((int) $h['quantity_used_milli']),
                    (string) $h['base_unit'],
                    (int) $h['unit_cost_snapshot'],
                    (int) $h['total_cost'],
                ];
            }
        } else {
            $sheetName = 'Arus Kas';
            $headers = ['Waktu Kas', 'Arah', 'Kategori', 'Metode', 'Nominal (Rp)', 'Deskripsi', 'Source Key'];
            $rows = [];
            $cash = $this->reports->cashReport($startUtc, $endUtc);
            foreach ($cash['ledger'] as $ct) {
                $rows[] = [
                    DateTimeHelper::formatDisplay((string) $ct['occurred_at'], $tzName, $dateFmt, true),
                    $ct['direction'] === 'in' ? 'MASUK' : 'KELUAR',
                    (string) $ct['category'],
                    (string) $ct['payment_method'],
                    (int) $ct['amount'],
                    (string) ($ct['description'] ?? ''),
                    (string) $ct['source_key'],
                ];
            }
        }

        $filename = sprintf('mywork_%s_%s_sd_%s.%s', $type, $fromDate, $toDate, $format);
        $this->audit->log($this->auth->id(), 'report.export', 'report', $type, 'success', $request, [
            'format' => $format,
            'from' => $fromDate,
            'to' => $toDate,
            'row_count' => count($rows),
        ]);

        if ($format === 'xlsx') {
            $binary = ReportExporter::toXlsx($sheetName, $headers, $rows);
            return new Response(200, $binary, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Content-Length' => (string) strlen($binary),
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            ]);
        }

        $csv = ReportExporter::toCsv($headers, $rows);
        return new Response(200, $csv, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Length' => (string) strlen($csv),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildReportViewData(Request $request): array
    {
        $tzName = $this->settings->getAppSettings()['timezone'];
        [$fromDate, $toDate, $startUtc, $endUtc] = $this->resolvePeriodBounds($request, $tzName);

        $stockItems = $this->ingredients->listWithStock('', '1', false);
        $totalStockValue = 0;
        $lowStockCount = 0;
        foreach ($stockItems as $si) {
            $totalStockValue += (int) $si['stock_value'];
            if (!empty($si['is_low_stock'])) {
                $lowStockCount++;
            }
        }

        return [
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'orderReport' => $this->reports->orderReport($startUtc, $endUtc),
            'cashReport' => $this->reports->cashReport($startUtc, $endUtc),
            'totalCashBalance' => $this->reports->totalCashBalance(),
            'orderMetrics' => $this->orders->summaryMetrics(),
            'costHpp' => $this->reports->costAndHppReport($startUtc, $endUtc, $fromDate, $toDate),
            'stockItems' => $stockItems,
            'totalStockValue' => $totalStockValue,
            'lowStockCount' => $lowStockCount,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function resolvePeriodBounds(Request $request, string $tzName): array
    {
        $tz = DateTimeHelper::safeTimezone($tzName);
        $nowLocal = new DateTimeImmutable('now', $tz);

        $defaultFrom = $nowLocal->format('Y-m-01');
        $defaultTo = $nowLocal->format('Y-m-d');

        $fromDate = $request->query('from', $defaultFrom);
        $toDate = $request->query('to', $defaultTo);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate) !== 1) {
            $fromDate = $defaultFrom;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate) !== 1) {
            $toDate = $defaultTo;
        }
        if ($toDate < $fromDate) {
            $toDate = $fromDate;
        }

        $startUtc = (new DateTimeImmutable($fromDate . ' 00:00:00', $tz))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format(DateTimeHelper::UTC_FORMAT);
        $endUtc = (new DateTimeImmutable($toDate . ' 23:59:59', $tz))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format(DateTimeHelper::UTC_FORMAT);

        return [$fromDate, $toDate, $startUtc, $endUtc];
    }
}
