<?php
$statusLabels = [
    'draft' => '○ Draft',
    'received' => '✓ Diterima',
    'cancelled' => '✕ Batal',
];
$methodLabels = ['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'other' => 'Lainnya'];
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= $e($purchase['purchase_no']) ?></h1>
        <p class="page-subtitle">
            Pemasok: <strong><?= $e($purchase['supplier_name'] ?: 'Umum') ?></strong> ·
            Tanggal: <?= $e($formatDate((string) $purchase['purchased_at'], true)) ?>
        </p>
    </div>
    <div class="page-actions">
        <span class="badge <?= $purchase['status'] === 'received' ? 'badge-done' : ($purchase['status'] === 'draft' ? 'badge-draft' : 'badge-cancelled') ?>">
            <?= $e($statusLabels[(string) $purchase['status']] ?? (string) $purchase['status']) ?>
        </span>
        <?php if ($purchase['status'] === 'draft'): ?>
            <form method="post" action="/bakery/purchases/<?= (int) $purchase['id'] ?>/receive" class="inline-form">
                <?= $csrfField ?>
                <button type="submit" class="btn btn-bakery btn-sm">Terima Barang &amp; Tambah Stok</button>
            </form>
            <form method="post" action="/bakery/purchases/<?= (int) $purchase['id'] ?>/cancel" class="inline-form" data-confirm="Batalkan draft pembelian ini?">
                <?= $csrfField ?>
                <button type="submit" class="btn btn-danger btn-sm">Batalkan Draft</button>
            </form>
        <?php endif; ?>
        <a href="/bakery/purchases" class="btn btn-sm">Semua Pembelian</a>
    </div>
</div>

<div class="grid grid-2 grid-3">
    <section class="card card-bakery">
        <div class="kpi-label">Total Pembelian</div>
        <div class="kpi-value"><?= $e($formatRupiah((int) $purchase['purchase_total'])) ?></div>
    </section>
    <section class="card">
        <div class="kpi-label">Sudah Dibayar</div>
        <div class="kpi-value text-success"><?= $e($formatRupiah((int) $purchase['paid_total'])) ?></div>
    </section>
    <section class="card">
        <div class="kpi-label">Sisa Hutang</div>
        <div class="kpi-value <?= (int) $purchase['remaining_payable'] > 0 ? 'text-danger' : 'text-success' ?>">
            <?= $e($formatRupiah((int) $purchase['remaining_payable'])) ?>
        </div>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2 class="card-title">Rincian Item Pembelian</h2>
        <?php if (!empty($purchase['notes'])): ?>
            <span class="form-hint">Catatan: <?= $e($purchase['notes']) ?></span>
        <?php endif; ?>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Bahan Baku</th>
                    <th>Qty</th>
                    <th class="text-right">Biaya Satuan</th>
                    <th class="text-right">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td>
                            <div class="item-title"><?= $e($it['ingredient_name']) ?></div>
                            <?php if (!empty($it['notes'])): ?>
                                <div class="form-hint"><?= $e($it['notes']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="nowrap"><?= $e($formatQty((int) $it['quantity_milli'])) ?> <?= $e($it['base_unit']) ?></td>
                        <td class="text-right nowrap"><?= $e($formatRupiah((int) $it['unit_cost'])) ?>/<?= $e($it['base_unit']) ?></td>
                        <td class="text-right nowrap"><strong><?= $e($formatRupiah((int) $it['line_total'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="grid grid-2 mt-4">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Catat Pembayaran ke Pemasok</h2>
        </div>

        <?php if ($purchase['status'] === 'cancelled'): ?>
            <div class="empty-state">
                <div class="empty-state-title">Pembelian dibatalkan</div>
            </div>
        <?php elseif ((int) $purchase['remaining_payable'] <= 0): ?>
            <div class="alert alert-success mb-0">Pembelian ini sudah <strong>Lunas</strong>.</div>
        <?php else: ?>
            <form method="post" action="/bakery/purchases/<?= (int) $purchase['id'] ?>/payments" class="form-stack">
                <?= $csrfField ?>
                <div class="form-row form-row-2">
                    <div class="form-group">
                        <label for="pay_amount" class="form-label">Nominal (Rp) *</label>
                        <input type="number" id="pay_amount" name="amount" class="form-control" min="1" max="<?= (int) $purchase['remaining_payable'] ?>" value="<?= (int) $purchase['remaining_payable'] ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="pay_method" class="form-label">Metode *</label>
                        <select id="pay_method" name="payment_method" class="form-control">
                            <option value="cash">Tunai</option>
                            <option value="transfer">Transfer</option>
                            <option value="qris">QRIS</option>
                            <option value="other">Lainnya</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="paid_at" class="form-label">Waktu Bayar</label>
                    <input type="datetime-local" id="paid_at" name="paid_at" class="form-control" value="<?= $e($nowLocal) ?>">
                </div>
                <div class="form-group">
                    <label for="reference_note" class="form-label">Catatan / Referensi</label>
                    <input type="text" id="reference_note" name="reference_note" class="form-control" maxlength="200">
                </div>
                <button type="submit" class="btn btn-bakery">Simpan Pembayaran Kas Keluar</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Histori Pembayaran (<?= count($payments) ?>)</h2>
        </div>

        <?php if ($payments === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada pembayaran dicatat</div>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($payments as $pay): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <div>
                                <div class="item-title"><?= $e($formatRupiah((int) $pay['amount'])) ?></div>
                                <div class="item-meta">
                                    <span><?= $e($methodLabels[(string) $pay['payment_method']] ?? (string) $pay['payment_method']) ?></span>
                                    <span><?= $e($formatDate((string) $pay['paid_at'], true)) ?></span>
                                    <span><?= $e($pay['payer_name']) ?></span>
                                </div>
                            </div>
                            <span class="badge badge-<?= $e($pay['status']) ?>">
                                <?= $pay['status'] === 'valid' ? '✓ Valid' : '✕ Void' ?>
                            </span>
                        </div>
                        <?php if (!empty($pay['reference_note'])): ?>
                            <div class="form-hint">Catatan: <?= $e($pay['reference_note']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($pay['void_reason'])): ?>
                            <div class="form-error">Void: <?= $e($pay['void_reason']) ?></div>
                        <?php endif; ?>
                        <?php if ($pay['status'] === 'valid'): ?>
                            <form method="post" action="/bakery/purchase-payments/<?= (int) $pay['id'] ?>/void" class="inline-form mt-2" data-confirm="Void pembayaran pembelian ini?">
                                <?= $csrfField ?>
                                <input type="text" name="void_reason" class="form-control" placeholder="Alasan void..." required maxlength="200">
                                <button type="submit" class="btn btn-sm btn-danger">Void</button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
