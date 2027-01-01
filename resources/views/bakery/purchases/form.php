<div class="page-header">
    <div>
        <h1 class="page-title">Catat Pembelian Bahan</h1>
        <p class="page-subtitle">Status "Diterima" otomatis menambah stok pada ledger beserta snapshot biaya per satuan dasar.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/purchases" class="btn">Kembali</a>
    </div>
</div>

<?php if ($ingredients === []): ?>
    <div class="alert alert-warning">
        Belum ada bahan baku aktif. <a href="/bakery/ingredients">Tambah bahan baku terlebih dahulu</a>.
    </div>
<?php endif; ?>

<div class="card">
    <form method="post" action="/bakery/purchases/create" class="form-stack">
        <?= $csrfField ?>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="supplier_name" class="form-label">Nama Pemasok / Toko (Opsional)</label>
                <input type="text" id="supplier_name" name="supplier_name" class="form-control" value="<?= $e($purchase['supplier_name'] ?? '') ?>" placeholder="Contoh: TBK Makmur" maxlength="140">
            </div>

            <div class="form-group">
                <label for="purchased_at" class="form-label">Waktu Pembelian *</label>
                <input type="datetime-local" id="purchased_at" name="purchased_at" class="form-control" value="<?= $e($purchase['purchased_at_local'] ?? '') ?>" required>
                <?php if (!empty($errors['purchased_at'])): ?>
                    <span class="form-error"><?= $e($errors['purchased_at']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <div class="card-header mb-0">
                <label class="form-label">Item Bahan yang Dibeli *</label>
                <button type="button" class="btn btn-sm" data-add-row="purchase-items-list" data-template="purchase-item-template">+ Tambah Baris</button>
            </div>
            <?php if (!empty($errors['items'])): ?>
                <span class="form-error"><?= $e($errors['items']) ?></span>
            <?php endif; ?>

            <div id="purchase-items-list" class="item-list mt-2">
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
                            <div class="form-row form-row-2">
                                <div class="form-group">
                                    <label class="form-label">Qty (Satuan Dasar)</label>
                                    <input type="text" name="quantity[]" class="form-control" value="<?= $e($it['quantity'] ?? '') ?>" placeholder="Mis. 1000 atau 5" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Biaya / Satuan Dasar (Rp)</label>
                                    <input type="number" name="unit_cost[]" class="form-control" value="<?= $e($it['unit_cost'] ?? '') ?>" min="0" step="1" required>
                                </div>
                            </div>
                        </div>
                        <div class="item-card-top">
                            <input type="text" name="item_notes[]" class="form-control" value="<?= $e($it['notes'] ?? '') ?>" placeholder="Catatan item (opsional)" maxlength="300">
                            <button type="button" class="btn btn-sm btn-danger" data-remove-row>Hapus</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="status" class="form-label">Status Penerimaan Barang</label>
            <select id="status" name="status" class="form-control">
                <option value="received"<?= ($purchase['status'] ?? 'received') === 'received' ? ' selected' : '' ?>>Diterima Langsung (otomatis catat stok masuk)</option>
                <option value="draft"<?= ($purchase['status'] ?? '') === 'draft' ? ' selected' : '' ?>>Simpan sebagai Draft (stok masuk setelah diterima)</option>
            </select>
        </div>

        <div class="form-group">
            <label for="notes" class="form-label">Catatan (Opsional)</label>
            <textarea id="notes" name="notes" class="form-control" maxlength="1000"><?= $e($purchase['notes'] ?? '') ?></textarea>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-bakery">Simpan Pembelian</button>
            <a href="/bakery/purchases" class="btn">Batal</a>
        </div>
    </form>
</div>

<template id="purchase-item-template">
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
            <div class="form-row form-row-2">
                <div class="form-group">
                    <label class="form-label">Qty (Satuan Dasar)</label>
                    <input type="text" name="quantity[]" class="form-control" value="" placeholder="Mis. 1000" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Biaya / Satuan Dasar (Rp)</label>
                    <input type="number" name="unit_cost[]" class="form-control" value="" min="0" step="1" required>
                </div>
            </div>
        </div>
        <div class="item-card-top">
            <input type="text" name="item_notes[]" class="form-control" value="" placeholder="Catatan item (opsional)" maxlength="300">
            <button type="button" class="btn btn-sm btn-danger" data-remove-row>Hapus</button>
        </div>
    </div>
</template>
