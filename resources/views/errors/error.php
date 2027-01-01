<div class="empty-state">
    <div class="kpi-value"><?= $e((string) ($code ?? 500)) ?></div>
    <div class="empty-state-title"><?= $e($heading ?? 'Terjadi Kesalahan') ?></div>
    <p class="text-muted"><?= $e($message ?? 'Permintaan tidak dapat diproses.') ?></p>
    <div class="mt-3">
        <a href="<?= is_array($currentUser ?? null) ? '/' : '/login' ?>" class="btn btn-primary">
            <?= is_array($currentUser ?? null) ? 'Kembali ke Beranda' : 'Ke Halaman Masuk' ?>
        </a>
    </div>
</div>
