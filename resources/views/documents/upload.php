<?php $maxSizeMb = (int) ($maxSizeMb ?? config('upload.max_size_mb', 20)); ?>
<div class="page-header">
    <div>
        <h1>Unggah dokumen</h1>
        <p class="muted">Seret berkas atau pilih dari komputer. Sistem akan memeriksa, membaca, lalu menyiapkan info untuk diperiksa.</p>
    </div>
</div>
<form class="card stack" method="post" action="<?= e(url('/documents')) ?>" enctype="multipart/form-data" id="upload-form" data-no-loading>
    <?= csrf_field() ?>
    <div class="dropzone" id="dropzone">
        <?= icon('upload') ?>
        <p><strong>Seret berkas ke sini</strong></p>
        <p class="muted">atau pilih dari komputer. Anda dapat mengunggah beberapa berkas sekaligus.</p>
        <button class="btn btn-secondary" type="button" id="pick-file"><?= icon('folder-open') ?><span>Pilih berkas</span></button>
        <div class="format-pills">
            <span>PDF</span><span>DOCX</span><span>XLSX</span><span>JPG</span><span>PNG</span><span>TIFF</span><span>Maks <?= $maxSizeMb ?> MB</span>
        </div>
        <input type="file" name="files[]" id="file-input" multiple required hidden>
    </div>
    <div id="upload-queue" class="upload-file-list"></div>
    <div id="upload-progress-wrap" hidden>
        <p id="upload-progress" class="muted">Mengunggah… Jangan tutup halaman sampai berkas tersimpan.</p>
        <p class="muted"><a href="<?= e(url('/processing')) ?>">Lihat daftar pemrosesan</a> jika koneksi terputus.</p>
        <div class="progress-track"><div class="progress-fill" id="upload-progress-fill"></div></div>
    </div>
    <details class="disclose">
        <summary>Info tambahan (opsional)</summary>
        <div class="form-grid">
            <label>Judul <input type="text" name="title"></label>
            <label>Nomor dokumen <input type="text" name="document_number" placeholder="Otomatis jika dikosongkan"></label>
            <label>Tanggal dokumen <input type="date" name="document_date"></label>
            <label>Folder
                <select name="folder_id">
                    <option value="">Tanpa folder</option>
                    <?php foreach ($folders as $folder): ?>
                        <option value="<?= (int) $folder['id'] ?>" <?= ((int) ($selectedFolderId ?? 0) === (int) $folder['id']) ? 'selected' : '' ?>><?= e($folder['path'] . ' · ' . $folder['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Kategori
                <select name="category_id">
                    <option value="">Tanpa kategori</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Visibilitas
                <select name="visibility">
                    <option value="internal">Internal</option>
                    <option value="department">Departemen</option>
                    <option value="private">Privat</option>
                </select>
            </label>
            <label>Tag <input type="text" name="tags" placeholder="pisahkan dengan koma"></label>
            <label>Deskripsi <textarea name="description" rows="3"></textarea></label>
        </div>
    </details>
    <div class="form-actions">
        <button class="btn btn-primary" type="submit" data-loading-label="Mengunggah..."><?= icon('upload') ?><span>Unggah dokumen</span></button>
    </div>
</form>
