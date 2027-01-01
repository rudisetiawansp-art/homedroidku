<?php
$moveLabels = [
    'purchase_in' => '+ Pembelian',
    'production_out' => '− Produksi',
    'adjustment_in' => '+ Penyesuaian Masuk',
    'adjustment_out' => '− Penyesuaian Keluar',
    'waste_out' => '− Rusak / Waste',
    'return_in' => '+ Retur Masuk',
];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Bahan &amp; Stok</h1>
        <p class="page-subtitle">Saldo stok dihitung otomatis dari penjumlahan histori pergerakan stok (ledger append-only; stok tidak boleh negatif).</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/purchases/create" class="btn btn-bakery">+ Beli Bahan</a>
        <a href="/bakery/recipes" class="btn">Resep</a>
    </div>
</div>

<div class="grid grid-2">
    <section class="card card-bakery">
        <div class="card-header">
            <h2 class="card-title">Tambah Bahan Baku</h2>
        </div>

        <form method="post" action="/bakery/ingredients" class="form-stack">
            <?= $csrfField ?>
            <div class="form-row form-row-2">
                <div class="form-group">
                    <label for="ing_name" class="form-label">Nama Bahan *</label>
                    <input type="text" id="ing_name" name="name" class="form-control" placeholder="Contoh: Tepung Terigu Protein Sedang" required maxlength="120">
                </div>
                <div class="form-group">
                    <label for="base_unit" class="form-label">Satuan Dasar *</label>
                    <input type="text" id="base_unit" name="base_unit" class="form-control" value="gram" placeholder="gram / kg / ml / butir" required maxlength="30">
                </div>
            </div>
            <div class="form-row form-row-2">
                <div class="form-group">
                    <label for="minimum_stock" class="form-label">Batas Stok Minimum</label>
                    <input type="text" id="minimum_stock" name="minimum_stock" class="form-control" value="0" placeholder="0 atau 500">
                </div>
                <div class="form-group">
                    <label for="ing_notes" class="form-label">Catatan (Opsional)</label>
                    <input type="text" id="ing_notes" name="notes" class="form-control" maxlength="500">
                </div>
            </div>
            <div>
                <button type="submit" class="btn btn-bakery btn-sm">Simpan Bahan</button>
            </div>
        </form>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Penyesuaian / Waste Stok Manual</h2>
        </div>

        <form method="post" action="/bakery/ingredients/adjust" class="form-stack">
            <?= $csrfField ?>
            <div class="form-row form-row-2">
                <div class="form-group">
                    <label for="adj_ing" class="form-label">Bahan Baku *</label>
                    <select id="adj_ing" name="ingredient_id" class="form-control" required>
                        <option value="">— Pilih Bahan —</option>
                        <?php foreach ($allActive as $ing): ?>
                            <option value="<?= (int) $ing['id'] ?>">
                                <?= $e($ing['name']) ?> (Stok: <?= $e($formatQty((int) $ing['current_stock_milli'])) ?> <?= $e($ing['base_unit']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="adj_type" class="form-label">Jenis Mutasi *</label>
                    <select id="adj_type" name="movement_type" class="form-control" required>
                        <option value="adjustment_in">+ Penyesuaian Masuk (Opname / Stok Awal)</option>
                        <option value="adjustment_out">− Penyesuaian Keluar (Opname Kurang)</option>
                        <option value="waste_out">− Rusak / Kedaluwarsa (Waste)</option>
                        <option value="return_in">+ Retur Masuk</option>
                    </select>
                </div>
            </div>
            <div class="form-row form-row-2">
                <div class="form-group">
                    <label for="adj_qty" class="form-label">Jumlah (Satuan Dasar) *</label>
                    <input type="text" id="adj_qty" name="quantity" class="form-control" placeholder="Contoh: 500 atau 2.5" required>
                </div>
                <div class="form-group">
                    <label for="adj_cost" class="form-label">Harga/Satuan (Opsional, Rp)</label>
                    <input type="number" id="adj_cost" name="unit_cost" class="form-control" min="0" step="1" placeholder="Isi untuk stok awal">
                </div>
            </div>
            <div class="form-group">
                <label for="adj_reason" class="form-label">Alasan Penyesuaian (Wajib) *</label>
                <input type="text" id="adj_reason" name="reason" class="form-control" placeholder="Contoh: Stok opname awal bulan / bahan rusak" required maxlength="300">
            </div>
            <div>
                <button type="submit" class="btn btn-primary btn-sm">Catat Mutasi Stok</button>
            </div>
        </form>
    </section>
</div>

<form method="get" action="/bakery/ingredients" class="filter-bar mt-4">
    <input type="search" name="q" class="form-control" placeholder="Cari bahan baku..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="active" class="form-control" aria-label="Filter Aktif">
        <option value="1"<?= ($activeFilter ?? '1') === '1' ? ' selected' : '' ?>>Aktif</option>
        <option value="0"<?= ($activeFilter ?? '') === '0' ? ' selected' : '' ?>>Nonaktif</option>
        <option value="all"<?= ($activeFilter ?? '') === 'all' ? ' selected' : '' ?>>Semua</option>
    </select>
    <label class="checkbox-row">
        <input type="checkbox" name="low" value="1"<?= !empty($lowOnly) ? ' checked' : '' ?>>
        <span>Stok rendah saja</span>
    </label>
    <button type="submit" class="btn">Filter</button>
    <?php if (($searchQuery ?? '') !== '' || ($activeFilter ?? '1') !== '1' || !empty($lowOnly)): ?>
        <a href="/bakery/ingredients" class="btn">Reset</a>
    <?php endif; ?>
</form>

<section class="card">
    <div class="card-header">
        <h2 class="card-title">Daftar Bahan &amp; Saldo Stok (<?= count($ingredients) ?>)</h2>
    </div>

    <?php if ($ingredients === []): ?>
        <div class="empty-state">
            <div class="empty-state-title">Belum ada data bahan baku</div>
            <p class="text-muted mb-0">Tambahkan bahan baku di atas, lalu catat stok masuk lewat Pembelian Bahan atau Penyesuaian Awal.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Bahan</th>
                        <th>Stok Tersedia</th>
                        <th>Minimum</th>
                        <th class="text-right">Biaya Terakhir</th>
                        <th class="text-right">Nilai Stok</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ingredients as $ing): ?>
                        <tr>
                            <td>
                                <div class="item-title"><?= $e($ing['name']) ?></div>
                                <?php if (!empty($ing['is_low_stock'])): ?>
                                    <span class="badge badge-cancelled">! Stok Rendah</span>
                                <?php endif; ?>
                                <?php if ((int) $ing['is_active'] === 0): ?>
                                    <span class="badge badge-archived">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="nowrap"><strong><?= $e($formatQty((int) $ing['current_stock_milli'])) ?> <?= $e($ing['base_unit']) ?></strong></td>
                            <td class="nowrap"><?= $e($formatQty((int) $ing['minimum_stock_milli'])) ?> <?= $e($ing['base_unit']) ?></td>
                            <td class="text-right nowrap"><?= $e($formatRupiah((int) $ing['latest_unit_cost'])) ?>/<?= $e($ing['base_unit']) ?></td>
                            <td class="text-right nowrap"><?= $e($formatRupiah((int) $ing['stock_value'])) ?></td>
                            <td>
                                <div class="item-actions">
                                    <a href="/bakery/ingredients?ingredient_id=<?= (int) $ing['id'] ?>" class="btn btn-sm">Riwayat</a>
                                    <a href="/bakery/ingredients/<?= (int) $ing['id'] ?>/edit" class="btn btn-sm">Edit</a>
                                    <form method="post" action="/bakery/ingredients/<?= (int) $ing['id'] ?>/status" class="inline-form">
                                        <?= $csrfField ?>
                                        <button type="submit" class="btn btn-sm"><?= (int) $ing['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card mt-4">
    <div class="card-header">
        <h2 class="card-title">Histori Pergerakan Stok (Ledger)</h2>
        <?php if (($movementIngredientId ?? '') !== ''): ?>
            <a href="/bakery/ingredients" class="btn btn-sm">Tampilkan Semua Bahan</a>
        <?php endif; ?>
    </div>

    <?php if ($movements === []): ?>
        <div class="empty-state">
            <div class="empty-state-title">Belum ada pergerakan stok</div>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Bahan</th>
                        <th>Jenis</th>
                        <th class="text-right">Perubahan</th>
                        <th>Sumber &amp; Alasan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($movements as $m):
                        $delta = (int) $m['quantity_delta_milli'];
                    ?>
                        <tr>
                            <td class="nowrap"><?= $e($formatDate((string) $m['created_at'], true)) ?></td>
                            <td><?= $e($m['ingredient_name']) ?></td>
                            <td>
                                <span class="badge <?= $delta > 0 ? 'badge-done' : 'badge-open' ?>">
                                    <?= $e($moveLabels[(string) $m['movement_type']] ?? (string) $m['movement_type']) ?>
                                </span>
                            </td>
                            <td class="text-right nowrap">
                                <strong class="<?= $delta > 0 ? 'text-success' : 'text-danger' ?>">
                                    <?= $delta > 0 ? '+' : '' ?><?= $e($formatQty($delta)) ?> <?= $e($m['base_unit']) ?>
                                </strong>
                            </td>
                            <td>
                                <div><?= $e($m['reason'] ?? '—') ?></div>
                                <div class="form-hint"><code><?= $e($m['source_key']) ?></code> · <?= $e($m['actor_name']) ?></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
