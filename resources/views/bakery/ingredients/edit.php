<?php use App\Shared\FormatHelper; ?>
<div class="page-header">
    <div>
        <h1 class="page-title">Edit Bahan Baku</h1>
        <p class="page-subtitle">Saldo stok tidak dapat diedit bebas di sini; gunakan Pembelian Bahan atau Penyesuaian Stok agar tercatat pada ledger.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/ingredients" class="btn">Kembali</a>
    </div>
</div>

<div class="card">
    <form method="post" action="/bakery/ingredients/<?= (int) $ingredient['id'] ?>/edit" class="form-stack">
        <?= $csrfField ?>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="name" class="form-label">Nama Bahan *</label>
                <input type="text" id="name" name="name" class="form-control" value="<?= $e($ingredient['name'] ?? '') ?>" required maxlength="120">
                <?php if (!empty($errors['name'])): ?>
                    <span class="form-error"><?= $e($errors['name']) ?></span>
                <?php endif; ?>
            </div>
            <div class="form-group">
                <label for="base_unit" class="form-label">Satuan Dasar *</label>
                <input type="text" id="base_unit" name="base_unit" class="form-control" value="<?= $e($ingredient['base_unit'] ?? '') ?>" required maxlength="30">
                <?php if (!empty($errors['base_unit'])): ?>
                    <span class="form-error"><?= $e($errors['base_unit']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="minimum_stock" class="form-label">Batas Stok Minimum</label>
            <input
                type="text"
                id="minimum_stock"
                name="minimum_stock"
                class="form-control"
                value="<?= $e($ingredient['minimum_stock_input'] ?? FormatHelper::formatMilliInput((int) ($ingredient['minimum_stock_milli'] ?? 0))) ?>"
            >
            <?php if (!empty($errors['minimum_stock'])): ?>
                <span class="form-error"><?= $e($errors['minimum_stock']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="notes" class="form-label">Catatan (Opsional)</label>
            <textarea id="notes" name="notes" class="form-control" maxlength="500"><?= $e($ingredient['notes'] ?? '') ?></textarea>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-bakery">Simpan Perubahan</button>
            <a href="/bakery/ingredients" class="btn">Batal</a>
        </div>
    </form>
</div>
