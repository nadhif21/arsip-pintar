<?php
$preview = $preview ?? [];
$ext = strtolower((string) ($document['extension'] ?? ''));
$kind = (string) ($preview['kind'] ?? 'fallback');
$pages = max(1, (int) ($preview['pages'] ?? ($document['page_count'] ?? 1)));
$pageNumber = max(1, (int) ($pageNumber ?? 1));
$previewUrl = url('/documents/' . $document['id'] . '/preview');
$missing = !empty($preview['missing']);
$compact = !empty($compact);
?>
<section class="viewer-canvas card<?= $compact ? ' is-compact' : '' ?>">
    <div class="viewer-meta">
        <div>
            <strong><?= e((string) $document['title']) ?></strong>
            <p class="muted"><span class="file-type"><?= e(file_type_label($ext)) ?></span> · <?= e((string) $document['original_filename']) ?> · <?= e((string) ($preview['pages'] ?? 1)) ?> halaman</p>
        </div>
        <span class="badge"><?= e((string) ($preview['label'] ?? strtoupper($ext))) ?></span>
    </div>
    <div class="viewer-toolbar">
        <?php if (in_array($kind, ['pdf', 'image', 'tiff', 'svg', 'model'], true)): ?>
            <button class="icon-btn" type="button" data-zoom="in" aria-label="Perbesar" data-tooltip="Perbesar"><?= icon('zoom-in') ?></button>
            <button class="icon-btn" type="button" data-zoom="out" aria-label="Perkecil" data-tooltip="Perkecil"><?= icon('zoom-out') ?></button>
            <button class="btn btn-ghost btn-sm" type="button" data-fit="width">Fit lebar</button>
            <button class="btn btn-ghost btn-sm" type="button" data-fit="page">Fit halaman</button>
        <?php endif; ?>
        <?php if (in_array($kind, ['image', 'tiff', 'svg'], true)): ?>
            <button class="icon-btn" type="button" data-rotate aria-label="Putar" data-tooltip="Putar"><?= icon('rotate-cw') ?></button>
        <?php endif; ?>
        <?php if (in_array($kind, ['pdf', 'tiff'], true) || $pages > 1): ?>
            <button class="icon-btn" type="button" id="viewer-prev" aria-label="Sebelumnya" data-tooltip="Sebelumnya"><?= icon('chevron-left') ?></button>
            <span id="viewer-page" class="mono"><?= $pageNumber ?> / <?= $pages ?></span>
            <button class="icon-btn" type="button" id="viewer-next" aria-label="Berikutnya" data-tooltip="Berikutnya"><?= icon('chevron-right') ?></button>
        <?php endif; ?>
        <?php if ($kind === 'pdf'): ?>
            <label class="viewer-search">Cari <input type="search" id="pdf-search" placeholder="Teks di PDF"></label>
        <?php endif; ?>
        <button class="icon-btn" type="button" data-fullscreen aria-label="Layar penuh" data-tooltip="Layar penuh"><?= icon('maximize-2') ?></button>
        <?php if (can('documents.download')): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(url('/documents/' . $document['id'] . '/download')) ?>"><?= icon('download') ?><span>Unduh dokumen</span></a>
        <?php endif; ?>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('/ai/chat?document_id=' . $document['id'])) ?>"><?= icon('sparkles') ?><span>Tanya Arsip Pintar AI</span></a>
        <?php if (in_array($ext, ['dxf', 'geojson', 'kml', 'ifc', 'shp', 'stl', 'obj', 'gltf', 'glb', 'svg'], true)): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/technical/' . $document['id'])) ?>">Dokumen teknis</a>
        <?php endif; ?>
    </div>
    <?php if (!empty($preview['limitation'])): ?>
        <p class="preview-limit muted"><?= e((string) $preview['limitation']) ?></p>
    <?php endif; ?>
    <div class="preview-stage" id="preview-stage"
         data-ext="<?= e($ext) ?>"
         data-kind="<?= e($kind) ?>"
         data-src="<?= e($previewUrl) ?>"
         data-pages="<?= (int) $pages ?>"
         data-page="<?= (int) $pageNumber ?>">
        <?php if ($missing): ?>
            <div class="empty">
                <?= icon('circle-alert') ?>
                <h3>Berkas tidak ditemukan</h3>
                <p>Record dokumen ada, tetapi berkas asli tidak tersedia di penyimpanan privat.</p>
            </div>
        <?php elseif ($kind === 'pdf'): ?>
            <canvas id="pdf-canvas"></canvas>
            <p class="muted" id="preview-error" hidden>PDF tidak dapat ditampilkan. Unduh berkas asli.</p>
        <?php elseif (in_array($kind, ['image', 'svg'], true)): ?>
            <img id="image-preview" src="<?= e($previewUrl) ?>" alt="<?= e((string) $document['title']) ?>">
        <?php elseif ($kind === 'tiff'): ?>
            <img id="image-preview" src="<?= e($previewUrl . '?page=' . $pageNumber) ?>" alt="<?= e((string) $document['title']) ?>">
        <?php elseif (in_array($kind, ['text', 'csv', 'office', 'gis', 'cad', 'fallback'], true)): ?>
            <iframe class="text-preview" src="<?= e($previewUrl) ?>" title="Pratinjau dokumen"></iframe>
        <?php elseif ($kind === 'model'): ?>
            <canvas id="model-canvas" width="720" height="420"></canvas>
            <p class="muted" id="preview-error" hidden>Model tidak dapat digambar. Unduh berkas asli.</p>
        <?php else: ?>
            <div class="empty">
                <?= icon('file-text') ?>
                <h3>Pratinjau visual belum tersedia</h3>
                <p><?= e((string) ($preview['limitation'] ?? 'Format ini dapat diunduh.')) ?></p>
            </div>
        <?php endif; ?>
    </div>
</section>
