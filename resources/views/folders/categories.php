<div class="page-header">
    <div>
        <h1>Kategori</h1>
        <p class="muted">Tandai dokumen agar lebih mudah disaring dan dilaporkan.</p>
    </div>
</div>
<?php if (can('categories.manage')): ?>
<section class="card">
    <details class="disclose">
        <summary>Tambah kategori</summary>
        <form class="form-grid" method="post" action="<?= e(url('/categories')) ?>">
            <?= csrf_field() ?>
            <label>Nama kategori <input type="text" name="name" required></label>
            <label>Induk
                <select name="parent_id">
                    <option value="">Tanpa induk</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Warna <input type="color" name="color" value="#1D4ED8"></label>
            <label>Ikon <input type="text" name="icon" value="label"></label>
            <label>Deskripsi <input type="text" name="description"></label>
            <div class="form-actions"><button class="btn btn-primary" type="submit" data-loading-label="Menyimpan..."><?= icon('save') ?><span>Simpan kategori</span></button></div>
        </form>
    </details>
</section>
<?php endif; ?>
<?php if ($categories === []): ?>
    <div class="empty card"><?= icon('tag') ?><p>Belum ada kategori.</p></div>
<?php else: ?>
    <div class="table-wrap">
        <table class="table categories-table">
            <thead><tr><th>Kategori</th><th>Induk</th><th>Dokumen</th><th class="col-actions"></th></tr></thead>
            <tbody>
            <?php foreach ($categories as $category): ?>
                <tr>
                    <td>
                        <span class="swatch" style="background:<?= e($category['color'] ?? '#1D4ED8') ?>"></span>
                        <strong><?= e($category['name']) ?></strong>
                    </td>
                    <td><?= e($category['parent_name'] ?? 'Tanpa induk') ?></td>
                    <td><?= e(format_number((int) $category['document_count'])) ?></td>
                    <td class="col-actions">
                        <a class="btn btn-outline btn-sm" href="<?= e(url('/documents?category_id=' . $category['id'])) ?>"><?= icon('eye') ?><span>Lihat dokumen</span></a>
                        <?php if (can('categories.manage')): ?>
                            <form method="post" action="<?= e(url('/categories/' . $category['id'] . '/delete')) ?>" data-confirm="Hapus kategori ini?" class="inline-form">
                                <?= csrf_field() ?>
                                <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash-2') ?><span>Hapus</span></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
