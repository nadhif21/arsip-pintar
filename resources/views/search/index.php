<div class="page-header">
    <div>
        <h1>Pencarian pintar</h1>
        <p class="muted">Cari judul, nomor, isi dokumen, atau makna yang dekat dengan kata kunci.</p>
    </div>
</div>
<form class="card search-hero" method="get" action="<?= e(url('/search')) ?>">
    <div class="search-row">
        <input type="search" name="q" value="<?= e($query) ?>" placeholder="Kata kunci, nomor, atau isi dokumen" required>
        <select name="mode" aria-label="Mode pencarian">
            <option value="keyword" <?= $mode === 'keyword' ? 'selected' : '' ?>>Kata kunci</option>
            <option value="semantic" <?= $mode === 'semantic' ? 'selected' : '' ?>>Makna dekat</option>
        </select>
        <button class="btn btn-primary" type="submit" data-loading-label="Mencari..."><?= icon('search') ?><span>Cari dokumen</span></button>
    </div>
    <?php
    $hasFilters = false;
    foreach (['category_id', 'folder_id', 'owner_id', 'date_from', 'date_to', 'document_type', 'archive_year', 'issuer', 'tag', 'status', 'confidentiality'] as $key) {
        if (!empty($filters[$key])) {
            $hasFilters = true;
            break;
        }
    }
    ?>
    <details class="disclose" <?= $hasFilters ? 'open' : '' ?>>
        <summary>Saringan</summary>
        <div class="filter-grid">
            <label>Kategori
                <select name="category_id">
                    <option value="">Semua kategori</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>" <?= ((string) ($filters['category_id'] ?? '') === (string) $category['id']) ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Folder
                <select name="folder_id">
                    <option value="">Semua folder</option>
                    <?php foreach ($folders as $folder): ?>
                        <option value="<?= (int) $folder['id'] ?>" <?= ((string) ($filters['folder_id'] ?? '') === (string) $folder['id']) ? 'selected' : '' ?>><?= e($folder['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Pemilik
                <select name="owner_id">
                    <option value="">Semua pemilik</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= (int) $user['id'] ?>" <?= ((string) ($filters['owner_id'] ?? '') === (string) $user['id']) ? 'selected' : '' ?>><?= e($user['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Dari tanggal <input type="date" name="date_from" value="<?= e((string) ($filters['date_from'] ?? '')) ?>"></label>
            <label>Sampai tanggal <input type="date" name="date_to" value="<?= e((string) ($filters['date_to'] ?? '')) ?>"></label>
            <label>Jenis dokumen <input type="text" name="document_type" value="<?= e((string) ($filters['document_type'] ?? '')) ?>"></label>
            <label>Tahun <input type="number" name="archive_year" value="<?= e((string) ($filters['archive_year'] ?? '')) ?>"></label>
            <label>Instansi <input type="text" name="issuer" value="<?= e((string) ($filters['issuer'] ?? '')) ?>"></label>
            <label>Tag <input type="text" name="tag" value="<?= e((string) ($filters['tag'] ?? '')) ?>"></label>
            <label>Status
                <select name="status">
                    <option value="">Semua status</option>
                    <?php foreach (['draft' => 'Draf', 'active' => 'Aktif', 'archived' => 'Diarsipkan'] as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= (($filters['status'] ?? '') === $value) ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Kerahasiaan
                <select name="confidentiality">
                    <option value="">Semua kerahasiaan</option>
                    <?php foreach (['biasa' => 'Biasa', 'internal' => 'Internal', 'terbatas' => 'Terbatas', 'rahasia' => 'Rahasia'] as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= (($filters['confidentiality'] ?? '') === $value) ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Urutan
                <select name="sort">
                    <option value="updated" <?= ($filters['sort'] ?? '') === 'updated' ? 'selected' : '' ?>>Terbaru</option>
                    <option value="title" <?= ($filters['sort'] ?? '') === 'title' ? 'selected' : '' ?>>Judul</option>
                    <option value="date" <?= ($filters['sort'] ?? '') === 'date' ? 'selected' : '' ?>>Tanggal dokumen</option>
                </select>
            </label>
        </div>
    </details>
</form>
<?php if ($query !== ''): ?>
    <form class="filter-bar" method="post" action="<?= e(url('/search/save')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="q" value="<?= e($query) ?>">
        <input type="text" name="name" placeholder="Nama pencarian tersimpan" required>
        <button class="btn btn-secondary" type="submit" data-loading-label="Menyimpan..."><?= icon('save') ?><span>Simpan pencarian</span></button>
    </form>
<?php endif; ?>
<section class="two-col">
    <article class="card">
        <div class="section-head"><h2>Hasil</h2></div>
        <?php if ($query === ''): ?>
            <div class="empty"><?= icon('file-search') ?><p>Masukkan kata kunci untuk mencari arsip.</p></div>
        <?php elseif ($results === []): ?>
            <div class="empty"><?= icon('search') ?><p>Tidak ada hasil untuk “<?= e($query) ?>”.</p></div>
        <?php else: ?>
            <div class="result-list">
                <?php foreach ($results as $row): ?>
                    <?php $snippet = mb_substr((string) ($row['snippet'] ?? $row['body'] ?? $row['description'] ?? ''), 0, 220); ?>
                    <article class="result-item">
                        <p class="mono muted"><?= e($row['document_number'] ?? '') ?><?php if (!empty($row['page_number'])): ?> · Hal. <?= (int) $row['page_number'] ?><?php endif; ?></p>
                        <h3><a href="<?= e(url('/documents/' . ($row['id'] ?? $row['document_id']) . (!empty($row['page_number']) ? '?page=' . (int) $row['page_number'] : ''))) ?>"><?= highlight_text((string) ($row['title'] ?? ''), $query) ?></a></h3>
                        <?php if ($snippet !== ''): ?>
                            <p><?= highlight_text($snippet, $query) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>
    <article class="card">
        <div class="section-head"><h2>Riwayat</h2></div>
        <?php if ($history === []): ?>
            <p class="muted">Belum ada riwayat pencarian.</p>
        <?php else: ?>
            <ul class="plain-list">
                <?php foreach ($history as $item): ?>
                    <li><a href="<?= e(url('/search?q=' . urlencode((string) $item['query']))) ?>"><?= e($item['query']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <div class="section-head" style="margin-top: 16px;"><h2>Tersimpan</h2></div>
        <?php if ($saved === []): ?>
            <p class="muted">Belum ada pencarian tersimpan.</p>
        <?php else: ?>
            <ul class="plain-list">
                <?php foreach ($saved as $item): ?>
                    <li><a href="<?= e(url('/search?q=' . urlencode((string) $item['query']))) ?>"><?= e($item['name']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
</section>
