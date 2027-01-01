<div class="page-header">
    <div>
        <h1 class="page-title">AI Assistant</h1>
        <p class="page-subtitle">
            Asisten pendukung berbasis draft (AI tidak mengubah data operasional secara otomatis).
        </p>
    </div>
    <div class="page-actions">
        <span class="badge <?= $providerConfigured ? 'badge-done' : 'badge-open' ?>">
            <?= $providerConfigured ? '● Provider: ' . $e($providerName) . ' (' . $e($modelName) . ')' : '○ AI Belum Dikonfigurasi' ?>
        </span>
    </div>
</div>

<?php if ($isOwner): ?>
    <div class="page-actions mb-3">
        <a href="/ai?workspace=bakery" class="btn <?= $workspace === 'bakery' ? 'btn-bakery' : '' ?> btn-sm">Bakery Assistant</a>
        <a href="/ai?workspace=teaching" class="btn <?= $workspace === 'teaching' ? 'btn-teaching' : '' ?> btn-sm">Teaching Assistant (Owner)</a>
    </div>
<?php endif; ?>

<?php if (!$providerConfigured): ?>
    <div class="alert alert-info">
        AI Assistant belum diaktifkan di server. Atur <code>AI_PROVIDER</code> (<code>gemini</code> atau <code>openai</code>), <code>AI_API_KEY</code>, dan <code>AI_MODEL</code> pada environment variable server (jangan simpan API key di database atau browser). Semua fitur utama MyWork tetap berjalan normal tanpa AI.
    </div>
<?php endif; ?>

<?php if (!empty($aiError)): ?>
    <div class="alert alert-error" role="alert"><?= $e($aiError) ?></div>
<?php endif; ?>

