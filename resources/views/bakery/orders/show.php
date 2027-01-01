<?php
$statusLabels = [
    'draft' => '○ Draft',
    'confirmed' => '● Dikonfirmasi',
    'in_production' => '⚙ Produksi',
    'ready' => '★ Siap Ambil',
    'completed' => '✓ Selesai',
    'cancelled' => '✕ Dibatalkan',
];
$actionLabels = [
    'confirmed' => 'Konfirmasi & Buat Produksi',
    'in_production' => 'Tandai Sedang Produksi',
    'ready' => 'Tandai Siap Diambil',
    'completed' => 'Selesaikan Pesanan',
];
$prodLabels = [
    'queued' => '○ Antre',
    'in_progress' => '● Dikerjakan',
    'done' => '✓ Selesai',
    'cancelled' => '✕ Batal',
];
$methodLabels = ['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'other' => 'Lainnya'];
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= $e($order['order_no']) ?></h1>
        <p class="page-subtitle">
            Pelanggan: <strong><?= $e($order['customer_name']) ?></strong>
            <?= !empty($order['customer_phone']) ? ' (' . $e($order['customer_phone']) . ')' : '' ?> ·
            Ambil: <strong><?= $e($formatDate((string) $order['pickup_at'], true)) ?></strong>
        </p>
    </div>
    <div class="page-actions">
        <span class="badge badge-<?= $e($order['status']) ?>">
            <?= $e($statusLabels[(string) $order['status']] ?? (string) $order['status']) ?>
        </span>
        <?php if ($order['status'] === 'draft'): ?>
            <a href="/bakery/orders/<?= (int) $order['id'] ?>/edit" class="btn btn-sm">Edit Draft</a>
        <?php endif; ?>
        <a href="/bakery/orders" class="btn btn-sm">Semua Pesanan</a>
    </div>
</div>

<?php if ($order['status'] === 'cancelled' && !empty($order['cancellation_reason'])): ?>
    <div class="alert alert-error">
        <strong>Pesanan Dibatalkan:</strong> <?= $e($order['cancellation_reason']) ?>
        (Histori pembayaran tetap tersimpan dan dapat di-void terpisah bila dilakukan refund.)
    </div>
<?php endif; ?>

<div class="grid grid-2 grid-3">
    <section class="card card-bakery">
        <div class="kpi-label">Total Pesanan</div>
        <div class="kpi-value"><?= $e($formatRupiah((int) $order['order_total'])) ?></div>
        <div class="form-hint">Dihitung dari snapshot item</div>
    </section>

    <section class="card">
        <div class="kpi-label">Total Pembayaran Valid</div>
        <div class="kpi-value text-success"><?= $e($formatRupiah((int) $order['paid_total'])) ?></div>
        <div class="form-hint">DP &amp; pelunasan bertahap</div>
    </section>

    <section class="card">
        <div class="kpi-label">Sisa Tagihan</div>
        <div class="kpi-value <?= (int) $order['remaining_balance'] > 0 ? 'text-danger' : 'text-success' ?>">
            <?= $e($formatRupiah((int) $order['remaining_balance'])) ?>
        </div>
        <div class="form-hint"><?= (int) $order['remaining_balance'] === 0 ? 'Lunas' : 'Menunggu pelunasan' ?></div>
    </section>
</div>

<?php if ($allowedTransitions !== []): ?>
    <section class="card mt-4">
        <div class="card-header">
            <h2 class="card-title">Ubah Status Pesanan</h2>
        </div>
        <div class="page-actions">
            <?php foreach ($allowedTransitions as $next): ?>
                <?php if ($next === 'cancelled') continue; ?>
                <form method="post" action="/bakery/orders/<?= (int) $order['id'] ?>/status" class="inline-form">
                    <?= $csrfField ?>
                    <input type="hidden" name="status" value="<?= $e($next) ?>">
                    <button type="submit" class="btn <?= $next === 'confirmed' ? 'btn-bakery' : 'btn-primary' ?> btn-sm">
                        <?= $e($actionLabels[$next] ?? ucfirst($next)) ?>
                    </button>
                </form>
            <?php endforeach; ?>
        </div>

        <?php if (in_array('cancelled', $allowedTransitions, true)): ?>
            <form method="post" action="/bakery/orders/<?= (int) $order['id'] ?>/status" class="filter-bar mt-3 mb-0" data-confirm="Batalkan pesanan ini? Histori transaksi tetap disimpan.">
                <?= $csrfField ?>
                <input type="hidden" name="status" value="cancelled">
                <input type="text" name="cancellation_reason" class="form-control" placeholder="Alasan pembatalan (wajib diisi jika batal)" required maxlength="300">
                <button type="submit" class="btn btn-danger btn-sm">Batalkan Pesanan</button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="card mt-4">
    <div class="card-header">
        <h2 class="card-title">Rincian Item (Snapshot)</h2>
        <?php if (!empty($order['notes'])): ?>
            <span class="form-hint">Catatan: <?= $e($order['notes']) ?></span>
        <?php endif; ?>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Produk</th>
                    <th>Qty</th>
                    <th class="text-right">Harga Satuan</th>
                    <th class="text-right">Subtotal</th>
                    <th>Produksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td>
                            <div class="item-title"><?= $e($it['product_name_snapshot']) ?></div>
                            <?php if (!empty($it['item_notes'])): ?>
                                <div class="form-hint"><?= $e($it['item_notes']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="nowrap"><?= $e($formatQty((int) $it['quantity_milli'])) ?> <?= $e($it['unit_name_snapshot']) ?></td>
                        <td class="text-right nowrap"><?= $e($formatRupiah((int) $it['unit_price'])) ?></td>
                        <td class="text-right nowrap"><strong><?= $e($formatRupiah((int) $it['line_total'])) ?></strong></td>
                        <td>
                            <?php if (!empty($it['production_status'])): ?>
                                <span class="badge badge-<?= $e($it['production_status']) ?>">
                                    <?= $e($prodLabels[(string) $it['production_status']] ?? (string) $it['production_status']) ?>
                                </span>
                                <div class="form-hint">
                                    Selesai: <?= $e($formatQty((int) $it['completed_quantity_milli'])) ?> / <?= $e($formatQty((int) $it['quantity_milli'])) ?>
                                </div>
                            <?php else: ?>
                                <span class="form-hint">Belum dikonfirmasi</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="grid grid-2 mt-4">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Catat Pembayaran (DP / Pelunasan)</h2>
        </div>

        <?php if ($order['status'] === 'cancelled'): ?>
            <div class="empty-state">
                <div class="empty-state-title">Pesanan dibatalkan</div>
                <p class="text-muted mb-0">Tidak dapat menambahkan pembayaran baru pada pesanan yang batal.</p>
            </div>
        <?php elseif ((int) $order['remaining_balance'] <= 0): ?>
            <div class="alert alert-success mb-0">
                Pesanan ini sudah <strong>Lunas</strong>.
            </div>
        <?php else: ?>
            <form method="post" action="/bakery/orders/<?= (int) $order['id'] ?>/payments" class="form-stack">
                <?= $csrfField ?>

                <div class="form-row form-row-2">
                    <div class="form-group">
                        <label for="amount" class="form-label">Nominal Pembayaran (Rp) *</label>
                        <input
                            type="number"
                            id="amount"
                            name="amount"
                            class="form-control"
                            min="1"
                            max="<?= (int) $order['remaining_balance'] ?>"
                            value="<?= (int) $order['remaining_balance'] ?>"
                            required
                        >
                        <span class="form-hint">Maksimal sisa tagihan: <?= $e($formatRupiah((int) $order['remaining_balance'])) ?></span>
                    </div>

                    <div class="form-group">
                        <label for="payment_method" class="form-label">Metode *</label>
                        <select id="payment_method" name="payment_method" class="form-control">
                            <option value="transfer">Transfer</option>
                            <option value="cash">Tunai</option>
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
                    <label for="reference_note" class="form-label">Catatan / Referensi (Opsional)</label>
                    <input type="text" id="reference_note" name="reference_note" class="form-control" placeholder="Contoh: DP 50% BCA / Pelunasan tunai" maxlength="200">
                </div>

                <button type="submit" class="btn btn-bakery">Simpan Pembayaran</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Histori Pembayaran (<?= count($payments) ?>)</h2>
        </div>

        <?php if ($payments === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada pembayaran tercatat</div>
                <p class="text-muted mb-0">Setiap DP atau pelunasan akan tercatat di sini dan di ledger kas.</p>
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
                                    <span>Penerima: <?= $e($pay['receiver_name']) ?></span>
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
                            <div class="form-error">Alasan void: <?= $e($pay['void_reason']) ?></div>
                        <?php endif; ?>

                        <?php if ($pay['status'] === 'valid'): ?>
                            <form method="post" action="/bakery/payments/<?= (int) $pay['id'] ?>/void" class="inline-form mt-2" data-confirm="Batalkan (void) pembayaran ini? Jurnal pembalik kas akan dibuat.">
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
