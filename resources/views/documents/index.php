<?php
$queryBase = [
    'view' => $viewMode,
    'q' => $filters['q'] ?? '',
    'category_id' => $filters['category_id'] ?? '',
    'folder_id' => $filters['folder_id'] ?? '',
    'display' => $display,
];
$pageCount = max(1, (int) ceil(($total ?? 0) / max(1, $perPage ?? 20)));
$currentPage = max(1, (int) ($page ?? 1));
?>
<div class="page-header">
    <div>
        <h1>Dokumen</h1>
        <p class="muted"><?= e(format_number((int) ($total ?? 0))) ?> dokumen sesuai filter.</p>
    </div>
    <?php if (can('documents.upload')): ?>
        <a class="btn btn-primary" href="<?= e(url('/documents/create')) ?>"><?= icon('upload') ?><span>Unggah dokumen</span></a>
    <?php endif; ?>
</div>
<div class="docs-workspace">
    <aside class="folder-tree card">
        <div>
            <h2>Folder</h2>
            <div class="nav-stack">
                <a href="<?= e(url('/documents')) ?>" class="<?= empty($filters['folder_id']) ? 'is-active' : '' ?>">Semua dokumen</a>
                <a href="<?= e(url('/folders')) ?>">Jelajahi folder</a>
                <?php
                $nodes = $folderTree ?? [];
                $currentId = (int) ($filters['folder_id'] ?? 0);
                $depth = 0;
                $linkMode = 'documents';
                \App\Core\View::include('folders/_tree', get_defined_vars());
                ?>
            </div>
        </div>
        <div>
            <h2>Tampilan</h2>
            <div class="nav-stack">
                <?php foreach (['all' => 'Semua', 'mine' => 'Dokumen saya', 'recent' => 'Terbaru', 'favorites' => 'Favorit', 'archived' => 'Diarsipkan', 'trash' => 'Sampah'] as $key => $label): ?>
                    <a href="<?= e(url('/documents?view=' . $key)) ?>" class="<?= $viewMode === $key ? 'is-active' : '' ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    </aside>
    <section>
        <form class="filter-bar" method="get" action="<?= e(url('/documents')) ?>">
            <input type="hidden" name="view" value="<?= e($viewMode) ?>">
            <input type="hidden" name="display" value="<?= e($display) ?>">
            <?php if (!empty($filters['folder_id'])): ?>
                <input type="hidden" name="folder_id" value="<?= e((string) $filters['folder_id']) ?>">
            <?php endif; ?>
            <input type="search" name="q" value="<?= e((string) ($filters['q'] ?? '')) ?>" placeholder="Cari judul, nomor, atau nama berkas">
            <select name="category_id">
                <option value="">Semua kategori</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>" <?= ((string) ($filters['category_id'] ?? '') === (string) $category['id']) ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-secondary" type="submit"><?= icon('search') ?><span>Cari dokumen</span></button>
            <div class="view-toggle" role="group" aria-label="Tampilan dokumen">
                <a class="<?= $display === 'list' ? 'is-active' : '' ?>" href="<?= e(url('/documents?' . http_build_query(array_merge($queryBase, ['display' => 'list'])))) ?>">Daftar</a>
                <a class="<?= $display === 'grid' ? 'is-active' : '' ?>" href="<?= e(url('/documents?' . http_build_query(array_merge($queryBase, ['display' => 'grid'])))) ?>">Kartu</a>
            </div>
        </form>
        <form method="post" action="<?= e(url('/documents/bulk')) ?>" id="bulk-form" data-confirm="Jalankan aksi massal pada dokumen yang dipilih?">
            <?= csrf_field() ?>
            <div class="bulk-bar" id="bulk-bar" hidden>
                <strong id="bulk-count">0 dipilih</strong>
                <select name="action">
                    <option value="archive">Arsipkan</option>
                    <option value="trash">Pindah ke sampah</option>
                    <option value="move">Pindah folder</option>
                </select>
                <select name="folder_id">
                    <option value="">Folder tujuan</option>
                    <?php foreach ($folders as $folder): ?>
                        <option value="<?= (int) $folder['id'] ?>"><?= e($folder['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-primary" type="submit" data-loading-label="Menerapkan...">Terapkan</button>
            </div>
            <?php if ($documents === []): ?>
                <div class="empty card">
                    <?= icon('folder-open') ?>
                    <h3>Belum ada dokumen</h3>
                    <p>Unggah dokumen pertama untuk mulai mengelola arsip.</p>
                </div>
            <?php elseif ($display === 'list'): ?>
                <div class="table-wrap">
                    <table class="table docs-table">
                        <thead>
                        <tr>
                            <th class="col-check"><input type="checkbox" id="select-all" aria-label="Pilih semua"></th>
                            <th>Dokumen</th>
                            <th>Kategori</th>
                            <th>Status</th>
                            <th>Ukuran</th>
                            <th class="col-actions"></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($documents as $doc): ?>
                            <?php
                            $needsReview = (int) ($doc['needs_review'] ?? 0) === 1;
                            $action = document_list_action($doc);
                            ?>
                            <tr>
                                <td><input type="checkbox" name="ids[]" value="<?= (int) $doc['id'] ?>" data-select-item aria-label="Pilih <?= e($doc['title']) ?>"></td>
                                <td>
                                    <a class="doc-title" href="<?= e(url('/documents/' . $doc['id'])) ?>"><?= e($doc['title']) ?></a>
                                    <span class="doc-sub"><span class="file-type"><?= e(file_type_label((string) ($doc['extension'] ?? ''))) ?></span> · <span class="mono"><?= e($doc['document_number']) ?></span><?php if (!empty($doc['folder_name'])): ?> · <?= e($doc['folder_name']) ?><?php endif; ?></span>
                                </td>
                                <td><?= e($doc['category_name'] ?? '—') ?></td>
                                <td><?= status_badge($needsReview && ($doc['processing_status'] ?? '') === 'completed' ? 'needs_review' : (string) ($doc['processing_status'] ?? $doc['status'])) ?></td>
                                <td class="mono"><?= e(format_bytes((int) $doc['file_size'])) ?></td>
                                <td class="col-actions">
                                    <?php $actionIcon = $action['label'] === 'Tinjau hasil' ? 'clipboard-check' : ($action['label'] === 'Lihat proses' ? 'refresh-cw' : 'eye'); ?>
                                    <a class="btn btn-sm<?= !empty($action['primary']) ? ' btn-primary' : ' btn-outline' ?>" href="<?= e($action['href']) ?>"><?= icon($actionIcon) ?><span><?= e($action['label']) ?></span></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="doc-grid">
                    <?php foreach ($documents as $doc): ?>
                        <?php
                        $needsReview = (int) ($doc['needs_review'] ?? 0) === 1;
                        $action = document_list_action($doc);
                        ?>
                        <article class="card doc-card card-interactive">
                            <div class="doc-card-top">
                                <span class="file-type"><?= e(file_type_label((string) ($doc['extension'] ?? ''))) ?></span>
                                <?= status_badge($needsReview && ($doc['processing_status'] ?? '') === 'completed' ? 'needs_review' : (string) ($doc['processing_status'] ?? $doc['status'])) ?>
                            </div>
                            <label class="check"><input type="checkbox" name="ids[]" value="<?= (int) $doc['id'] ?>" data-select-item> Pilih</label>
                            <h3><a href="<?= e(url('/documents/' . $doc['id'])) ?>"><?= e($doc['title']) ?></a></h3>
                            <p class="muted mono"><?= e($doc['document_number']) ?></p>
                            <p class="muted"><?= e(($doc['category_name'] ?? 'Tanpa kategori') . ' · ' . format_bytes((int) $doc['file_size'])) ?></p>
                            <footer>
                                <?php $actionIcon = $action['label'] === 'Tinjau hasil' ? 'clipboard-check' : ($action['label'] === 'Lihat proses' ? 'refresh-cw' : 'eye'); ?>
                                <a class="btn<?= !empty($action['primary']) ? ' btn-primary' : ' btn-outline' ?>" href="<?= e($action['href']) ?>"><?= icon($actionIcon) ?><span><?= e($action['label']) ?></span></a>
                            </footer>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </form>
        <?php if ($pageCount > 1): ?>
            <nav class="pagination" aria-label="Halaman dokumen">
                <?php for ($i = 1; $i <= $pageCount; $i++): ?>
                    <a class="btn btn-outline btn-sm<?= $i === $currentPage ? ' is-current' : '' ?>" href="<?= e(url('/documents?' . http_build_query(array_merge($queryBase, ['page' => $i])))) ?>"><?= $i ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