<div class="grid grid-2">
    <section class="card <?= $workspace === 'teaching' ? 'card-teaching' : 'card-bakery' ?>">
        <div class="card-header">
            <h2 class="card-title">
                <?= $workspace === 'teaching' ? 'Teaching Assistant (Khusus Owner)' : 'Bakery Assistant' ?>
            </h2>
            <span class="badge <?= $workspace === 'teaching' ? 'badge-teaching' : 'badge-bakery' ?>">Draft Only</span>
        </div>

        <form method="post" action="/ai/generate" class="form-stack" data-local-draft="ai_form_<?= $e($workspace) ?>">
            <?= $csrfField ?>
            <input type="hidden" name="workspace" value="<?= $e($workspace) ?>">

            <div class="form-group">
                <label for="feature_key" class="form-label">Pilih Kemampuan AI *</label>
                <select id="feature_key" name="feature_key" class="form-control" required>
                    <?php foreach ($features as $fKey => $fMeta): ?>
                        <?php if ($fMeta['workspace'] !== $workspace) continue; ?>
                        <option value="<?= $e($fKey) ?>"<?= ($featureKey ?? '') === $fKey ? ' selected' : '' ?>>
                            <?= $e($fMeta['label']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($workspace === 'bakery'): ?>
                <div class="form-group">
                    <label for="product_id" class="form-label">Produk Terpilih (untuk Deskripsi Produk)</label>
                    <select id="product_id" name="product_id" class="form-control">
                        <option value="">— Opsional: Pilih Produk dari Katalog —</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"<?= (string) ($selectedProductId ?? '') === (string) $p['id'] ? ' selected' : '' ?>>
                                <?= $e($p['name']) ?> (<?= $e($formatRupiah((int) $p['selling_price'])) ?>/<?= $e($p['unit_name']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-row form-row-2">
                    <div class="form-group">
                        <label for="from_date" class="form-label">Periode Laporan (Dari)</label>
                        <input type="date" id="from_date" name="from_date" class="form-control" value="<?= $e($fromDate) ?>">
                    </div>
                    <div class="form-group">
                        <label for="to_date" class="form-label">Periode Laporan (Sampai)</label>
                        <input type="date" id="to_date" name="to_date" class="form-control" value="<?= $e($toDate) ?>">
                    </div>
                </div>
                <div class="form-hint">
                    Data antrean produksi, pesanan aktif, dan laporan bisnis dikirim dalam bentuk <strong>anonim/agregat</strong> (tanpa nama, nomor HP, atau alamat pelanggan).
                </div>
            <?php else: ?>
                <div class="form-hint">
                    Masukkan mata pelajaran, tingkat kelas, topik, atau catatan refleksi secara umum. <strong>Jangan memasukkan data pribadi siswa</strong> ke dalam prompt.
                </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="user_input" class="form-label">Konteks Tambahan / Permintaan</label>
                <textarea id="user_input" name="user_input" class="form-control" rows="5" maxlength="4000" placeholder="<?= $workspace === 'teaching' ? 'Contoh: Mapel Matematika kelas 7, topik Persamaan Linear Satu Variabel, durasi 2x40 menit...' : 'Contoh: Fokuskan nada hangat untuk promo WhatsApp, atau soroti prioritas produksi pagi...' ?>"><?= $e($userInput ?? '') ?></textarea>
                <span class="form-hint" data-draft-status></span>
            </div>

            <div class="page-actions">
                <button type="submit" class="btn <?= $workspace === 'teaching' ? 'btn-teaching' : 'btn-bakery' ?>">Buat Draft AI</button>
                <button type="button" class="btn btn-sm" data-clear-draft="ai_form_<?= $e($workspace) ?>">Hapus Draft Lokal</button>
            </div>
        </form>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Hasil Draft AI</h2>
            <?php if ($draftOutput !== null): ?>
                <button type="button" class="btn btn-sm" data-copy-target="ai-draft-output">Salin Draft</button>
            <?php endif; ?>
        </div>

        <?php if ($draftOutput === null): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada draft yang dihasilkan</div>
                <p class="text-muted mb-0">Pilih fitur di sebelah kiri dan klik "Buat Draft AI". Hasil selalu berbentuk draft dan perlu Anda tinjau sebelum disimpan manual.</p>
            </div>
        <?php else: ?>
            <div class="alert alert-warning">
                <strong>Draft AI (Belum Disimpan):</strong> Tinjau dan sesuaikan terlebih dahulu sebelum digunakan pada data operasional.
            </div>
            <pre id="ai-draft-output" class="ai-draft-box"><?= $e($draftOutput) ?></pre>

            <div class="page-actions mt-3">
                <?php if ($workspace === 'teaching'): ?>
                    <a href="/teaching/plans/create" class="btn btn-teaching btn-sm">Buka Form Rencana Pembelajaran →</a>
                <?php else: ?>
                    <a href="/bakery/products" class="btn btn-bakery btn-sm">Buka Katalog Produk →</a>
                    <a href="/bakery/production" class="btn btn-sm">Buka Antrean Produksi →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2 class="card-title">Riwayat Metadata Penggunaan AI</h2>
        <span class="form-hint">Hanya menyimpan metadata (tanpa isi prompt sensitif)</span>
    </div>

    <?php if ($recentUsage === []): ?>
        <div class="empty-state">
            <div class="empty-state-title">Belum ada riwayat penggunaan AI</div>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Pengguna</th>
                        <th>Workspace / Fitur</th>
                        <th>Provider</th>
                        <th>Status</th>
                        <th class="text-right">Karakter (In/Out)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentUsage as $u): ?>
                        <tr>
                            <td class="nowrap"><?= $e($formatDate((string) $u['created_at'], true)) ?></td>
                            <td><?= $e($u['username']) ?></td>
                            <td>
                                <span class="badge badge-<?= $e($u['workspace']) ?>"><?= $e(ucfirst((string) $u['workspace'])) ?></span>
                                <code><?= $e($u['feature_key']) ?></code>
                            </td>
                            <td><?= $e($u['provider_key']) ?><?= !empty($u['model_key']) ? ' / ' . $e($u['model_key']) : '' ?></td>
                            <td>
                                <span class="badge <?= $u['status'] === 'success' ? 'badge-done' : ($u['status'] === 'blocked' ? 'badge-cancelled' : 'badge-open') ?>">
                                    <?= $e(strtoupper((string) $u['status'])) ?>
                                </span>
                                <?php if (!empty($u['error_code'])): ?>
                                    <div class="form-hint"><code><?= $e($u['error_code']) ?></code></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right nowrap"><?= (int) $u['input_chars'] ?> / <?= (int) $u['output_chars'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
