<div class="page-header">
    <div>
        <p class="mono muted"><?= e($document['document_number']) ?></p>
        <h1><?= e($document['title']) ?></h1>
        <p class="muted">Riwayat versi berkas dokumen ini.</p>
    </div>
    <a class="btn btn-ghost" href="<?= e(url('/documents/' . $document['id'])) ?>"><?= icon('arrow-left') ?><span>Kembali ke dokumen</span></a>
</div>
<section class="card">
    <div class="section-head"><h2>Unggah versi baru</h2></div>
    <form class="stack" method="post" action="<?= e(url('/documents/' . $document['id'] . '/versions')) ?>" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <label>Berkas versi baru
            <span class="file-picker">
                <input type="file" name="file" required>
                <span class="btn btn-secondary">Pilih berkas</span>
                <span class="muted" data-file-name>Belum ada berkas</span>
            </span>
        </label>
        <label>Catatan revisi <textarea name="revision_notes" rows="3"></textarea></label>
        <button class="btn btn-primary" type="submit" data-loading-label="Mengunggah..."><?= icon('upload') ?><span>Unggah versi baru</span></button>
    </form>
</section>
<div class="table-wrap">
    <table class="table versions-table">
        <thead><tr><th>Versi</th><th>Berkas</th><th>Pengunggah</th><th>Waktu</th><th>Catatan</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($versions as $version): ?>
            <tr>
                <td class="mono"><?= e($version['label']) ?> (<?= (int) $version['version_number'] ?>)</td>
                <td><?= e($version['original_filename']) ?></td>
                <td><?= e($version['uploader_name'] ?? '') ?></td>
                <td><?= e(format_date((string) $version['created_at'])) ?></td>
                <td><?= e((string) $version['revision_notes']) ?></td>
                <td>
                    <form method="post" action="<?= e(url('/documents/' . $document['id'] . '/versions/' . $version['id'] . '/restore')) ?>" data-confirm="Pulihkan versi ini?">
                        <?= csrf_field() ?>
                        <button class="btn btn-secondary btn-sm" type="submit" data-loading-label="Memulihkan...">Pulihkan</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php if (count($versions) >= 2): ?>
    <section class="card" style="margin-top: 16px;">
        <div class="section-head"><h2>Perbandingan versi</h2></div>
        <p>Versi terbaru: <?= e($versions[0]['label']) ?> · <span class="mono"><?= e($versions[0]['checksum_sha256']) ?></span></p>
        <p>Versi sebelumnya: <?= e($versions[1]['label']) ?> · <span class="mono"><?= e($versions[1]['checksum_sha256']) ?></span></p>
        <p><?= $versions[0]['checksum_sha256'] === $versions[1]['checksum_sha256'] ? 'Checksum identik.' : 'Checksum berbeda; berkas versi tidak ditimpa.' ?></p>
    </section>
<?php endif; ?>
