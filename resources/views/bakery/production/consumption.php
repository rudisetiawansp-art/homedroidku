<?php use App\Shared\FormatHelper; ?>
<div class="page-header">
    <div>
        <h1 class="page-title">Konsumsi Bahan Produksi</h1>
        <p class="page-subtitle">
            Pesanan <strong><?= $e($task['order_no']) ?></strong> ·
            <?= $e($task['product_name_snapshot']) ?>
            (Target: <?= $e($formatQty((int) $task['planned_quantity_milli'])) ?> <?= $e($task['unit_name_snapshot']) ?>)
        </p>
    </div>
    <div class="page-actions">
        <a href="/bakery/production" class="btn">Antrean Produksi</a>
        <a href="/bakery/orders/<?= (int) $task['order_id'] ?>" class="btn">Detail Pesanan</a>
    </div>
</div>

<?php if ($activeRecipe !== null): ?>
    <div class="alert alert-info">
        Draft kebutuhan bahan dihitung otomatis dari resep aktif:
        <strong><?= $e($activeRecipe['name']) ?> (v<?= (int) $activeRecipe['version_no'] ?>)</strong>.
        Periksa jumlah aktual di bawah sebelum mengonfirmasi pemakaian stok.
    </div>
<?php else: ?>
    <div class="alert alert-warning">
        Produk ini belum memiliki resep aktif. Anda tetap dapat mencatat pemakaian bahan aktual secara manual, atau
        <a href="/bakery/recipes/create<?= !empty($task['product_id']) ? '?product_id=' . (int) $task['product_id'] : '' ?>">buat resep produk terlebih dahulu</a>.
    </div>
<?php endif; ?>

<div class="grid grid-2">
    <section class="card card-bakery">
        <div class="card-header">
            <h2 class="card-title">Konfirmasi Pemakaian Bahan Aktual</h2>
            <button type="button" class="btn btn-sm" data-add-row="consumption-rows" data-template="consumption-row-template">+ Tambah Bahan</button>
        </div>

        <form method="post" action="/bakery/production/<?= (int) $task['id'] ?>/consumption" class="form-stack">
            <?= $csrfField ?>

            <div id="consumption-rows" class="item-list">
                <?php if ($draftItems !== []): ?>
                    <?php foreach ($draftItems as $d): ?>
                        <div class="order-item-row" data-repeatable-row>
                            <div class="form-row form-row-2">
                                <div class="form-group">
                                    <label class="form-label">Bahan Baku</label>
                                    <select name="ingredient_id[]" class="form-control">
                                        <option value="<?= (int) $d['ingredient_id'] ?>" selected>
                                            <?= $e($d['ingredient_name']) ?> (Stok: <?= $e($formatQty((int) $d['current_stock_milli'])) ?> <?= $e($d['base_unit']) ?>)
                                        </option>
                                        <?php foreach ($allIngredients as $ing): ?>
                                            <?php if ((int) $ing['id'] === (int) $d['ingredient_id']) continue; ?>
                                            <option value="<?= (int) $ing['id'] ?>">
                                                <?= $e($ing['name']) ?> (Stok: <?= $e($formatQty((int) $ing['current_stock_milli'])) ?> <?= $e($ing['base_unit']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Jumlah Aktual (<?= $e($d['base_unit']) ?>)</label>
                                    <input type="text" name="quantity_used[]" class="form-control" value="<?= $e(FormatHelper::formatMilliInput((int) $d['suggested_quantity_milli'])) ?>">
                                    <span class="form-hint">Biaya terakhir: <?= $e($formatRupiah((int) $d['latest_unit_cost'])) ?>/<?= $e($d['base_unit']) ?></span>
                                </div>
                            </div>
                            <div class="item-actions">
                                <button type="button" class="btn btn-sm btn-danger" data-remove-row>Hapus Baris</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="order-item-row" data-repeatable-row>
                        <div class="form-row form-row-2">
                            <div class="form-group">
                                <label class="form-label">Bahan Baku</label>
                                <select name="ingredient_id[]" class="form-control">
                                    <option value="">— Pilih Bahan —</option>
                                    <?php foreach ($allIngredients as $ing): ?>
                                        <option value="<?= (int) $ing['id'] ?>">
                                            <?= $e($ing['name']) ?> (Stok: <?= $e($formatQty((int) $ing['current_stock_milli'])) ?> <?= $e($ing['base_unit']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Jumlah Aktual</label>
                                <input type="text" name="quantity_used[]" class="form-control" placeholder="Mis. 250">
                            </div>
                        </div>
                        <div class="item-actions">
                            <button type="button" class="btn btn-sm btn-danger" data-remove-row>Hapus Baris</button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-bakery">Konfirmasi Konsumsi &amp; Kurangi Stok</button>
        </form>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Konsumsi Tercatat &amp; Snapshot HPP (<?= count($recordedItems) ?>)</h2>
        </div>

        <?php if ($recordedItems === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada konsumsi bahan dicatat</div>
                <p class="text-muted mb-0">Konfirmasi pemakaian bahan di sebelah kiri untuk mencatat HPP dan stok keluar secara atomik.</p>
            </div>
        <?php else: ?>
            <?php
            $sumHpp = 0;
            foreach ($recordedItems as $ri) {
                $sumHpp += (int) $ri['total_cost'];
            }
            ?>
            <div class="alert alert-success">
                Total HPP Bahan Tercatat: <strong><?= $e($formatRupiah($sumHpp)) ?></strong>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Bahan</th>
                            <th>Jumlah</th>
                            <th class="text-right">Biaya Snapshot</th>
                            <th class="text-right">Total Biaya</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recordedItems as $ri): ?>
                            <tr>
                                <td>
                                    <div class="item-title"><?= $e($ri['ingredient_name']) ?></div>
                                    <div class="form-hint"><?= $e($formatDate((string) $ri['recorded_at'], true)) ?> · <?= $e($ri['recorder_name']) ?></div>
                                </td>
                                <td class="nowrap"><?= $e($formatQty((int) $ri['quantity_used_milli'])) ?> <?= $e($ri['base_unit']) ?></td>
                                <td class="text-right nowrap"><?= $e($formatRupiah((int) $ri['unit_cost_snapshot'])) ?></td>
                                <td class="text-right nowrap"><strong><?= $e($formatRupiah((int) $ri['total_cost'])) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<template id="consumption-row-template">
    <div class="order-item-row" data-repeatable-row>
        <div class="form-row form-row-2">
            <div class="form-group">
                <label class="form-label">Bahan Baku</label>
                <select name="ingredient_id[]" class="form-control">
                    <option value="">— Pilih Bahan —</option>
                    <?php foreach ($allIngredients as $ing): ?>
                        <option value="<?= (int) $ing['id'] ?>">
                            <?= $e($ing['name']) ?> (Stok: <?= $e($formatQty((int) $ing['current_stock_milli'])) ?> <?= $e($ing['base_unit']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Jumlah Aktual</label>
                <input type="text" name="quantity_used[]" class="form-control" placeholder="Mis. 100">
            </div>
        </div>
        <div class="item-actions">
            <button type="button" class="btn btn-sm btn-danger" data-remove-row>Hapus Baris</button>
        </div>
    </div>
</template>
