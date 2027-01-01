<?php
use App\Shared\FormatHelper;

$prodLabels = [
    'queued' => '○ Antre',
    'in_progress' => '● Dikerjakan',
    'done' => '✓ Selesai',
    'cancelled' => '✕ Batal',
];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Antrean Produksi</h1>
        <p class="page-subtitle">Diurutkan berdasarkan target waktu pengambilan. Menyelesaikan semua item otomatis menandai pesanan Siap Diambil.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/orders" class="btn">Lihat Pesanan</a>
    </div>
</div>

<form method="get" action="/bakery/production" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari produk, nomor pesanan, pelanggan..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="status" class="form-control" aria-label="Filter Status Produksi">
        <option value="">Semua Status</option>
        <?php foreach ($prodLabels as $k => $lbl): ?>
            <option value="<?= $e($k) ?>"<?= ($statusFilter ?? '') === $k ? ' selected' : '' ?>><?= $e($lbl) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($searchQuery ?? '') !== '' || ($statusFilter ?? '') !== ''): ?>
        <a href="/bakery/production" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($tasks === []): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada pekerjaan produksi</div>
            <p class="text-muted mb-0">Konfirmasi pesanan di menu Pesanan agar pekerjaan produksi muncul di antrean ini.</p>
        </div>
    </div>
<?php else: ?>
    <div class="item-list">
        <?php foreach ($tasks as $pt): ?>
            <article class="card">
                <div class="item-card-top">
                    <div>
                        <div class="item-title"><?= $e($pt['product_name_snapshot']) ?></div>
                        <div class="item-meta mt-2">
                            <a href="/bakery/orders/<?= (int) $pt['order_id'] ?>"><strong><?= $e($pt['order_no']) ?></strong></a>
                            <span>Pelanggan: <?= $e($pt['customer_name']) ?></span>
                            <span>Target: <strong><?= $e($formatQty((int) $pt['planned_quantity_milli'])) ?> <?= $e($pt['unit_name_snapshot']) ?></strong></span>
                            <span>Batas: <strong><?= $e($formatDate((string) $pt['due_at'], true)) ?></strong></span>
                        </div>
                        <?php if (!empty($pt['item_notes'])): ?>
                            <div class="form-hint mt-2">Catatan item: <?= $e($pt['item_notes']) ?></div>
                        <?php endif; ?>
                    </div>
                    <span class="badge badge-<?= $e($pt['status']) ?>">
                        <?= $e($prodLabels[(string) $pt['status']] ?? (string) $pt['status']) ?>
                    </span>
                </div>

                <form method="post" action="/bakery/production/<?= (int) $pt['id'] ?>/update" class="form-stack mt-3">
                    <?= $csrfField ?>

                    <div class="form-row form-row-2">
                        <div class="form-group">
                            <label class="form-label">Status Produksi</label>
                            <select name="status" class="form-control">
                                <?php foreach ($prodLabels as $k => $lbl): ?>
                                    <option value="<?= $e($k) ?>"<?= $pt['status'] === $k ? ' selected' : '' ?>><?= $e($lbl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Jumlah Selesai (<?= $e($pt['unit_name_snapshot']) ?>)</label>
                            <input
                                type="text"
                                name="completed_quantity"
                                class="form-control"
                                value="<?= $e(FormatHelper::formatMilliInput((int) $pt['completed_quantity_milli'])) ?>"
                            >
                        </div>
                    </div>

                    <div class="form-row form-row-2">
                        <div class="form-group">
                            <label class="form-label">Penanggung Jawab</label>
                            <select name="assigned_to" class="form-control">
                                <option value="">— Belum ditentukan —</option>
                                <?php foreach ($activeUsers as $u): ?>
                                    <option value="<?= (int) $u['id'] ?>"<?= (string) ($pt['assigned_to'] ?? '') === (string) $u['id'] ? ' selected' : '' ?>>
                                        <?= $e($u['full_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Catatan Produksi</label>
                            <input type="text" name="notes" class="form-control" value="<?= $e($pt['notes'] ?? '') ?>" placeholder="Contoh: loyang 1 matang, tinggal dekor" maxlength="300">
                        </div>
                    </div>

                    <div class="page-actions">
                        <button type="submit" class="btn btn-bakery btn-sm">Simpan Progres</button>
                        <a href="/bakery/production/<?= (int) $pt['id'] ?>/consumption" class="btn btn-sm">Catat Konsumsi Bahan</a>
                    </div>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
