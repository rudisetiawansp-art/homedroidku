<?php
$methodLabels = ['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'other' => 'Lainnya'];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Pengeluaran Operasional</h1>
        <p class="page-subtitle">Dicatat terpisah dari pembelian bahan baku dan otomatis masuk ke ledger arus kas keluar (append-only).</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/reports" class="btn">Lihat Laporan Kas</a>
    </div>
</div>

<section class="card card-bakery">
    <div class="card-header">
        <h2 class="card-title">Catat Pengeluaran Baru</h2>
    </div>

    <form method="post" action="/bakery/expenses" class="form-stack">
        <?= $csrfField ?>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="expense_date" class="form-label">Tanggal Pengeluaran *</label>
                <input type="date" id="expense_date" name="expense_date" class="form-control" value="<?= $e($todayDate) ?>" required>
            </div>
            <div class="form-group">
                <label for="category" class="form-label">Kategori *</label>
                <select id="category" name="category" class="form-control" required>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $e($cat) ?>"><?= $e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="description" class="form-label">Deskripsi Pengeluaran *</label>
            <input type="text" id="description" name="description" class="form-control" placeholder="Contoh: Gas LPG 12kg, Kotak kue 20x20 (50 pcs)" required maxlength="250">
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="amount" class="form-label">Nominal (Rp) *</label>
                <input type="number" id="amount" name="amount" class="form-control" min="1" step="1" required>
            </div>
            <div class="form-group">
                <label for="payment_method" class="form-label">Metode Pembayaran *</label>
                <select id="payment_method" name="payment_method" class="form-control">
                    <option value="cash">Tunai</option>
                    <option value="transfer">Transfer</option>
                    <option value="qris">QRIS</option>
                    <option value="other">Lainnya</option>
                </select>
            </div>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="paid_at" class="form-label">Waktu Bayar (Tanggal Kas)</label>
                <input type="datetime-local" id="paid_at" name="paid_at" class="form-control" value="<?= $e($nowLocal) ?>">
            </div>
            <div class="form-group">
                <label for="notes" class="form-label">Catatan (Opsional)</label>
                <input type="text" id="notes" name="notes" class="form-control" maxlength="500">
            </div>
        </div>

        <div>
            <button type="submit" class="btn btn-bakery">Simpan Pengeluaran</button>
        </div>
    </form>
</section>

<form method="get" action="/bakery/expenses" class="filter-bar mt-4">
    <input type="search" name="q" class="form-control" placeholder="Cari deskripsi pengeluaran..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="category" class="form-control" aria-label="Filter Kategori">
        <option value="">Semua Kategori</option>
        <?php foreach ($categories as $cat): ?>
            <option value="<?= $e($cat) ?>"<?= ($categoryFilter ?? '') === $cat ? ' selected' : '' ?>><?= $e($cat) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($searchQuery ?? '') !== '' || ($categoryFilter ?? '') !== ''): ?>
        <a href="/bakery/expenses" class="btn">Reset</a>
    <?php endif; ?>
</form>

<section class="card">
    <div class="card-header">
        <h2 class="card-title">Daftar Pengeluaran (<?= count($expenses) ?>)</h2>
    </div>

    <?php if ($expenses === []): ?>
        <div class="empty-state">
            <div class="empty-state-title">Belum ada pengeluaran operasional tercatat</div>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Kategori &amp; Deskripsi</th>
                        <th>Metode</th>
                        <th class="text-right">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($expenses as $exp): ?>
                        <tr>
                            <td class="nowrap"><?= $e($exp['expense_date']) ?></td>
                            <td>
                                <span class="badge badge-bakery"><?= $e($exp['category']) ?></span>
                                <div class="item-title mt-2"><?= $e($exp['description']) ?></div>
                                <div class="form-hint">Dicatat oleh <?= $e($exp['creator_name']) ?> · Kas: <?= $e($formatDate((string) $exp['paid_at'], true)) ?></div>
                            </td>
                            <td><?= $e($methodLabels[(string) $exp['payment_method']] ?? (string) $exp['payment_method']) ?></td>
                            <td class="text-right nowrap"><strong><?= $e($formatRupiah((int) $exp['amount'])) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
