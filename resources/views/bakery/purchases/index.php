<?php
$statusLabels = [
    'draft' => '○ Draft',
    'received' => '✓ Diterima (Stok Masuk)',
    'cancelled' => '✕ Batal',
];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Pembelian Bahan</h1>
        <p class="page-subtitle">Penerimaan barang menambah stok lewat ledger dan mendukung pembayaran bertahap.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/purchases/create" class="btn btn-bakery">+ Catat Pembelian</a>
    </div>
</div>

<form method="get" action="/bakery/purchases" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari nomor pembelian atau pemasok..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="status" class="form-control" aria-label="Filter Status">
        <option value="">Semua Status</option>
        <?php foreach ($statusLabels as $k => $lbl): ?>
            <option value="<?= $e($k) ?>"<?= ($statusFilter ?? '') === $k ? ' selected' : '' ?>><?= $e($lbl) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($searchQuery ?? '') !== '' || ($statusFilter ?? '') !== ''): ?>
        <a href="/bakery/purchases" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($purchases === []): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada catatan pembelian bahan</div>
            <p class="text-muted">Catat belanja bahan baku agar stok dan biaya satuan terbaru tercatat otomatis.</p>
            <a href="/bakery/purchases/create" class="btn btn-bakery mt-2">+ Catat Pembelian Pertama</a>
        </div>
    </div>
<?php else: ?>
    <div class="item-list">
        <?php foreach ($purchases as $p): ?>
            <article class="card">
                <div class="item-card-top">
                    <div>
                        <a href="/bakery/purchases/<?= (int) $p['id'] ?>" class="item-title">
                            <?= $e($p['purchase_no']) ?><?= !empty($p['supplier_name']) ? ' — ' . $e($p['supplier_name']) : '' ?>
                        </a>
                        <div class="item-meta mt-2">
                            <span>Tanggal: <?= $e($formatDate((string) $p['purchased_at'], true)) ?></span>
                            <span>Item: <?= (int) $p['item_count'] ?></span>
                            <span>Total: <strong><?= $e($formatRupiah((int) $p['purchase_total'])) ?></strong></span>
                            <span>Dibayar: <?= $e($formatRupiah((int) $p['paid_total'])) ?></span>
                            <?php if ($p['status'] !== 'cancelled'): ?>
                                <?php if ((int) $p['remaining_payable'] > 0): ?>
                                    <span class="text-danger"><strong>Sisa Hutang: <?= $e($formatRupiah((int) $p['remaining_payable'])) ?></strong></span>
                                <?php else: ?>
                                    <span class="text-success"><strong>Lunas</strong></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <span class="badge <?= $p['status'] === 'received' ? 'badge-done' : ($p['status'] === 'draft' ? 'badge-draft' : 'badge-cancelled') ?>">
                        <?= $e($statusLabels[(string) $p['status']] ?? (string) $p['status']) ?>
                    </span>
                </div>
                <div class="item-actions mt-3">
                    <a href="/bakery/purchases/<?= (int) $p['id'] ?>" class="btn btn-bakery btn-sm">Detail &amp; Pembayaran</a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
