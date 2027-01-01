<div class="page-header">
    <div>
        <h1 class="page-title">Produk &amp; Kategori</h1>
        <p class="page-subtitle">Perubahan harga katalog tidak akan mengubah snapshot harga pada pesanan terdahulu.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/products/create" class="btn btn-bakery">+ Tambah Produk</a>
    </div>
</div>

<form method="get" action="/bakery/products" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari nama produk atau SKU..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="category_id" class="form-control" aria-label="Filter Kategori">
        <option value="">Semua Kategori</option>
        <?php foreach ($categories as $cat): ?>
            <option value="<?= (int) $cat['id'] ?>"<?= (string) ($categoryFilter ?? '') === (string) $cat['id'] ? ' selected' : '' ?>>
                <?= $e($cat['name']) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <select name="active" class="form-control" aria-label="Status Produk">
        <option value="1"<?= ($activeFilter ?? '1') === '1' ? ' selected' : '' ?>>Aktif</option>
        <option value="0"<?= ($activeFilter ?? '') === '0' ? ' selected' : '' ?>>Nonaktif</option>
        <option value="all"<?= ($activeFilter ?? '') === 'all' ? ' selected' : '' ?>>Semua</option>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($searchQuery ?? '') !== '' || ($categoryFilter ?? '') !== '' || ($activeFilter ?? '1') !== '1'): ?>
        <a href="/bakery/products" class="btn">Reset</a>
    <?php endif; ?>
</form>

<div class="grid grid-2">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Daftar Produk (<?= count($products) ?>)</h2>
        </div>

        <?php if ($products === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada produk</div>
                <p class="text-muted">Tambahkan kue, roti, atau paket jualan ke katalog.</p>
                <a href="/bakery/products/create" class="btn btn-bakery mt-2">+ Tambah Produk</a>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($products as $p): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <div>
                                <div class="item-title"><?= $e($p['name']) ?></div>
                                <div class="item-meta mt-2">
                                    <strong><?= $e($formatRupiah((int) $p['selling_price'])) ?> / <?= $e($p['unit_name']) ?></strong>
                                    <?php if (!empty($p['category_name'])): ?>
                                        <span>Kategori: <?= $e($p['category_name']) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($p['sku'])): ?>
                                        <span>SKU: <code><?= $e($p['sku']) ?></code></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <span class="badge <?= (int) $p['is_active'] === 1 ? 'badge-done' : 'badge-cancelled' ?>">
                                <?= (int) $p['is_active'] === 1 ? '✓ Aktif' : '✕ Nonaktif' ?>
                            </span>
                        </div>
                        <?php if (!empty($p['description'])): ?>
                            <div class="form-hint"><?= $e($p['description']) ?></div>
                        <?php endif; ?>
                        <div class="item-actions mt-2">
                            <a href="/bakery/products/<?= (int) $p['id'] ?>/edit" class="btn btn-sm">Edit</a>
                            <form method="post" action="/bakery/products/<?= (int) $p['id'] ?>/status" class="inline-form">
                                <?= $csrfField ?>
                                <button type="submit" class="btn btn-sm">
                                    <?= (int) $p['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                                </button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Kategori Produk (<?= count($categories) ?>)</h2>
        </div>

        <form method="post" action="/bakery/categories" class="form-stack">
            <?= $csrfField ?>
            <div class="form-group">
                <label for="category_name" class="form-label">Tambah Kategori Baru</label>
                <input type="text" id="category_name" name="category_name" class="form-control" placeholder="Contoh: Cake Ulang Tahun, Kue Kering, Roti" required maxlength="80">
            </div>
            <div class="form-group">
                <label for="category_description" class="form-label">Deskripsi (Opsional)</label>
                <input type="text" id="category_description" name="category_description" class="form-control" maxlength="200">
            </div>
            <button type="submit" class="btn btn-bakery btn-sm">Simpan Kategori</button>
        </form>

        <div class="item-list mt-4">
            <?php if ($categories === []): ?>
                <div class="empty-state">
                    <div class="empty-state-title">Belum ada kategori</div>
                </div>
            <?php else: ?>
                <?php foreach ($categories as $cat): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <div>
                                <div class="item-title"><?= $e($cat['name']) ?></div>
                                <div class="form-hint"><?= (int) $cat['product_count'] ?> produk</div>
                            </div>
                            <div class="item-actions">
                                <span class="badge <?= (int) $cat['is_active'] === 1 ? 'badge-done' : 'badge-cancelled' ?>">
                                    <?= (int) $cat['is_active'] === 1 ? '✓ Aktif' : '✕ Nonaktif' ?>
                                </span>
                                <form method="post" action="/bakery/categories/<?= (int) $cat['id'] ?>/status" class="inline-form">
                                    <?= $csrfField ?>
                                    <button type="submit" class="btn btn-sm">
                                        <?= (int) $cat['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</div>
