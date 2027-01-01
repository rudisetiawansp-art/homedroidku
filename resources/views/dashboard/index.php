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
        <h1 class="page-title">Beranda</h1>
        <p class="page-subtitle">
            Halo, <?= $e($currentUser['full_name'] ?? 'Pengguna') ?>.
            <?= $isOwner ? 'Ringkasan ruang kerja pribadi, Teaching, dan Bakery.' : 'Ringkasan agenda bersama dan operasional Bakery keluarga.' ?>
        </p>
    </div>
    <div class="page-actions">
        <a href="/bakery/orders/create" class="btn btn-bakery">+ Pesanan</a>
        <a href="/calendar/create" class="btn btn-primary">+ Agenda</a>
        <a href="/tasks/create" class="btn">+ Tugas</a>
    </div>
</div>

<div class="grid grid-2 grid-3">
    <section class="card card-bakery">
        <div class="kpi-label">Pesanan Aktif</div>
        <div class="kpi-value"><?= (int) ($bakeryMetrics['active_orders'] ?? 0) ?></div>
        <div class="form-hint">
            Belum lunas: <?= (int) ($bakeryMetrics['unpaid_orders'] ?? 0) ?>
            (Piutang <?= $e($formatRupiah((int) ($bakeryMetrics['total_receivables'] ?? 0))) ?>)
        </div>
    </section>

    <section class="card card-bakery">
        <div class="kpi-label">Antrean Produksi &amp; Stok Rendah</div>
        <div class="kpi-value"><?= (int) ($bakeryMetrics['open_production_tasks'] ?? 0) ?> / <?= (int) ($lowStockCount ?? 0) ?></div>
        <div class="form-hint">
            Saldo kas: <strong><?= $e($formatRupiah((int) ($cashBalance ?? 0))) ?></strong> ·
            <a href="/bakery/ingredients?low=1">Stok rendah</a>
        </div>
    </section>

    <section class="card">
        <div class="kpi-label">Agenda Hari Ini &amp; Tugas Aktif</div>
        <div class="kpi-value"><?= count($todayEvents) ?> / <?= count($openTasks) ?></div>
        <div class="form-hint">Zona waktu <?= $e($appSettings['timezone']) ?></div>
    </section>
</div>

