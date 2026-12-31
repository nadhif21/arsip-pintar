<?php
$current = $current ?? null;
$currentId = $current !== null ? (int) $current['id'] : 0;
$ancestors = $ancestors ?? [];
$children = $children ?? [];
$documents = $documents ?? [];
$folderTree = $folderTree ?? [];
$display = $display ?? 'details';
$q = (string) ($q ?? '');
$page = max(1, (int) ($page ?? 1));
$perPage = max(1, (int) ($perPage ?? 50));
$totalDocuments = (int) ($totalDocuments ?? 0);
$pageCount = max(1, (int) ceil($totalDocuments / $perPage));
$itemCount = count($children) + count($documents);
$queryBase = ['q' => $q, 'view' => $display];
$here = $currentId > 0 ? '/folders/' . $currentId : '/folders';
$canManage = can('folders.manage');
$canUpload = can('documents.upload');
$uploadUrl = '/documents/create?folder_id=' . $currentId;
?>
<div class="explorer" id="folder-explorer" data-up-url="<?= e($upUrl !== null ? url($upUrl) : '') ?>">
    <div class="explorer-toolbar">
        <?php if (!empty($upUrl)): ?>
            <a class="icon-btn" href="<?= e(url($upUrl)) ?>" aria-label="Naik satu tingkat" data-tooltip="Naik satu tingkat"><?= icon('arrow-up') ?></a>
        <?php else: ?>
            <button class="icon-btn" type="button" disabled aria-label="Sudah di tingkat teratas"><?= icon('arrow-up') ?></button>
        <?php endif; ?>
        <nav class="explorer-address" aria-label="Lokasi folder">
            <a href="<?= e(url('/folders')) ?>"><?= icon('folder') ?><span>Folder</span></a>
            <?php foreach ($ancestors as $folder): ?>
                <?= icon('chevron-right') ?>
                <a href="<?= e(url('/folders/' . $folder['id'])) ?>"><?= e($folder['name']) ?></a>
            <?php endforeach; ?>
        </nav>
        <form class="explorer-search" method="get" action="<?= e(url($here)) ?>">
            <input type="hidden" name="view" value="<?= e($display) ?>">
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari di folder ini" aria-label="Cari di folder ini">
            <button class="btn btn-secondary btn-sm" type="submit"><?= icon('search') ?><span>Cari</span></button>
        </form>
        <div class="view-toggle" role="group" aria-label="Tampilan folder">
            <a class="<?= $display === 'details' ? 'is-active' : '' ?>" href="<?= e(url($here . '?' . http_build_query(array_merge($queryBase, ['view' => 'details'])))) ?>">Detail</a>
            <a class="<?= $display === 'icons' ? 'is-active' : '' ?>" href="<?= e(url($here . '?' . http_build_query(array_merge($queryBase, ['view' => 'icons'])))) ?>">Ikon</a>
        </div>
        <?php if ($canManage): ?>
            <button class="btn btn-secondary" type="button" id="explorer-new-folder"><?= icon('plus') ?><span>Folder baru</span></button>
        <?php endif; ?>
        <?php if ($canUpload): ?>
            <a class="btn btn-primary" href="<?= e(url($uploadUrl)) ?>"><?= icon('upload') ?><span>Unggah dokumen</span></a>
        <?php endif; ?>
    </div>
    <?php if ($canManage): ?>
        <form class="explorer-create card" id="explorer-create" method="post" action="<?= e(url('/folders')) ?>" hidden>
            <?= csrf_field() ?>
            <?php if ($currentId > 0): ?>
                <input type="hidden" name="parent_id" value="<?= $currentId ?>">
            <?php endif; ?>
            <label>Nama folder <input type="text" name="name" required maxlength="191" placeholder="Folder baru"></label>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit" data-loading-label="Menyimpan..."><?= icon('plus') ?><span>Buat folder</span></button>
                <button class="btn btn-ghost" type="button" id="explorer-create-cancel">Batal</button>
            </div>
        </form>
    <?php endif; ?>
    <div class="explorer-body">
        <aside class="explorer-nav card">
            <a class="explorer-tree-root<?= $currentId === 0 ? ' is-active' : '' ?>" href="<?= e(url('/folders')) ?>">
                <?= icon('folder-open') ?>
                <span>Semua folder</span>
            </a>
            <?php
            $nodes = $folderTree;
            $depth = 0;
            $linkMode = 'explorer';
            \App\Core\View::include('folders/_tree', get_defined_vars());
            ?>
        </aside>
        <section class="explorer-main card">
            <?php if ($children === [] && $documents === []): ?>
                <div class="empty">
                    <?= icon('folder-open') ?>
                    <h3>Folder ini kosong</h3>
                    <p>Buat subfolder atau unggah dokumen ke lokasi ini.</p>
                </div>
            <?php elseif ($display === 'icons'): ?>
                <div class="explorer-icons">
                    <?php foreach ($children as $folder): ?>
                        <a class="explorer-icon-item" href="<?= e(url('/folders/' . $folder['id'])) ?>" data-explorer-item data-href="<?= e(url('/folders/' . $folder['id'])) ?>">
                            <span class="explorer-glyph is-folder"><?= icon('folder') ?></span>
                            <strong><?= e($folder['name']) ?></strong>
                            <small><?= e(format_number((int) $folder['child_count'] + (int) $folder['document_count'])) ?> item</small>
                        </a>
                    <?php endforeach; ?>
                    <?php foreach ($documents as $doc): ?>
                        <?php $action = document_list_action($doc); ?>
                        <a class="explorer-icon-item" href="<?= e($action['href']) ?>" data-explorer-item data-href="<?= e($action['href']) ?>">
                            <span class="explorer-glyph"><?= icon('file-text') ?></span>
                            <strong><?= e($doc['title']) ?></strong>
                            <small><?= e(file_type_label((string) ($doc['extension'] ?? ''))) ?> · <?= e(format_bytes((int) $doc['file_size'])) ?></small>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table explorer-table">
                        <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Jenis</th>
                            <th>Ukuran</th>
                            <th>Diubah</th>
                            <th class="col-actions"></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($children as $folder): ?>
                            <?php $folderUrl = url('/folders/' . $folder['id']); ?>
                            <tr class="explorer-row" data-explorer-item data-href="<?= e($folderUrl) ?>">
                                <td>
                                    <a class="explorer-name" href="<?= e($folderUrl) ?>">
                                        <span class="explorer-glyph is-folder"><?= icon('folder') ?></span>
                                        <span><?= e($folder['name']) ?></span>
                                    </a>
                                </td>
                                <td>Folder berkas</td>
                                <td><?= e(format_number((int) $folder['child_count'] + (int) $folder['document_count'])) ?> item</td>
                                <td><?= e(format_date((string) ($folder['updated_at'] ?? ''))) ?></td>
                                <td class="col-actions">
                                    <?php if ($canManage && ($folder['path'] ?? '') !== '/'): ?>
                                        <details class="action-menu">
                                            <summary class="btn btn-ghost btn-sm" aria-label="Tindakan folder"><?= icon('more-horizontal') ?></summary>
                                            <div class="action-menu-panel">
                                                <form method="post" action="<?= e(url('/folders/' . $folder['id'] . '/rename')) ?>" class="inline-form">
                                                    <?= csrf_field() ?>
                                                    <input type="text" name="name" value="<?= e($folder['name']) ?>" required>
                                                    <button class="btn btn-secondary btn-sm" type="submit" data-loading-label="Menyimpan...">Ganti nama</button>
                                                </form>
                                                <form method="post" action="<?= e(url('/folders/' . $folder['id'] . '/delete')) ?>" data-confirm="Hapus folder ini? Dokumen tidak akan terhapus otomatis.">
                                                    <?= csrf_field() ?>
                                                    <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash-2') ?><span>Hapus</span></button>
                                                </form>
                                            </div>
                                        </details>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php foreach ($documents as $doc): ?>
                            <?php $action = document_list_action($doc); ?>
                            <tr class="explorer-row" data-explorer-item data-href="<?= e($action['href']) ?>">
                                <td>
                                    <a class="explorer-name" href="<?= e($action['href']) ?>">
                                        <span class="explorer-glyph"><?= icon('file-text') ?></span>
                                        <span>
                                            <?= e($doc['title']) ?>
                                            <small class="mono"><?= e($doc['document_number']) ?></small>
                                        </span>
                                    </a>
                                </td>
                                <td><?= e(file_type_label((string) ($doc['extension'] ?? ''))) ?></td>
                                <td class="mono"><?= e(format_bytes((int) $doc['file_size'])) ?></td>
                                <td><?= e(format_date((string) ($doc['updated_at'] ?? ''))) ?></td>
                                <td class="col-actions">
                                    <a class="btn btn-outline btn-sm" href="<?= e($action['href']) ?>"><?= icon('eye') ?><span><?= e($action['label']) ?></span></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <?php if ($pageCount > 1): ?>
                <nav class="pagination" aria-label="Halaman dokumen">
                    <?php for ($i = 1; $i <= $pageCount; $i++): ?>
                        <a class="btn btn-outline btn-sm<?= $i === $page ? ' is-current' : '' ?>" href="<?= e(url($here . '?' . http_build_query(array_merge($queryBase, ['page' => $i])))) ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
            <p class="explorer-status"><?= e(format_number($itemCount)) ?> item<?= $q !== '' ? ' untuk “' . e($q) . '”' : '' ?></p>
        </section>
    </div>
</div>
