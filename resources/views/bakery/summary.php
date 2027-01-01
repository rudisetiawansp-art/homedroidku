<?php
$orderStatusLabels = [
    'draft' => '○ Draft',
    'confirmed' => '● Dikonfirmasi',
    'in_production' => '⚙ Produksi',
    'ready' => '★ Siap Ambil',
    'completed' => '✓ Selesai',
    'cancelled' => '✕ Batal',
];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Ringkasan Bakery</h1>
        <p class="page-subtitle">Operasional toko kue made-to-order bersama keluarga.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/orders/create" class="btn btn-bakery">+ Buat Pesanan</a>
        <a href="/bakery/customers/create" class="btn">+ Pelanggan</a>
        <a href="/bakery/products/create" class="btn">+ Produk</a>
    </div>
</div>

<div class="grid grid-2 grid-3">
    <section class="card card-bakery">
        <div class="kpi-label">Pesanan Aktif</div>
        <div class="kpi-value"><?= (int) $metrics['active_orders'] ?></div>
        <div class="form-hint">Draft, dikonfirmasi, produksi, atau siap ambil</div>
    </section>

    <section class="card card-bakery">
        <div class="kpi-label">Piutang Pesanan</div>
        <div class="kpi-value"><?= $e($formatRupiah((int) $metrics['total_receivables'])) ?></div>
        <div class="form-hint"><?= (int) $metrics['unpaid_orders'] ?> pesanan belum lunas</div>
    </section>

    <section class="card card-bakery">
        <div class="kpi-label">Saldo Kas Bakery</div>
        <div class="kpi-value"><?= $e($formatRupiah((int) ($cashBalance ?? 0))) ?></div>
        <div class="form-hint">
            Penerimaan pesanan: <?= $e($formatRupiah((int) $netReceipts)) ?> ·
            <a href="/bakery/reports">Laporan →</a>
        </div>
    </section>

    <section class="card">
        <div class="kpi-label">Produksi Belum Selesai</div>
        <div class="kpi-value"><?= (int) $metrics['open_production_tasks'] ?></div>
        <div class="form-hint"><a href="/bakery/production">Buka antrean produksi →</a></div>
    </section>

    <section class="card">
        <div class="kpi-label">Bahan Stok Rendah</div>
        <div class="kpi-value <?= (int) ($lowStockCount ?? 0) > 0 ? 'text-danger' : '' ?>"><?= (int) ($lowStockCount ?? 0) ?></div>
        <div class="form-hint"><a href="/bakery/ingredients?low=1">Cek bahan &amp; stok →</a></div>
    </section>

    <section class="card">
        <div class="kpi-label">Pelanggan &amp; Produk Aktif</div>
        <div class="kpi-value"><?= (int) $activeCustomers ?> / <?= (int) $activeProducts ?></div>
        <div class="form-hint"><a href="/bakery/customers">Pelanggan</a> · <a href="/bakery/products">Produk</a></div>
    </section>
</div>

<div class="grid grid-2 mt-4">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Pengambilan Terdekat</h2>
            <a href="/bakery/orders" class="btn btn-sm">Semua Pesanan</a>
        </div>

        <?php if ($upcomingPickups === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada pesanan aktif</div>
                <p class="text-muted mb-0">Pesanan yang sedang berjalan akan muncul di sini sesuai jadwal pengambilan.</p>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($upcomingPickups as $ord): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <a href="/bakery/orders/<?= (int) $ord['id'] ?>" class="item-title">
                                <?= $e($ord['order_no']) ?> · <?= $e($ord['customer_name']) ?>
                            </a>
                            <span class="badge badge-<?= $e($ord['status']) ?>">
                                <?= $e($orderStatusLabels[(string) $ord['status']] ?? (string) $ord['status']) ?>
                            </span>
                        </div>
                        <div class="item-meta">
                            <span>Ambil: <?= $e($formatDate((string) $ord['pickup_at'], true)) ?></span>
                            <span>Total: <?= $e($formatRupiah((int) $ord['order_total'])) ?></span>
                            <span>Sisa: <?= $e($formatRupiah((int) $ord['remaining_balance'])) ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Antrean Produksi</h2>
            <a href="/bakery/production" class="btn btn-sm">Lihat Semua</a>
        </div>

        <?php if ($openProduction === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Tidak ada pekerjaan produksi</div>
                <p class="text-muted mb-0">Konfirmasi pesanan untuk menjadwalkan pekerjaan produksi otomatis.</p>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($openProduction as $pt): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <span class="item-title"><?= $e($pt['product_name_snapshot']) ?></span>
                            <span class="badge badge-<?= $e($pt['status']) ?>">
                                <?= $pt['status'] === 'in_progress' ? '● Dikerjakan' : '○ Antre' ?>
                            </span>
                        </div>
                        <div class="item-meta">
                            <a href="/bakery/orders/<?= (int) $pt['order_id'] ?>"><?= $e($pt['order_no']) ?></a>
                            <span>Pelanggan: <?= $e($pt['customer_name']) ?></span>
                            <span>Target: <?= $e($formatQty((int) $pt['planned_quantity_milli'])) ?> <?= $e($pt['unit_name_snapshot']) ?></span>
                            <span>Batas: <?= $e($formatDate((string) $pt['due_at'], true)) ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
