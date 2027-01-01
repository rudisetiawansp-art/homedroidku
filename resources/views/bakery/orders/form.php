<div class="page-header">
    <div>
        <h1 class="page-title"><?= $mode === 'edit' ? 'Edit Draft ' . $e($order['order_no'] ?? '') : 'Buat Pesanan Baru' ?></h1>
        <p class="page-subtitle">Subtotal dan total dihitung oleh server dari rincian item; nama &amp; harga disalin sebagai snapshot.</p>
    </div>
    <div class="page-actions">
        <a href="<?= $mode === 'edit' ? '/bakery/orders/' . (int) ($order['id'] ?? 0) : '/bakery/orders' ?>" class="btn">Kembali</a>
    </div>
</div>

<?php if ($products === []): ?>
    <div class="alert alert-warning">
        Belum ada produk aktif di katalog. <a href="/bakery/products/create">Tambah produk terlebih dahulu</a> sebelum membuat pesanan.
    </div>
<?php endif; ?>

<div class="card">
    <form method="post" action="<?= $e($action) ?>" class="form-stack">
        <?= $csrfField ?>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="customer_id" class="form-label">Pilih Pelanggan *</label>
                <select id="customer_id" name="customer_id" class="form-control">
                    <option value="">— Pilih Pelanggan Terdaftar —</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"<?= (string) ($order['customer_id'] ?? '') === (string) $c['id'] ? ' selected' : '' ?>>
                            <?= $e($c['name']) ?><?= !empty($c['phone']) ? ' (' . $e($c['phone']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['customer_id'])): ?>
                    <span class="form-error"><?= $e($errors['customer_id']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="pickup_at" class="form-label">Tanggal &amp; Jam Pengambilan *</label>
                <input type="datetime-local" id="pickup_at" name="pickup_at" class="form-control" value="<?= $e($order['pickup_at_local'] ?? '') ?>" required>
                <?php if (!empty($errors['pickup_at'])): ?>
                    <span class="form-error"><?= $e($errors['pickup_at']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($mode === 'create'): ?>
            <div class="form-row form-row-2">
                <div class="form-group">
                    <label for="new_customer_name" class="form-label">Atau Pelanggan Baru (Nama)</label>
                    <input type="text" id="new_customer_name" name="new_customer_name" class="form-control" value="<?= $e($order['new_customer_name'] ?? '') ?>" placeholder="Isi jika pelanggan belum terdaftar" maxlength="140">
                </div>
                <div class="form-group">
                    <label for="new_customer_phone" class="form-label">Nomor Kontak Pelanggan Baru</label>
                    <input type="text" id="new_customer_phone" name="new_customer_phone" class="form-control" value="<?= $e($order['new_customer_phone'] ?? '') ?>" placeholder="08xx..." maxlength="40">
                </div>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <div class="card-header mb-0">
                <label class="form-label">Rincian Item Pesanan *</label>
                <button type="button" id="add-order-item-btn" class="btn btn-sm">+ Tambah Baris Item</button>
            </div>
            <?php if (!empty($errors['items'])): ?>
                <span class="form-error"><?= $e($errors['items']) ?></span>
            <?php endif; ?>

            <div id="order-items-list" class="item-list mt-2">
                <?php foreach ($items as $it): ?>
                    <div class="order-item-row">
                        <div class="form-row form-row-2">
                            <div class="form-group">
                                <label class="form-label">Produk</label>
                                <select name="product_id[]" class="form-control" required>
                                    <option value="">— Pilih Produk —</option>
                                    <?php foreach ($products as $p): ?>
                                        <option
                                            value="<?= (int) $p['id'] ?>"
                                            data-price="<?= (int) $p['selling_price'] ?>"
                                            <?= (string) ($it['product_id'] ?? '') === (string) $p['id'] ? ' selected' : '' ?>
                                        >
                                            <?= $e($p['name']) ?> (<?= $e($formatRupiah((int) $p['selling_price'])) ?>/<?= $e($p['unit_name']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-row form-row-2">
                                <div class="form-group">
                                    <label class="form-label">Jumlah</label>
                                    <input type="text" name="quantity[]" class="form-control" value="<?= $e($it['quantity'] ?? '1') ?>" placeholder="1 atau 1.5" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Harga Satuan (Rp)</label>
                                    <input type="number" name="unit_price[]" class="form-control" value="<?= $e($it['unit_price'] ?? '') ?>" placeholder="Otomatis dari katalog" min="0" step="1">
                                </div>
                            </div>
                        </div>

                        <div class="item-card-top">
                            <input type="text" name="item_notes[]" class="form-control" value="<?= $e($it['item_notes'] ?? '') ?>" placeholder="Catatan item (mis. tulisan ucapan, tingkat manis, warna krim)" maxlength="500">
                            <div class="item-actions">
                                <span class="nowrap">Subtotal: <strong data-line-preview>Rp 0</strong></span>
                                <button type="button" class="btn btn-sm btn-danger" data-remove-item>Hapus</button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="order-summary-box">
            <div>
                <div class="form-label">Estimasi Total Pesanan</div>
                <div class="form-hint">Nilai resmi dihitung ulang oleh server saat disimpan.</div>
            </div>
            <div id="order-preview-total" class="summary-total-value">Rp 0</div>
        </div>

        <?php if ($mode === 'create'): ?>
            <div class="form-group">
                <label for="status" class="form-label">Status Awal Pesanan</label>
                <select id="status" name="status" class="form-control">
                    <option value="confirmed"<?= ($order['status'] ?? 'confirmed') === 'confirmed' ? ' selected' : '' ?>>
                        Konfirmasi Langsung (otomatis buat antrean produksi)
                    </option>
                    <option value="draft"<?= ($order['status'] ?? '') === 'draft' ? ' selected' : '' ?>>
                        Simpan sebagai Draft (belum masuk antrean produksi)
                    </option>
                </select>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="notes" class="form-label">Catatan Pesanan (Opsional)</label>
            <textarea id="notes" name="notes" class="form-control" maxlength="2000"><?= $e($order['notes'] ?? '') ?></textarea>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-bakery"><?= $mode === 'edit' ? 'Simpan Draft' : 'Simpan Pesanan' ?></button>
            <a href="/bakery/orders" class="btn">Batal</a>
        </div>
    </form>
</div>

<template id="order-item-template">
    <div class="order-item-row">
        <div class="form-row form-row-2">
            <div class="form-group">
                <label class="form-label">Produk</label>
                <select name="product_id[]" class="form-control" required>
                    <option value="">— Pilih Produk —</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" data-price="<?= (int) $p['selling_price'] ?>">
                            <?= $e($p['name']) ?> (<?= $e($formatRupiah((int) $p['selling_price'])) ?>/<?= $e($p['unit_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-row form-row-2">
                <div class="form-group">
                    <label class="form-label">Jumlah</label>
                    <input type="text" name="quantity[]" class="form-control" value="1" placeholder="1 atau 1.5" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Harga Satuan (Rp)</label>
                    <input type="number" name="unit_price[]" class="form-control" value="" placeholder="Otomatis dari katalog" min="0" step="1">
                </div>
            </div>
        </div>
        <div class="item-card-top">
            <input type="text" name="item_notes[]" class="form-control" value="" placeholder="Catatan item (opsional)" maxlength="500">
            <div class="item-actions">
                <span class="nowrap">Subtotal: <strong data-line-preview>Rp 0</strong></span>
                <button type="button" class="btn btn-sm btn-danger" data-remove-item>Hapus</button>
            </div>
        </div>
    </div>
</template>
