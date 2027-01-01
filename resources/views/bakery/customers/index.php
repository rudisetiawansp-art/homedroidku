<div class="page-header">
    <div>
        <h1 class="page-title">Pelanggan Bakery</h1>
        <p class="page-subtitle">Data pelanggan dapat dipakai ulang pada pesanan berikutnya.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/customers/create" class="btn btn-bakery">+ Tambah Pelanggan</a>
    </div>
</div>

<form method="get" action="/bakery/customers" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari nama, nomor kontak, atau catatan..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="active" class="form-control" aria-label="Status Pelanggan">
        <option value="1"<?= ($activeFilter ?? '1') === '1' ? ' selected' : '' ?>>Aktif</option>
        <option value="0"<?= ($activeFilter ?? '') === '0' ? ' selected' : '' ?>>Nonaktif</option>
        <option value="all"<?= ($activeFilter ?? '') === 'all' ? ' selected' : '' ?>>Semua</option>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($searchQuery ?? '') !== '' || ($activeFilter ?? '1') !== '1'): ?>
        <a href="/bakery/customers" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($customers === []): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada data pelanggan</div>
            <p class="text-muted">Tambahkan pelanggan pertama agar pencatatan pesanan lebih cepat.</p>
            <a href="/bakery/customers/create" class="btn btn-bakery mt-2">+ Tambah Pelanggan</a>
        </div>
    </div>
<?php else: ?>
    <div class="item-list">
        <?php foreach ($customers as $c): ?>
            <article class="card">
                <div class="item-card-top">
                    <div>
                        <div class="item-title"><?= $e($c['name']) ?></div>
                        <div class="item-meta mt-2">
                            <?php if (!empty($c['phone'])): ?>
                                <span>Kontak: <?= $e($c['phone']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($c['email'])): ?>
                                <span>Email: <?= $e($c['email']) ?></span>
                            <?php endif; ?>
                            <span>Total pesanan: <?= (int) $c['order_count'] ?></span>
                        </div>
                    </div>
                    <span class="badge <?= (int) $c['is_active'] === 1 ? 'badge-done' : 'badge-cancelled' ?>">
                        <?= (int) $c['is_active'] === 1 ? '✓ Aktif' : '✕ Nonaktif' ?>
                    </span>
                </div>

                <?php if (!empty($c['address'])): ?>
                    <div class="form-hint mt-2">Alamat: <?= $e($c['address']) ?></div>
                <?php endif; ?>
                <?php if (!empty($c['notes'])): ?>
                    <div class="form-hint mt-2">Catatan: <?= nl2br($e($c['notes'])) ?></div>
                <?php endif; ?>

                <div class="item-actions mt-3">
                    <a href="/bakery/orders/create?customer_id=<?= (int) $c['id'] ?>" class="btn btn-bakery btn-sm">+ Pesanan</a>
                    <a href="/bakery/customers/<?= (int) $c['id'] ?>/edit" class="btn btn-sm">Edit</a>
                    <form method="post" action="/bakery/customers/<?= (int) $c['id'] ?>/status" class="inline-form">
                        <?= $csrfField ?>
                        <button type="submit" class="btn btn-sm">
                            <?= (int) $c['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                        </button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