<div class="grid grid-2 mt-4">
    <section class="card card-bakery">
        <div class="card-header">
            <h2 class="card-title">Pesanan Mendekati Pengambilan</h2>
            <a href="/bakery/orders" class="btn btn-sm">Semua Pesanan</a>
        </div>

        <?php if (($upcomingPickups ?? []) === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada pesanan aktif</div>
                <p class="text-muted mb-0">Buat pesanan baru saat pelanggan mulai memesan kue.</p>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($upcomingPickups as $ord): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <a href="/bakery/orders/<?= (int) $ord['id'] ?>" class="item-title">
                                <?= $e($ord['order_no']) ?> — <?= $e($ord['customer_name']) ?>
                            </a>
                            <span class="badge badge-<?= $e($ord['status']) ?>">
                                <?= $e($orderStatusLabels[(string) $ord['status']] ?? (string) $ord['status']) ?>
                            </span>
                        </div>
                        <div class="item-meta">
                            <span>Ambil: <?= $e($formatDate((string) $ord['pickup_at'], true)) ?></span>
                            <span>Total: <?= $e($formatRupiah((int) $ord['order_total'])) ?></span>
                            <?php if ((int) $ord['remaining_balance'] > 0): ?>
                                <span class="text-danger">Sisa: <?= $e($formatRupiah((int) $ord['remaining_balance'])) ?></span>
                            <?php else: ?>
                                <span class="text-success">Lunas</span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card card-bakery">
        <div class="card-header">
            <h2 class="card-title">Produksi Belum Selesai</h2>
            <a href="/bakery/production" class="btn btn-sm">Antrean Produksi</a>
        </div>

        <?php if (($openProduction ?? []) === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Antrean produksi kosong</div>
                <p class="text-muted mb-0">Pekerjaan produksi otomatis dibuat ketika pesanan dikonfirmasi.</p>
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
                            <span><?= $e($formatQty((int) $pt['planned_quantity_milli'])) ?> <?= $e($pt['unit_name_snapshot']) ?></span>
                            <span>Target: <?= $e($formatDate((string) $pt['due_at'], true)) ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<div class="grid grid-2 mt-4">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Agenda Mendatang</h2>
            <a href="/calendar" class="btn btn-sm">Lihat Semua</a>
        </div>

        <?php if ($upcomingEvents === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada agenda mendatang</div>
                <p class="text-muted mb-0">Tambahkan agenda pribadi atau bersama agar jadwal harian terpantau.</p>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($upcomingEvents as $ev): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <span class="item-title"><?= $e($ev['title']) ?></span>
                            <div class="item-actions">
                                <span class="badge badge-<?= $e($ev['module']) ?>"><?= $e(ucfirst((string) $ev['module'])) ?></span>
                                <span class="badge badge-<?= $e($ev['visibility']) ?>">
                                    <?= $ev['visibility'] === 'private' ? 'Privat' : 'Bersama' ?>
                                </span>
                            </div>
                        </div>
                        <div class="item-meta">
                            <span>Mulai: <?= $e($formatDate((string) $ev['starts_at'], true)) ?></span>
                            <?php if (!empty($ev['location'])): ?>
                                <span>Lokasi: <?= $e($ev['location']) ?></span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Tugas Aktif</h2>
            <a href="/tasks" class="btn btn-sm">Lihat Semua</a>
        </div>

        <?php if ($openTasks === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Tidak ada tugas aktif</div>
                <p class="text-muted mb-0">Semua tugas selesai atau belum ada tugas yang dibuat.</p>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($openTasks as $task): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <span class="item-title"><?= $e($task['title']) ?></span>
                            <div class="item-actions">
                                <span class="badge badge-<?= $e($task['status']) ?>">
                                    <?= $task['status'] === 'in_progress' ? '● Dikerjakan' : '○ Terbuka' ?>
                                </span>
                                <span class="badge badge-<?= $e($task['visibility']) ?>">
                                    <?= $task['visibility'] === 'private' ? 'Privat' : 'Bersama' ?>
                                </span>
                            </div>
                        </div>
                        <div class="item-meta">
                            <span>Modul: <?= $e(ucfirst((string) $task['module'])) ?></span>
                            <?php if (!empty($task['due_at'])): ?>
                                <span>Tenggat: <?= $e($formatDate((string) $task['due_at'], true)) ?></span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php if ($isOwner && is_array($teachingSummary ?? null)): ?>
    <section class="card card-teaching mt-4">
        <div class="card-header">
            <h2 class="card-title">Teaching Workspace</h2>
            <span class="badge badge-teaching">
                <?= !empty($teachingSummary['active_period']) ? $e($teachingSummary['active_period']['label']) : 'Khusus Owner' ?>
            </span>
        </div>

        <div class="item-meta">
            <span>Jadwal <?= $e($teachingSummary['today_label']) ?>: <strong><?= count($teachingSummary['today_schedules']) ?> sesi</strong></span>
            <span>Rencana Siap/Draft: <strong><?= (int) ($teachingSummary['plan_counts']['ready'] ?? 0) ?> / <?= (int) ($teachingSummary['plan_counts']['draft'] ?? 0) ?></strong></span>
            <span>Dokumen: <strong><?= (int) ($documentCount ?? 0) ?></strong></span>
            <span>Backup terakhir: <strong><?= $lastBackupAt ? $e($formatDate($lastBackupAt, true)) : 'Belum pernah' ?></strong></span>
        </div>

        <?php if (!empty($teachingSummary['today_schedules'])): ?>
            <div class="item-list mt-3">
                <?php foreach ($teachingSummary['today_schedules'] as $sc): ?>
                    <div class="item-card">
                        <div class="item-card-top">
                            <span class="item-title"><?= $e($sc['subject_name']) ?> — <?= $e($sc['class_name']) ?></span>
                            <span class="badge badge-teaching"><?= $e($sc['start_time']) ?>–<?= $e($sc['end_time']) ?></span>
                        </div>
                        <?php if (!empty($sc['room'])): ?>
                            <div class="form-hint">Ruang: <?= $e($sc['room']) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="page-actions mt-3">
            <a href="/teaching" class="btn btn-teaching btn-sm">Ringkasan Teaching</a>
            <a href="/teaching/schedules" class="btn btn-sm">Jadwal</a>
            <a href="/teaching/plans/create" class="btn btn-sm">+ Rencana</a>
            <a href="/teaching/journals/create" class="btn btn-sm">+ Jurnal</a>
            <a href="/settings" class="btn btn-sm">Pengaturan &amp; Backup</a>
        </div>
    </section>
<?php endif; ?>
