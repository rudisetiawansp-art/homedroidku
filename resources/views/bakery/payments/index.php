<?php
$methodLabels = ['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'other' => 'Lainnya'];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Pembayaran Pesanan</h1>
        <p class="page-subtitle">Histori DP, pelunasan, dan void pembayaran (tersinkron otomatis dengan ledger kas).</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/orders?payment=unpaid" class="btn btn-bakery">Pesanan Belum Lunas</a>
    </div>
</div>

<section class="card card-bakery">
    <div class="kpi-label">Total Penerimaan Kas Bersih (Dari Pesanan)</div>
    <div class="kpi-value"><?= $e($formatRupiah((int) $netReceipts)) ?></div>
    <div class="form-hint">Dihitung dari ledger <code>cash_transactions</code> (masuk − reversal void).</div>
</section>

<form method="get" action="/bakery/payments" class="filter-bar mt-4">
    <input type="search" name="q" class="form-control" placeholder="Cari nomor pesanan, pelanggan, referensi..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="status" class="form-control" aria-label="Filter Status">
        <option value="">Semua Status</option>
        <option value="valid"<?= ($statusFilter ?? '') === 'valid' ? ' selected' : '' ?>>Valid</option>
        <option value="voided"<?= ($statusFilter ?? '') === 'voided' ? ' selected' : '' ?>>Void</option>
    </select>
    <select name="method" class="form-control" aria-label="Filter Metode">
        <option value="">Semua Metode</option>
        <?php foreach ($methodLabels as $k => $lbl): ?>
            <option value="<?= $e($k) ?>"<?= ($methodFilter ?? '') === $k ? ' selected' : '' ?>><?= $e($lbl) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($searchQuery ?? '') !== '' || ($statusFilter ?? '') !== '' || ($methodFilter ?? '') !== ''): ?>
        <a href="/bakery/payments" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($payments === []): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada transaksi pembayaran</div>
            <p class="text-muted mb-0">Catat DP atau pelunasan langsung dari halaman detail pesanan.</p>
        </div>
    </div>
<?php else: ?>
    <div class="card table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Waktu Bayar</th>
                    <th>Pesanan &amp; Pelanggan</th>
                    <th>Metode</th>
                    <th class="text-right">Nominal</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($payments as $pay): ?>
                    <tr>
                        <td class="nowrap"><?= $e($formatDate((string) $pay['paid_at'], true)) ?></td>
                        <td>
                            <a href="/bakery/orders/<?= (int) $pay['order_id'] ?>" class="item-title"><?= $e($pay['order_no']) ?></a>
                            <div class="form-hint"><?= $e($pay['customer_name']) ?> · Penerima: <?= $e($pay['receiver_name']) ?></div>
                            <?php if (!empty($pay['reference_note'])): ?>
                                <div class="form-hint">Ref: <?= $e($pay['reference_note']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($pay['void_reason'])): ?>
                                <div class="form-error">Void: <?= $e($pay['void_reason']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= $e($methodLabels[(string) $pay['payment_method']] ?? (string) $pay['payment_method']) ?></td>
                        <td class="text-right nowrap"><strong><?= $e($formatRupiah((int) $pay['amount'])) ?></strong></td>
                        <td>
                            <span class="badge badge-<?= $e($pay['status']) ?>">
                                <?= $pay['status'] === 'valid' ? '✓ Valid' : '✕ Void' ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($pay['status'] === 'valid'): ?>
                                <form method="post" action="/bakery/payments/<?= (int) $pay['id'] ?>/void" class="inline-form" data-confirm="Void pembayaran ini?">
                                    <?= $csrfField ?>
                                    <input type="hidden" name="return_to" value="payments">
                                    <input type="text" name="void_reason" class="form-control" placeholder="Alasan void" required maxlength="200">
                                    <button type="submit" class="btn btn-sm btn-danger">Void</button>
                                </form>
                            <?php else: ?>
                                <span class="form-hint">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
