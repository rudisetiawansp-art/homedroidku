<div class="page-header">
    <div>
        <h1 class="page-title">Resep Produk</h1>
        <p class="page-subtitle">Setiap produk dapat memiliki beberapa versi resep; versi aktif dipakai sebagai draft kebutuhan bahan saat produksi.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/recipes/create" class="btn btn-bakery">+ Buat Versi Resep</a>
    </div>
</div>

<form method="get" action="/bakery/recipes" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari nama resep atau produk..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="product_id" class="form-control" aria-label="Filter Produk">
        <option value="">Semua Produk</option>
        <?php foreach ($products as $p): ?>
            <option value="<?= (int) $p['id'] ?>"<?= (string) ($productFilter ?? '') === (string) $p['id'] ? ' selected' : '' ?>>
                <?= $e($p['name']) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($searchQuery ?? '') !== '' || ($productFilter ?? '') !== ''): ?>
        <a href="/bakery/recipes" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($recipes === []): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada resep tercatat</div>
            <p class="text-muted">Susun komposisi bahan untuk produk Anda agar kebutuhan bahan dan estimasi HPP dapat dihitung otomatis.</p>
            <a href="/bakery/recipes/create" class="btn btn-bakery mt-2">+ Buat Versi Resep</a>
        </div>
    </div>
<?php else: ?>
    <div class="item-list">
        <?php foreach ($recipes as $r): ?>
            <article class="card <?= (int) $r['is_active'] === 1 ? 'card-bakery' : '' ?>">
                <div class="item-card-top">
                    <div>
                        <div class="item-title">
                            <?= $e($r['product_name']) ?> — <?= $e($r['name']) ?>
                            <span class="badge badge-bakery">v<?= (int) $r['version_no'] ?></span>
                        </div>
                        <div class="item-meta mt-2">
                            <span>Hasil: <strong><?= $e($formatQty((int) $r['output_quantity_milli'])) ?> <?= $e($r['product_unit']) ?></strong></span>
                            <span>Estimasi Biaya Bahan/Batch: <strong><?= $e($formatRupiah((int) $r['estimated_batch_cost'])) ?></strong></span>
                            <span>Estimasi HPP/<?= $e($r['product_unit']) ?>: <strong><?= $e($formatRupiah((int) $r['estimated_unit_cost'])) ?></strong></span>
                            <span>Harga Jual: <?= $e($formatRupiah((int) $r['product_selling_price'])) ?></span>
                        </div>
                    </div>
                    <div class="item-actions">
                        <?php if ((int) $r['is_active'] === 1): ?>
                            <span class="badge badge-done">★ Resep Aktif</span>
                        <?php else: ?>
                            <form method="post" action="/bakery/recipes/<?= (int) $r['id'] ?>/activate" class="inline-form">
                                <?= $csrfField ?>
                                <button type="submit" class="btn btn-sm">Aktifkan Versi Ini</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="table-wrap mt-3">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Bahan</th>
                                <th>Takaran</th>
                                <th class="text-right">Biaya Terakhir</th>
                                <th>Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($r['items'] as $it): ?>
                                <tr>
                                    <td><?= $e($it['ingredient_name']) ?></td>
                                    <td class="nowrap"><?= $e($formatQty((int) $it['quantity_milli'])) ?> <?= $e($it['base_unit']) ?></td>
                                    <td class="text-right nowrap"><?= $e($formatRupiah((int) $it['latest_unit_cost'])) ?>/<?= $e($it['base_unit']) ?></td>
                                    <td><?= $e($it['notes'] ?? '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($r['instructions'])): ?>
                    <p class="form-hint mt-3 mb-0"><strong>Langkah:</strong> <?= nl2br($e($r['instructions'])) ?></p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
