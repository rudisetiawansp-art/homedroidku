<?php
$orderStatusLabels = [
    'draft' => 'Draft',
    'confirmed' => 'Dikonfirmasi',
    'in_production' => 'Produksi',
    'ready' => 'Siap Ambil',
    'completed' => 'Selesai',
    'cancelled' => 'Dibatalkan',
];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Laporan &amp; Arus Kas Bakery</h1>
        <p class="page-subtitle">
            Periode <strong><?= $e($fromDate) ?></strong> s.d. <strong><?= $e($toDate) ?></strong> (<?= $e($appSettings['timezone']) ?>).
            Laporan kas menggunakan tanggal transaksi kas aktual, bukan tanggal pembuatan pesanan.
        </p>
    </div>
    <div class="page-actions">
        <a href="/bakery/reports/print?from=<?= $e($fromDate) ?>&to=<?= $e($toDate) ?>" class="btn btn-primary btn-sm" target="_blank" rel="noopener">Cetak / Simpan PDF</a>
        <a href="/ai?workspace=bakery" class="btn btn-bakery btn-sm">Ringkas dgn AI</a>
    </div>
</div>

<section class="card mb-3">
    <div class="card-header mb-0">
        <h2 class="card-title">Ekspor Data (CSV &amp; XLSX)</h2>
        <span class="form-hint">Sesuai periode filter aktif</span>
    </div>
    <div class="page-actions mt-3">
        <a href="/bakery/reports/export?type=cash&format=csv&from=<?= $e($fromDate) ?>&to=<?= $e($toDate) ?>" class="btn btn-sm">Kas (CSV)</a>
        <a href="/bakery/reports/export?type=cash&format=xlsx&from=<?= $e($fromDate) ?>&to=<?= $e($toDate) ?>" class="btn btn-sm">Kas (XLSX)</a>
        <a href="/bakery/reports/export?type=orders&format=csv&from=<?= $e($fromDate) ?>&to=<?= $e($toDate) ?>" class="btn btn-sm">Pesanan (CSV)</a>
        <a href="/bakery/reports/export?type=orders&format=xlsx&from=<?= $e($fromDate) ?>&to=<?= $e($toDate) ?>" class="btn btn-sm">Pesanan (XLSX)</a>
        <a href="/bakery/reports/export?type=stock&format=xlsx&from=<?= $e($fromDate) ?>&to=<?= $e($toDate) ?>" class="btn btn-sm">Stok Bahan (XLSX)</a>
        <a href="/bakery/reports/export?type=hpp&format=xlsx&from=<?= $e($fromDate) ?>&to=<?= $e($toDate) ?>" class="btn btn-sm">HPP Produksi (XLSX)</a>
    </div>
</section>

<form method="get" action="/bakery/reports" class="filter-bar">
    <div class="form-group">
        <label for="from" class="form-label">Dari Tanggal</label>
        <input type="date" id="from" name="from" class="form-control" value="<?= $e($fromDate) ?>">
    </div>
    <div class="form-group">
        <label for="to" class="form-label">Sampai Tanggal</label>
        <input type="date" id="to" name="to" class="form-control" value="<?= $e($toDate) ?>">
    </div>
    <button type="submit" class="btn btn-bakery">Terapkan Periode</button>
</form>

