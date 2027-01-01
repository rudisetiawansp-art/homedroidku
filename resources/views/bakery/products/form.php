<div class="page-header">
    <div>
        <h1 class="page-title"><?= $mode === 'edit' ? 'Edit Produk' : 'Tambah Produk' ?></h1>
        <p class="page-subtitle">Harga jual disimpan sebagai integer Rupiah.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/products" class="btn">Kembali</a>
    </div>
</div>

<div class="card">
    <form method="post" action="<?= $e($action) ?>" class="form-stack">
        <?= $csrfField ?>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="name" class="form-label">Nama Produk *</label>
                <input type="text" id="name" name="name" class="form-control" value="<?= $e($product['name'] ?? '') ?>" required maxlength="140">
                <?php if (!empty($errors['name'])): ?>
                    <span class="form-error"><?= $e($errors['name']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="sku" class="form-label">SKU (Opsional, Unik)</label>
                <input type="text" id="sku" name="sku" class="form-control" value="<?= $e($product['sku'] ?? '') ?>" maxlength="50">
                <?php if (!empty($errors['sku'])): ?>
                    <span class="form-error"><?= $e($errors['sku']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="category_id" class="form-label">Kategori</label>
                <select id="category_id" name="category_id" class="form-control">
                    <option value="">— Tanpa Kategori —</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>"<?= (string) ($product['category_id'] ?? '') === (string) $cat['id'] ? ' selected' : '' ?>>
                            <?= $e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['category_id'])): ?>
                    <span class="form-error"><?= $e($errors['category_id']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="unit_name" class="form-label">Satuan Jual *</label>
                <input type="text" id="unit_name" name="unit_name" class="form-control" value="<?= $e($product['unit_name'] ?? 'pcs') ?>" placeholder="pcs / loyang / box / toples" required maxlength="30">
                <?php if (!empty($errors['unit_name'])): ?>
                    <span class="form-error"><?= $e($errors['unit_name']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="selling_price" class="form-label">Harga Jual Aktif (Rp) *</label>
            <input type="number" id="selling_price" name="selling_price" class="form-control" value="<?= $e((string) ($product['selling_price'] ?? '')) ?>" min="0" step="1" required>
            <?php if (!empty($errors['selling_price'])): ?>
                <span class="form-error"><?= $e($errors['selling_price']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="description" class="form-label">Deskripsi (Opsional)</label>
            <textarea id="description" name="description" class="form-control" maxlength="1500"><?= $e($product['description'] ?? '') ?></textarea>
            <?php if (!empty($errors['description'])): ?>
                <span class="form-error"><?= $e($errors['description']) ?></span>
            <?php endif; ?>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-bakery"><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Produk' ?></button>
            <a href="/bakery/products" class="btn">Batal</a>
        </div>
    </form>
</div>
