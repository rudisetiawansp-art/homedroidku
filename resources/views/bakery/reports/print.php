<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title ?? 'Cetak Laporan Bakery') ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body class="print-body">
<div class="print-container">
    <div class="print-toolbar no-print">
        <a href="/bakery/reports?from=<?= $e($fromDate) ?>&to=<?= $e($toDate) ?>" class="btn btn-sm">← Kembali ke Laporan</a>
        <button type="button" class="btn btn-primary btn-sm" data-print-page>Cetak / Simpan PDF</button>
    </div>

    <header class="print-header">
        <h1><?= $e($appSettings['app_name'] ?? 'MyWork') ?> — Laporan Bakery</h1>
        <p>Periode: <strong><?= $e($fromDate) ?></strong> s.d. <strong><?= $e($toDate) ?></strong> · Zona waktu: <?= $e($appSettings['timezone']) ?></p>
    </header>

    <section class="print-section">
        <h2>Ringkasan Keuangan &amp; Operasional</h2>
        <table class="table">
            <tbody>
                <tr><th>Penjualan Bruto (Pesanan Non-Batal)</th><td class="text-right"><strong><?= $e($formatRupiah((int) $orderReport['gross_sales'])) ?></strong> (<?= (int) $orderReport['active_order_count'] ?> pesanan)</td></tr>
                <tr><th>Kas Masuk Periode (Aktual)</th><td class="text-right"><?= $e($formatRupiah((int) $cashReport['cash_in'])) ?></td></tr>
                <tr><th>Kas Keluar Periode (Aktual)</th><td class="text-right"><?= $e($formatRupiah((int) $cashReport['cash_out'])) ?></td></tr>
                <tr><th>Arus Kas Bersih Periode</th><td class="text-right"><strong><?= $e($formatRupiah((int) $cashReport['net_cash'])) ?></strong></td></tr>
                <tr><th>Saldo Kas Kumulatif (Semua Waktu)</th><td class="text-right"><?= $e($formatRupiah((int) $totalCashBalance)) ?></td></tr>
                <tr><th>Piutang Pesanan Aktif</th><td class="text-right"><?= $e($formatRupiah((int) $orderMetrics['total_receivables'])) ?> (<?= (int) $orderMetrics['unpaid_orders'] ?> pesanan)</td></tr>
                <tr><th>Pembelian Bahan Periode / Hutang Bahan</th><td class="text-right"><?= $e($formatRupiah((int) $costHpp['purchases_total_period'])) ?> / <?= $e($formatRupiah((int) $costHpp['purchases_payable_all'])) ?></td></tr>
                <tr><th>Pengeluaran Operasional Periode</th><td class="text-right"><?= $e($formatRupiah((int) $costHpp['expenses_total_period'])) ?></td></tr>
                <tr><th>Estimasi HPP Produksi Tercatat</th><td class="text-right"><?= $e($formatRupiah((int) $costHpp['recorded_hpp_period'])) ?></td></tr>
                <tr><th>Nilai Stok Bahan Saat Ini</th><td class="text-right"><?= $e($formatRupiah((int) $totalStockValue)) ?> (<?= (int) $lowStockCount ?> stok rendah)</td></tr>
            </tbody>
        </table>
    </section>

    <section class="print-section">
        <h2>Ledger Arus Kas (<?= count($cashReport['ledger']) ?> transaksi)</h2>
        <?php if ($cashReport['ledger'] === []): ?>
            <p class="text-muted">Tidak ada transaksi kas pada periode ini.</p>
        <?php else: ?>
            <table class="table">
                <thead>
                    <tr>
                        <th>Waktu Kas</th>
                        <th>Arah</th>
                        <th>Kategori</th>
                        <th>Deskripsi</th>
                        <th class="text-right">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cashReport['ledger'] as $ct): ?>
                        <tr>
                            <td class="nowrap"><?= $e($formatDate((string) $ct['occurred_at'], true)) ?></td>
                            <td><?= $ct['direction'] === 'in' ? 'MASUK' : 'KELUAR' ?></td>
                            <td><?= $e($ct['category']) ?></td>
                            <td><?= $e($ct['description'] ?? '—') ?></td>
                            <td class="text-right nowrap"><?= $ct['direction'] === 'in' ? '+' : '−' ?><?= $e($formatRupiah((int) $ct['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <footer class="print-footer">
        Catatan: Penjualan bruto (omzet) tidak sama dengan laba bersih. Estimasi HPP dihitung dari konsumsi bahan yang dicatat pada produksi.
    </footer>
</div>
<script src="/assets/js/app.js" defer></script>
</body>
</html>