<div class="grid grid-2 grid-3">
    <section class="card card-bakery">
        <div class="kpi-label">Penjualan Bruto (Pesanan Non-Batal)</div>
        <div class="kpi-value"><?= $e($formatRupiah((int) $orderReport['gross_sales'])) ?></div>
        <div class="form-hint"><?= (int) $orderReport['active_order_count'] ?> pesanan pada periode ini (omzet ≠ laba)</div>
    </section>

    <section class="card card-bakery">
        <div class="kpi-label">Arus Kas Periode Ini (Masuk − Keluar)</div>
        <div class="kpi-value <?= (int) $cashReport['net_cash'] >= 0 ? 'text-success' : 'text-danger' ?>">
            <?= $e($formatRupiah((int) $cashReport['net_cash'])) ?>
        </div>
        <div class="form-hint">
            Masuk: <?= $e($formatRupiah((int) $cashReport['cash_in'])) ?> ·
            Keluar: <?= $e($formatRupiah((int) $cashReport['cash_out'])) ?>
        </div>
    </section>

    <section class="card">
        <div class="kpi-label">Saldo Kas Kumulatif (Semua Waktu)</div>
        <div class="kpi-value"><?= $e($formatRupiah((int) $totalCashBalance)) ?></div>
        <div class="form-hint">Dari seluruh baris ledger <code>cash_transactions</code></div>
    </section>

    <section class="card">
        <div class="kpi-label">Piutang Pesanan Aktif</div>
        <div class="kpi-value text-danger"><?= $e($formatRupiah((int) $orderMetrics['total_receivables'])) ?></div>
        <div class="form-hint"><?= (int) $orderMetrics['unpaid_orders'] ?> pesanan belum lunas</div>
    </section>

    <section class="card">
        <div class="kpi-label">Pembelian Bahan &amp; Pengeluaran (Periode)</div>
        <div class="kpi-value"><?= $e($formatRupiah((int) $costHpp['purchases_total_period'] + (int) $costHpp['expenses_total_period'])) ?></div>
        <div class="form-hint">
            Bahan: <?= $e($formatRupiah((int) $costHpp['purchases_total_period'])) ?> (Hutang: <?= $e($formatRupiah((int) $costHpp['purchases_payable_all'])) ?>) ·
            Operasional: <?= $e($formatRupiah((int) $costHpp['expenses_total_period'])) ?>
        </div>
    </section>

    <section class="card">
        <div class="kpi-label">Estimasi HPP Produksi &amp; Nilai Stok</div>
        <div class="kpi-value"><?= $e($formatRupiah((int) $costHpp['recorded_hpp_period'])) ?></div>
        <div class="form-hint">
            HPP tercatat periode ini · Nilai stok saat ini: <strong><?= $e($formatRupiah((int) $totalStockValue)) ?></strong>
            (<?= (int) $lowStockCount ?> stok rendah)
        </div>
    </section>
</div>

<div class="grid grid-2 mt-4">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Pesanan per Status (Periode)</h2>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Status</th>
                        <th class="text-right">Jumlah</th>
                        <th class="text-right">Total Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orderReport['by_status'] as $st => $row): ?>
                        <tr>
                            <td><span class="badge badge-<?= $e($st) ?>"><?= $e($orderStatusLabels[$st] ?? $st) ?></span></td>
                            <td class="text-right"><?= (int) $row['count'] ?></td>
                            <td class="text-right nowrap"><?= $e($formatRupiah((int) $row['total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Ringkasan Nilai Stok Bahan Aktif</h2>
            <a href="/bakery/ingredients" class="btn btn-sm">Kelola Stok</a>
        </div>
        <?php if ($stockItems === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada bahan baku</div>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Bahan</th>
                            <th class="text-right">Saldo Stok</th>
                            <th class="text-right">Nilai (Biaya Terakhir)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stockItems as $si): ?>
                            <tr>
                                <td>
                                    <?= $e($si['name']) ?>
                                    <?php if (!empty($si['is_low_stock'])): ?>
                                        <span class="badge badge-cancelled">Rendah</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right nowrap"><?= $e($formatQty((int) $si['current_stock_milli'])) ?> <?= $e($si['base_unit']) ?></td>
                                <td class="text-right nowrap"><?= $e($formatRupiah((int) $si['stock_value'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2 class="card-title">Ledger Arus Kas (Periode: <?= count($cashReport['ledger']) ?> transaksi)</h2>
    </div>

    <?php if ($cashReport['ledger'] === []): ?>
        <div class="empty-state">
            <div class="empty-state-title">Belum ada transaksi kas pada periode ini</div>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Waktu Kas</th>
                        <th>Arah &amp; Kategori</th>
                        <th>Deskripsi</th>
                        <th>Metode</th>
                        <th class="text-right">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cashReport['ledger'] as $ct): ?>
                        <tr>
                            <td class="nowrap"><?= $e($formatDate((string) $ct['occurred_at'], true)) ?></td>
                            <td>
                                <span class="badge <?= $ct['direction'] === 'in' ? 'badge-done' : 'badge-open' ?>">
                                    <?= $ct['direction'] === 'in' ? '+ Masuk' : '− Keluar' ?>
                                </span>
                                <div class="form-hint"><?= $e($ct['category']) ?></div>
                            </td>
                            <td>
                                <div><?= $e($ct['description'] ?? '—') ?></div>
                                <div class="form-hint"><code><?= $e($ct['source_key']) ?></code> · <?= $e($ct['actor_name']) ?></div>
                            </td>
                            <td><?= $e($ct['payment_method']) ?></td>
                            <td class="text-right nowrap">
                                <strong class="<?= $ct['direction'] === 'in' ? 'text-success' : 'text-danger' ?>">
                                    <?= $ct['direction'] === 'in' ? '+' : '−' ?><?= $e($formatRupiah((int) $ct['amount'])) ?>
                                </strong>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
