<?php
$manual = [];
foreach ($fields as $key => $row) {
    if ((int) ($row['is_manual'] ?? 0) === 1) {
        $manual[$key] = true;
    }
}
$fieldBadge = static function (string $key) use ($fields, $manual, $document): string {
    $value = (string) ($document[$key] ?? ($fields[$key]['meta_value'] ?? ''));
    if (!empty($manual[$key])) {
        return '<span class="badge badge-success">Diedit manual</span>';
    }
    $origin = (string) ($fields[$key]['origin'] ?? '');
    $confidence = isset($fields[$key]['confidence']) ? (float) $fields[$key]['confidence'] : null;
    $page = $fields[$key]['source_page'] ?? '';
    if ($origin === 'missing' || ($value === '' && ($fields[$key]['source'] ?? '') === 'ai')) {
        return '<span class="badge">Tidak ditemukan</span>';
    }
    if (($confidence !== null && $confidence < 0.7) || $origin === 'inferred') {
        return '<span class="badge badge-warning">Perlu verifikasi</span>';
    }
    if (!empty($fields[$key]) && ($fields[$key]['source'] ?? '') === 'ai') {
        return '<span class="badge badge-ai">Dibuat AI' . ($page ? ' · Hal. ' . (int) $page : '') . '</span>';
    }
    return '';
};
$needs = static function (string $key) use ($fields): string {
    $origin = (string) ($fields[$key]['origin'] ?? '');
    $confidence = isset($fields[$key]['confidence']) ? (float) $fields[$key]['confidence'] : null;
    return (($confidence !== null && $confidence < 0.7) || $origin === 'inferred') ? ' needs-verify' : '';
};
$ext = strtolower((string) $document['extension']);
$previewUrl = url('/documents/' . $document['id'] . '/preview');
$compact = true;
?>
<div class="page-header">
    <div>
        <h1>Tinjau hasil</h1>
        <p class="muted">Bandingkan dokumen asli dengan info yang disarankan sistem, lalu simpan perubahan.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/documents/' . $document['id'])) ?>"><?= icon('eye') ?><span>Lihat dokumen</span></a>
    </div>
