<?php
$statusLabels = [
    'draft' => '○ Draft',
    'confirmed' => '● Dikonfirmasi',
    'in_production' => '⚙ Produksi',
    'ready' => '★ Siap Ambil',
    'completed' => '✓ Selesai',
    'cancelled' => '✕ Dibatalkan',
];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Pesanan Bakery</h1>
        <p class="page-subtitle">Daftar pesanan made-to-order dengan status produksi dan sisa tagihan otomatis.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/orders/create" class="btn btn-bakery">+ Buat Pesanan</a>
    </div>
</div>

<form method="get" action="/bakery/orders" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari nomor pesanan, nama pelanggan, catatan..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="status" class="form-control" aria-label="Filter Status Pesanan">
        <option value="">Semua Status</option>
        <?php foreach ($statusLabels as $key => $label): ?>
            <option value="<?= $e($key) ?>"<?= ($statusFilter ?? '') === $key ? ' selected' : '' ?>><?= $e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="payment" class="form-control" aria-label="Filter Pembayaran">
        <option value="">Semua Tagihan</option>
        <option value="unpaid"<?= ($paymentFilter ?? '') === 'unpaid' ? ' selected' : '' ?>>Belum Lunas</option>
        <option value="paid"<?= ($paymentFilter ?? '') === 'paid' ? ' selected' : '' ?>>Lunas</option>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($searchQuery ?? '') !== '' || ($statusFilter ?? '') !== '' || ($paymentFilter ?? '') !== ''): ?>
        <a href="/bakery/orders" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($orders === []): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada pesanan</div>
            <p class="text-muted">Catat pesanan pelanggan beserta jadwal pengambilan dan rincian item di sini.</p>
            <a href="/bakery/orders/create" class="btn btn-bakery mt-2">+ Buat Pesanan Pertama</a>
        </div>
    </div>
<?php else: ?>
    <div class="item-list">
        <?php foreach ($orders as $ord): ?>
            <article class="card">
                <div class="item-card-top">
                    <div>
                        <a href="/bakery/orders/<?= (int) $ord['id'] ?>" class="item-title">
                            <?= $e($ord['order_no']) ?> — <?= $e($ord['customer_name']) ?>
                        </a>
                        <div class="item-meta mt-2">
                            <span>Ambil: <strong><?= $e($formatDate((string) $ord['pickup_at'], true)) ?></strong></span>
                            <span>Item: <?= (int) $ord['item_count'] ?></span>
                            <span>Total: <strong><?= $e($formatRupiah((int) $ord['order_total'])) ?></strong></span>
                            <span>Dibayar: <?= $e($formatRupiah((int) $ord['paid_total'])) ?></span>
                            <?php if ($ord['status'] !== 'cancelled'): ?>
                                <?php if ((int) $ord['remaining_balance'] > 0): ?>
                                    <span class="text-danger"><strong>Sisa: <?= $e($formatRupiah((int) $ord['remaining_balance'])) ?></strong></span>
                                <?php else: ?>
                                    <span class="text-success"><strong>Lunas</strong></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <span class="badge badge-<?= $e($ord['status']) ?>">
                        <?= $e($statusLabels[(string) $ord['status']] ?? (string) $ord['status']) ?>
                    </span>
                </div>

                <?php if (!empty($ord['notes'])): ?>
                    <div class="form-hint mt-2">Catatan: <?= $e($ord['notes']) ?></div>
                <?php endif; ?>

                <div class="item-actions mt-3">
                    <a href="/bakery/orders/<?= (int) $ord['id'] ?>" class="btn btn-bakery btn-sm">Detail &amp; Pembayaran</a>
                    <?php if ($ord['status'] === 'draft'): ?>
                        <a href="/bakery/orders/<?= (int) $ord['id'] ?>/edit" class="btn btn-sm">Edit Draft</a>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
