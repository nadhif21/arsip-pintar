<?php
$canUpdate = !empty($canUpdate);
$editing = !empty($editing);
$folderName = '—';
foreach ($folders as $folder) {
    if ((int) $folder['id'] === (int) ($document['folder_id'] ?? 0)) {
        $folderName = (string) $folder['name'];
        break;
    }
}
$categoryName = 'Tanpa kategori';
foreach ($categories as $category) {
    if ((int) $category['id'] === (int) ($document['category_id'] ?? 0)) {
        $categoryName = (string) $category['name'];
        break;
    }
}
$tagText = implode(', ', array_column($tags, 'name'));
$ui = $ui ?? [];
$needsReview = (($ui['condition'] ?? '') === 'review') || (int) ($document['needs_review'] ?? 0) === 1;
$note = (string) ($ui['message'] ?? $document['processing_message'] ?? '');
$docStatus = (string) ($document['status'] ?? '');
$empty = static function (?string $value): string {
    $value = trim((string) $value);

    return $value === '' ? '—' : $value;
};
?>
<div class="page-header">
    <div>
        <h1><?= e($document['title']) ?></h1>
        <p class="muted"><span class="file-type"><?= e(file_type_label((string) $document['extension'])) ?></span> · <span class="mono"><?= e($document['document_number']) ?></span> · <?= e($document['original_filename']) ?></p>
    </div>
    <div class="page-actions">
        <?= status_badge((string) ($ui['status_key'] ?? ($document['processing_status'] ?? $document['status'])), (string) ($ui['status_label'] ?? '')) ?>
        <?php if (($ui['condition'] ?? '') === 'review'): ?>
            <a class="btn btn-primary" href="<?= e(url('/documents/' . $document['id'] . '/review')) ?>"><?= icon('clipboard-check') ?><span>Tinjau hasil</span></a>
        <?php elseif (in_array(($ui['condition'] ?? ''), ['waiting', 'processing', 'reprocess'], true)): ?>
            <a class="btn btn-primary" href="<?= e(url('/documents/' . $document['id'] . '/processing')) ?>"><?= icon(($ui['condition'] ?? '') === 'reprocess' ? 'refresh-cw' : 'eye') ?><span><?= ($ui['condition'] ?? '') === 'reprocess' ? 'Proses ulang' : 'Lihat proses' ?></span></a>
        <?php endif; ?>
    </div>