</div>
<div class="review-layout">
    <section class="card">
        <div class="section-head">
            <h2>Dokumen asli</h2>
            <span class="file-type"><?= e(file_type_label($ext)) ?></span>
        </div>
        <?php \App\Core\View::include('documents/_viewer', get_defined_vars()); ?>
        <details class="disclose" <?= $pages === [] ? 'open' : '' ?>>
            <summary>Teks sumber</summary>
            <?php if ($pages === []): ?>
                <p class="muted">Teks halaman belum tersedia. Tunggu pemrosesan selesai.</p>
                <a class="btn btn-outline" href="<?= e(url('/documents/' . $document['id'] . '/processing')) ?>">Lihat proses</a>
            <?php endif; ?>
            <?php foreach ($pages as $page): ?>
                <article class="ocr-box" style="margin-bottom: 8px;">
                    <p class="mono">Halaman <?= (int) $page['page_number'] ?> · <?= e((string) $page['source']) ?></p>
                    <pre><?= e((string) $page['text']) ?></pre>
                    <a href="<?= e(url('/documents/' . $document['id'] . '?page=' . $page['page_number'])) ?>">Buka di pratinjau</a>
                </article>
            <?php endforeach; ?>
        </details>
    </section>
    <aside class="inspector card">
        <div class="section-head"><h2>Info dokumen</h2></div>
        <?php if (!empty($document['duplicate_of_id'])): ?>
            <p class="alert alert-warning">Kemungkinan duplikat dari dokumen #<?= (int) $document['duplicate_of_id'] ?>.</p>
        <?php endif; ?>
        <form method="post" action="<?= e(url('/documents/' . $document['id'] . '/review')) ?>" class="stack">
            <?= csrf_field() ?>
            <label>
                <span class="field-head"><span>Judul</span><?= $fieldBadge('title') ?></span>
                <input class="<?= trim($needs('title')) ?>" type="text" name="title" value="<?= e($document['title']) ?>">
            </label>
            <label>
                <span class="field-head"><span>Jenis dokumen</span><?= $fieldBadge('document_type') ?></span>
                <input class="<?= trim($needs('document_type')) ?>" type="text" name="document_type" value="<?= e((string) ($document['document_type'] ?? '')) ?>">
            </label>
            <div class="form-grid">
                <label>
                    <span class="field-head"><span>Nomor</span><?= $fieldBadge('document_number') ?></span>
                    <input class="mono <?= trim($needs('document_number')) ?>" type="text" name="document_number" value="<?= e($document['document_number']) ?>">
                </label>
                <label>
                    <span class="field-head"><span>Tanggal</span><?= $fieldBadge('document_date') ?></span>
                    <input class="<?= trim($needs('document_date')) ?>" type="date" name="document_date" value="<?= e((string) $document['document_date']) ?>">
                </label>
            </div>
            <label>
                <span class="field-head"><span>Instansi</span><?= $fieldBadge('issuer') ?></span>
                <input class="<?= trim($needs('issuer')) ?>" type="text" name="issuer" value="<?= e((string) ($document['issuer'] ?? '')) ?>">
            </label>
            <div class="form-grid">
                <label>Kategori
                    <select name="category_id">
                        <option value="">Tanpa kategori</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>" <?= ((int) $document['category_id'] === (int) $category['id']) ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Folder
                    <select name="folder_id">
                        <?php foreach ($folders as $folder): ?>
                            <option value="<?= (int) $folder['id'] ?>" <?= ((int) $document['folder_id'] === (int) $folder['id']) ? 'selected' : '' ?>><?= e($folder['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label>
                <span class="field-head"><span>Tag</span><?= $fieldBadge('tags') ?></span>
                <input type="text" name="tags" value="<?= e(implode(', ', array_column($tags, 'name'))) ?>">
            </label>
            <div class="form-grid">
                <label>Status
                    <select name="status">
                        <?php foreach (['draft' => 'Draf', 'active' => 'Aktif', 'archived' => 'Diarsipkan'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= $document['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Kerahasiaan
                    <select name="confidentiality">
                        <option value="">Tidak ditentukan</option>
                        <?php foreach (['biasa' => 'Biasa', 'internal' => 'Internal', 'terbatas' => 'Terbatas', 'rahasia' => 'Rahasia'] as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= (($document['confidentiality'] ?? '') === $value) ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <details class="disclose">
                <summary>Info tambahan</summary>
                <div class="stack">
                    <label>
                        <span class="field-head"><span>Tahun arsip</span><?= $fieldBadge('archive_year') ?></span>
                        <input type="number" name="archive_year" value="<?= e((string) ($document['archive_year'] ?? '')) ?>">
                    </label>
                    <label>
                        <span class="field-head"><span>Bahasa</span><?= $fieldBadge('language') ?></span>
                        <input type="text" name="language" value="<?= e((string) ($document['language'] ?? '')) ?>">
                    </label>
                    <label>
                        <span class="field-head"><span>Ringkasan deskripsi</span><?= $fieldBadge('description') ?></span>
                        <textarea name="description" rows="3"><?= e((string) $document['description']) ?></textarea>
                    </label>
                </div>
            </details>
            <input type="hidden" name="visibility" value="<?= e($document['visibility']) ?>">
            <div class="form-actions">
                <button class="btn btn-primary" type="submit" data-loading-label="Menyimpan..."><?= icon('save') ?><span>Simpan perubahan</span></button>
                <a class="btn btn-ghost" href="<?= e(url('/documents/' . $document['id'])) ?>">Lihat dokumen</a>
            </div>
        </form>
        <details class="disclose" style="margin-top: 12px;">
            <summary>Tindakan lain</summary>
            <form method="post" action="<?= e(url('/documents/' . $document['id'] . '/reanalyze')) ?>" data-confirm="Analisis ulang dokumen ini? Perubahan manual tidak akan ditimpa.">
                <?= csrf_field() ?>
                <button class="btn btn-secondary" type="submit" data-loading-label="Memproses..."><?= icon('refresh-cw') ?><span>Analisis ulang</span></button>
            </form>
        </details>
        <?php if ($ai): ?>
            <details class="disclose">
                <summary>Ringkasan AI</summary>
                <p><?= e((string) $ai['summary']) ?></p>
            </details>
        <?php endif; ?>
    </aside>
</div>
<script src="<?= e(asset('vendor/pdfjs/pdf.min.js')) ?>"></script>
<script src="<?= e(asset('js/viewer.js')) ?>"></script>
