<div class="page-header">
    <div>
        <h1 class="page-title">Buat Versi Resep Baru</h1>
        <p class="page-subtitle">Nomor versi (v1, v2, ...) bertambah otomatis untuk setiap produk agar riwayat resep lama tetap tersimpan.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/recipes" class="btn">Kembali</a>
    </div>
</div>

<?php if ($products === [] || $ingredients === []): ?>
    <div class="alert alert-warning">
        Pastikan minimal ada 1 <a href="/bakery/products">Produk aktif</a> dan 1 <a href="/bakery/ingredients">Bahan Baku aktif</a> sebelum membuat resep.
    </div>
<?php endif; ?>

<div class="card">
    <form method="post" action="/bakery/recipes/create" class="form-stack">
        <?= $csrfField ?>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="product_id" class="form-label">Produk *</label>
                <select id="product_id" name="product_id" class="form-control" required>
                    <option value="">— Pilih Produk —</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['id'] ?>"<?= (string) ($recipe['product_id'] ?? '') === (string) $p['id'] ? ' selected' : '' ?>>
                            <?= $e($p['name']) ?> (<?= $e($p['unit_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['product_id'])): ?>
                    <span class="form-error"><?= $e($errors['product_id']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="name" class="form-label">Nama / Label Versi Resep *</label>
                <input type="text" id="name" name="name" class="form-control" value="<?= $e($recipe['name'] ?? '') ?>" placeholder="Contoh: Resep Standar Loyang 20cm" required maxlength="140">
                <?php if (!empty($errors['name'])): ?>
                    <span class="form-error"><?= $e($errors['name']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="output_quantity" class="form-label">Hasil Output Resep (Unit Produk) *</label>
                <input type="text" id="output_quantity" name="output_quantity" class="form-control" value="<?= $e($recipe['output_quantity'] ?? '1') ?>" required>
                <span class="form-hint">Contoh: 1 (untuk 1 loyang/pcs) atau 2 (jika resep menghasilkan 2 loyang).</span>
                <?php if (!empty($errors['output_quantity'])): ?>
                    <span class="form-error"><?= $e($errors['output_quantity']) ?></span>
                <?php endif; ?>
            </div>

            <div class="checkbox-row mt-4">
                <input type="checkbox" id="is_active" name="is_active" value="1"<?= ($recipe['is_active'] ?? '1') === '1' ? ' checked' : '' ?>>
                <label for="is_active" class="form-label mb-0">Jadikan versi resep aktif untuk produk ini</label>
            </div>
        </div>

        <div class="form-group">
            <div class="card-header mb-0">
                <label class="form-label">Komposisi Bahan Baku *</label>
                <button type="button" class="btn btn-sm" data-add-row="recipe-items-list" data-template="recipe-item-template">+ Tambah Bahan</button>
            </div>
            <?php if (!empty($errors['items'])): ?>
                <span class="form-error"><?= $e($errors['items']) ?></span>
            <?php endif; ?>

            <div id="recipe-items-list" class="item-list mt-2">
                <?php foreach ($items as $it): ?>
                    <div class="order-item-row" data-repeatable-row>
                        <div class="form-row form-row-2">
                            <div class="form-group">
                                <label class="form-label">Bahan Baku</label>
                                <select name="ingredient_id[]" class="form-control" required>
                                    <option value="">— Pilih Bahan —</option>
                                    <?php foreach ($ingredients as $ing): ?>
                                        <option value="<?= (int) $ing['id'] ?>"<?= (string) ($it['ingredient_id'] ?? '') === (string) $ing['id'] ? ' selected' : '' ?>>
                                            <?= $e($ing['name']) ?> (<?= $e($ing['base_unit']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Takaran (Satuan Dasar)</label>
                                <input type="text" name="quantity[]" class="form-control" value="<?= $e($it['quantity'] ?? '') ?>" placeholder="Contoh: 250 atau 0.5" required>
                            </div>
                        </div>
                        <div class="item-card-top">
                            <input type="text" name="item_notes[]" class="form-control" value="<?= $e($it['notes'] ?? '') ?>" placeholder="Catatan takaran (opsional)" maxlength="300">
                            <button type="button" class="btn btn-sm btn-danger" data-remove-row>Hapus</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="instructions" class="form-label">Langkah Pembuatan (Opsional)</label>
            <textarea id="instructions" name="instructions" class="form-control" maxlength="5000"><?= $e($recipe['instructions'] ?? '') ?></textarea>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-bakery">Simpan Resep</button>
            <a href="/bakery/recipes" class="btn">Batal</a>
        </div>
    </form>
</div>

<template id="recipe-item-template">
    <div class="order-item-row" data-repeatable-row>
        <div class="form-row form-row-2">
            <div class="form-group">
                <label class="form-label">Bahan Baku</label>
                <select name="ingredient_id[]" class="form-control" required>
                    <option value="">— Pilih Bahan —</option>
                    <?php foreach ($ingredients as $ing): ?>
                        <option value="<?= (int) $ing['id'] ?>"><?= $e($ing['name']) ?> (<?= $e($ing['base_unit']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Takaran (Satuan Dasar)</label>
                <input type="text" name="quantity[]" class="form-control" value="" placeholder="Contoh: 250" required>
            </div>
        </div>
        <div class="item-card-top">
            <input type="text" name="item_notes[]" class="form-control" value="" placeholder="Catatan takaran (opsional)" maxlength="300">
            <button type="button" class="btn btn-sm btn-danger" data-remove-row>Hapus</button>
        </div>
    </div>
</template>