</div>
<div class="viewer-shell">
    <?php \App\Core\View::include('documents/_viewer', get_defined_vars()); ?>
    <aside class="inspector card">
        <div class="section-head">
            <h2>Informasi</h2>
            <?php if ($canUpdate && !$editing): ?>
                <a class="btn btn-ghost btn-sm" href="<?= e(url('/documents/' . $document['id'] . '?edit=1')) ?>"><?= icon('pencil') ?><span>Edit metadata</span></a>
            <?php endif; ?>
        </div>
        <dl class="meta-list">
            <div><dt>Status arsip</dt><dd><?= status_badge((string) $document['status']) ?></dd></div>
            <div><dt>Pemrosesan</dt><dd>OCR <?= status_badge((string) $document['ocr_status']) ?> · AI <?= status_badge((string) $document['ai_status']) ?></dd></div>
            <?php if ($note !== ''): ?>
                <div><dt>Catatan</dt><dd class="muted"><?= e($note) ?></dd></div>
            <?php endif; ?>
        </dl>
        <?php if ($editing): ?>
            <form method="post" action="<?= e(url('/documents/' . $document['id'])) ?>" class="stack">
                <?= csrf_field() ?>
                <label>Judul <input type="text" name="title" value="<?= e($document['title']) ?>"></label>
                <label>Nomor <input class="mono" type="text" name="document_number" value="<?= e($document['document_number']) ?>"></label>
                <label>Deskripsi <textarea name="description" rows="3"><?= e((string) $document['description']) ?></textarea></label>
                <label>Tanggal <input type="date" name="document_date" value="<?= e((string) $document['document_date']) ?>"></label>
                <div class="form-grid">
                    <label>Folder
                        <select name="folder_id">
                            <?php foreach ($folders as $folder): ?>
                                <option value="<?= (int) $folder['id'] ?>" <?= ((int) $document['folder_id'] === (int) $folder['id']) ? 'selected' : '' ?>><?= e($folder['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Kategori
                        <select name="category_id">
                            <option value="">Tanpa kategori</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= (int) $category['id'] ?>" <?= ((int) $document['category_id'] === (int) $category['id']) ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <label>Tag <input type="text" name="tags" value="<?= e($tagText) ?>"></label>
                <input type="hidden" name="visibility" value="<?= e($document['visibility']) ?>">
                <div class="form-actions">
                    <button class="btn btn-primary" type="submit" data-loading-label="Menyimpan..."><?= icon('save') ?><span>Simpan perubahan</span></button>
                    <a class="btn btn-ghost" href="<?= e(url('/documents/' . $document['id'])) ?>">Batal</a>
                </div>
            </form>
        <?php else: ?>
            <dl class="meta-list">
                <div><dt>Judul</dt><dd><?= e($empty((string) $document['title'])) ?></dd></div>
                <div><dt>Nomor</dt><dd class="mono"><?= e($empty((string) $document['document_number'])) ?></dd></div>
                <div><dt>Deskripsi</dt><dd><?= e($empty((string) $document['description'])) ?></dd></div>
                <div><dt>Tanggal</dt><dd><?= e(format_date($document['document_date'] ?? null)) ?></dd></div>
                <div><dt>Folder</dt><dd><?= e($folderName) ?></dd></div>
                <div><dt>Kategori</dt><dd><?= e($categoryName) ?></dd></div>
                <div><dt>Tag</dt><dd><?= e($empty($tagText)) ?></dd></div>
            </dl>
        <?php endif; ?>
        <details class="action-menu">
            <summary class="btn btn-ghost" aria-label="Tindakan lain"><?= icon('more-horizontal') ?><span>Tindakan lain</span></summary>
            <div class="action-menu-panel">
                <?php
                $menuActions = ['favorite' => 'Favorit', 'copy' => 'Salin dokumen'];
                if ($docStatus === 'trash') {
                    $menuActions['restore'] = 'Pulihkan dokumen';
                } else {
                    $menuActions['archive'] = 'Arsipkan';
                    $menuActions['trash'] = 'Hapus dokumen';
                }
                if (in_array(($ui['condition'] ?? ''), ['done', 'review'], true)) {
                    $menuActions['ocr'] = 'Pindai ulang';
                    $menuActions['ai'] = 'Analisis ulang';
                }
                ?>
                <?php foreach ($menuActions as $action => $label): ?>
                    <form method="post" action="<?= e(url('/documents/' . $document['id'] . '/action')) ?>" <?= in_array($action, ['trash', 'archive'], true) ? 'data-confirm="' . ($action === 'trash' ? 'Hapus dokumen ini ke sampah?' : 'Arsipkan dokumen ini?') . '"' : '' ?>>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= e($action) ?>">
                        <button class="btn btn-sm<?= $action === 'trash' ? ' btn-danger' : ' btn-ghost' ?>" type="submit"><?php if ($action === 'trash'): ?><?= icon('trash-2') ?><?php endif; ?><span><?= e($label) ?></span></button>
                    </form>
                <?php endforeach; ?>
                <a class="btn btn-ghost btn-sm" href="<?= e(url('/documents/' . $document['id'] . '/versions')) ?>"><?= icon('history') ?><span>Riwayat versi</span></a>
            </div>
        </details>
        <?php if ($ocr): ?>
            <details class="disclose">
                <summary>Hasil pindaian</summary>
                <pre class="ocr-box"><?= e((string) ($ocr['corrected_text'] ?: $ocr['raw_text'])) ?></pre>
            </details>
        <?php endif; ?>
        <?php if (!empty($pages)): ?>
            <details class="disclose" <?= ((int) ($pageNumber ?? 1) > 1) ? 'open' : '' ?>>
                <summary>Teks per halaman</summary>
                <?php foreach ($pages as $page): ?>
                    <p class="mono" id="page-<?= (int) $page['page_number'] ?>">Halaman <?= (int) $page['page_number'] ?></p>
                    <pre class="ocr-box<?= ((int) ($pageNumber ?? 1) === (int) $page['page_number']) ? ' is-cited' : '' ?>"><?= e((string) $page['text']) ?></pre>
                <?php endforeach; ?>
            </details>
        <?php endif; ?>
        <?php if ($ai): ?>
            <details class="disclose" open>
                <summary>Analisis AI</summary>
                <p class="badge badge-ai">Dibuat AI</p>
                <p><?= e((string) $ai['summary']) ?></p>
            </details>
        <?php endif; ?>
    </aside>
</div>
<script src="<?= e(asset('vendor/pdfjs/pdf.min.js')) ?>"></script>
<script src="<?= e(asset('js/viewer.js')) ?>"></script>
