<div class="page-header">
    <div>
        <h1>Pengaturan</h1>
        <p class="muted">Pemeriksaan sistem dan pengaturan operasional. Kunci API tidak ditampilkan.</p>
    </div>
</div>
<section class="health-list">
    <article class="card health-item"><p>PHP</p><strong><?= e((string) $health['php']) ?></strong></article>
    <article class="card health-item"><p>Database</p><strong><?= !empty($health['database']) ? 'Terhubung' : 'Gagal' ?></strong></article>
    <article class="card health-item"><p>Penyimpanan</p><strong><?= !empty($health['storage']) ? 'Dapat ditulis' : 'Tidak dapat ditulis' ?></strong></article>
    <article class="card health-item"><p>Layanan AI</p><strong><?= $gemini ? 'Terkonfigurasi' : 'Belum diisi' ?></strong></article>
</section>
<section class="card">
    <div class="section-head"><h2>Pengaturan aplikasi</h2></div>
    <p class="muted">Kunci API Gemini hanya dibaca dari file .env di server dan tidak ditampilkan di antarmuka.</p>
    <form class="form-grid" method="post" action="<?= e(url('/settings')) ?>">
        <?= csrf_field() ?>
        <label>Zona waktu <input type="text" name="app.timezone" value="<?= e((string) ($settings['app.timezone'] ?? 'Asia/Jakarta')) ?>"></label>
        <label>Ukuran unggah maksimum (MB) <input type="number" name="upload.max_size_mb" value="<?= e((string) ($settings['upload.max_size_mb'] ?? '20')) ?>"></label>
        <label>Bahasa pemindaian <input type="text" name="ocr.language" value="<?= e((string) ($settings['ocr.language'] ?? 'ind+eng')) ?>"></label>
        <label>Jumlah pekerjaan per proses <input type="number" name="queue.batch_size" value="<?= e((string) ($settings['queue.batch_size'] ?? '5')) ?>"></label>
        <label>Ambang peringatan penyimpanan (%) <input type="number" name="storage.alert_percent" value="<?= e((string) ($settings['storage.alert_percent'] ?? '85')) ?>"></label>
        <p class="muted">Model percakapan: <?= e((string) config('gemini.chat_model')) ?> · Model analisis: <?= e((string) config('gemini.analysis_model')) ?>.</p>
        <div class="form-actions"><button class="btn btn-primary" type="submit" data-loading-label="Menyimpan..."><?= icon('save') ?><span>Simpan pengaturan</span></button></div>
    </form>
    <p class="muted">Mesin pindaian: <?= e((string) ($ocr['driver'] ?? '—')) ?> · Tesseract <?= !empty($ocr['tesseract']) ? 'tersedia' : 'tidak tersedia' ?></p>
</section>
<section class="card">
    <div class="section-head"><h2>Cadangan</h2></div>
    <form method="post" action="<?= e(url('/settings/backup')) ?>" data-confirm="Buat cadangan lengkap sekarang?">
        <?= csrf_field() ?>
        <button class="btn btn-secondary" type="submit" data-loading-label="Membuat cadangan..."><?= icon('archive') ?><span>Buat cadangan lengkap</span></button>
    </form>
    <div class="table-wrap" style="margin-top: 12px;">
        <table class="table">
            <thead><tr><th>Berkas</th><th>Ukuran</th><th>Terverifikasi</th><th>Waktu</th></tr></thead>
            <tbody>
            <?php foreach ($backups as $backup): ?>
                <tr>
                    <td><?= e($backup['filename']) ?></td>
                    <td class="mono"><?= e(format_bytes((int) $backup['size_bytes'])) ?></td>
                    <td><?= ((int) $backup['verified'] === 1) ? 'Ya' : 'Tidak' ?></td>
                    <td><?= e(format_date((string) $backup['created_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<section class="card">
    <details class="disclose">
        <summary>Antrian pekerjaan</summary>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>ID</th><th>Kelas</th><th>Percobaan</th><th>Dibuat</th></tr></thead>
                <tbody>
                <?php foreach ($jobs as $job): ?>
                    <tr>
                        <td><?= (int) $job['id'] ?></td>
                        <td class="mono"><?= e($job['job_class']) ?></td>
                        <td><?= (int) $job['attempts'] ?></td>
                        <td><?= e(format_date((string) $job['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <h3>Pekerjaan gagal</h3>
        <ul class="plain-list">
            <?php foreach ($failed as $job): ?>
                <li><?= e($job['job_class']) ?> · <?= e(mb_substr((string) $job['error'], 0, 160)) ?></li>
            <?php endforeach; ?>
        </ul>
        <h3>Riwayat eksekusi</h3>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Job</th><th>Status</th><th>Mulai</th><th>Selesai</th><th>Error</th></tr></thead>
                <tbody>
                <?php foreach ($runs as $run): ?>
                    <tr>
                        <td class="mono"><?= e($run['job_class'] ?? '') ?></td>
                        <td><?= status_badge((string) ($run['status'] ?? '')) ?></td>
                        <td><?= e((string) ($run['started_at'] ?? '')) ?></td>
                        <td><?= e((string) ($run['completed_at'] ?? '')) ?></td>
                        <td><?= e((string) ($run['error_message'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </details>
</section>
