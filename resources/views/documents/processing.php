<?php
$ui = $ui ?? [];
$current = (string) ($status['status'] ?? $document['processing_status'] ?? 'uploaded');
$condition = (string) ($ui['condition'] ?? 'waiting');
$done = in_array($condition, ['done', 'review', 'reprocess'], true);
?>
<div class="page-header">
    <div>
        <h1>Progres pemrosesan</h1>
        <p class="muted">Status mengikuti proses di server. Jika dokumen membutuhkan OCR, biarkan halaman ini terbuka sampai pembacaan pindaian selesai.</p>
    </div>
    <a class="btn btn-ghost" href="<?= e(url('/processing')) ?>"><?= icon('arrow-left') ?><span>Daftar proses</span></a>
</div>
<section class="card" id="processing-panel"
         data-status-url="<?= e(url('/api/documents/' . $document['id'] . '/processing')) ?>"
         data-review-url="<?= e(url('/documents/' . $document['id'] . '/review')) ?>"
         data-document-url="<?= e(url('/documents/' . $document['id'])) ?>"
         data-resume-url="<?= e(url('/documents/' . $document['id'] . '/processing/resume')) ?>"
         data-cancel-url="<?= e(url('/documents/' . $document['id'] . '/processing/cancel')) ?>"
         data-status="<?= e($current) ?>"
         data-condition="<?= e($condition) ?>"
         data-ocr-url="<?= e(url('/api/documents/' . $document['id'] . '/ocr')) ?>">
    <?= csrf_field() ?>
    <p class="mono muted"><?= e($document['document_number']) ?></p>
    <h2><?= e($document['title']) ?></h2>
    <p id="processing-status"><?= status_badge((string) ($ui['status_key'] ?? $current), (string) ($ui['status_label'] ?? '')) ?></p>
    <p id="processing-message"><?= e((string) ($ui['message'] ?? 'Menunggu pemrosesan.')) ?></p>
    <p class="muted" id="processing-hint" <?= empty($ui['hint']) ? 'hidden' : '' ?>><?= e((string) ($ui['hint'] ?? '')) ?></p>
    <div class="form-actions" id="processing-actions">
        <?php if ($condition === 'review'): ?>
            <a class="btn btn-primary" id="processing-primary" href="<?= e(url('/documents/' . $document['id'] . '/review')) ?>"><?= icon('clipboard-check') ?><span>Tinjau hasil</span></a>
            <a class="btn btn-outline" href="<?= e(url('/documents/' . $document['id'])) ?>"><?= icon('eye') ?><span>Lihat dokumen</span></a>
        <?php elseif ($condition === 'done'): ?>
            <a class="btn btn-primary" id="processing-primary" href="<?= e(url('/documents/' . $document['id'])) ?>"><?= icon('eye') ?><span>Lihat dokumen</span></a>
        <?php elseif ($condition === 'reprocess'): ?>
            <form method="post" action="<?= e(url('/documents/' . $document['id'] . '/processing/resume')) ?>" id="processing-reprocess-form">
                <?= csrf_field() ?>
                <button class="btn btn-primary" type="submit" data-loading-label="Memproses..."><?= icon('refresh-cw') ?><span>Proses ulang</span></button>
            </form>
            <a class="btn btn-outline" href="<?= e(url('/documents/' . $document['id'])) ?>"><?= icon('eye') ?><span>Lihat dokumen</span></a>
        <?php else: ?>
            <a class="btn btn-outline" id="processing-primary" href="<?= e(url('/documents/' . $document['id'])) ?>"><?= icon('eye') ?><span>Lihat dokumen</span></a>
            <form method="post" action="<?= e(url('/documents/' . $document['id'] . '/processing/cancel')) ?>" data-confirm="Batalkan proses dokumen ini?" id="processing-cancel-form">
                <?= csrf_field() ?>
                <button class="btn btn-danger" type="submit" data-loading-label="Membatalkan..."><?= icon('x-circle') ?><span>Batalkan proses</span></button>
            </form>
        <?php endif; ?>
    </div>
    <div class="progress-track"><div class="progress-fill" id="processing-progress"></div></div>
    <p class="muted" id="ocr-progress-detail" hidden></p>
    <ol class="processing-steps" id="processing-steps">
        <li data-stage="uploaded"><?= icon('check-circle') ?> Tersimpan</li>
        <li data-stage="validating"><?= icon('clipboard-check') ?> Memeriksa berkas</li>
        <li data-stage="extracting"><?= icon('file-text') ?> Mengambil teks</li>
        <li data-stage="ocr_processing"><?= icon('scan-line') ?> Membaca pindaian</li>
        <li data-stage="analyzing"><?= icon('sparkles') ?> Analisis AI</li>
        <li data-stage="metadata_generated"><?= icon('pencil') ?> Menunggu tinjauan</li>
        <li data-stage="indexing"><?= icon('file-search') ?> Menyiapkan pencarian</li>
        <li data-stage="completed"><?= icon('check-circle') ?> Selesai</li>
    </ol>
    <div class="alert" id="processing-recovery" hidden>
        Status belum dapat diperbarui. Proses di server mungkin masih berjalan. Jangan unggah ulang berkas yang sama sebelum memeriksa daftar dokumen.
        <button class="btn btn-secondary btn-sm" type="button" id="processing-retry"><?= icon('refresh-cw') ?><span>Periksa status lagi</span></button>
    </div>
</section>
