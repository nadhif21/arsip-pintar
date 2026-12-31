<?php
$properties = json_decode((string) ($meta['properties_json'] ?? '{}'), true) ?: [];
$layers = json_decode((string) ($meta['layers_json'] ?? '[]'), true) ?: [];
$coordinates = json_decode((string) ($meta['coordinates_json'] ?? '[]'), true) ?: [];
$ext = strtolower((string) $document['extension']);
?>
<div class="page-header">
    <div>
        <p class="mono muted"><?= e($document['document_number']) ?></p>
        <h1><?= e($document['title']) ?></h1>
        <?php
        $capabilityMap = [
            'native' => 'Pemrosesan native',
            'preview_only' => 'Pratinjau terbatas',
            'metadata_only' => 'Metadata saja',
            'storage_only' => 'Hanya penyimpanan asli',
            'original_storage_only' => 'Hanya penyimpanan asli',
            'unsupported' => 'Tidak didukung',
        ];
        $previewMap = [
            'ready' => 'Siap',
            'limited' => 'Terbatas',
            'unavailable' => 'Tidak tersedia',
            'pending' => 'Menunggu',
        ];
        $capability = (string) ($meta['capability'] ?? 'original_storage_only');
        $previewStatus = (string) ($meta['preview_status'] ?? '');
        ?>
        <p class="muted">Keluarga: <?= e((string) ($meta['family'] ?? '—')) ?> · Kemampuan: <strong><?= e($capabilityMap[$capability] ?? $capability) ?></strong></p>
        <p class="muted">Status pratinjau: <?= e($previewMap[$previewStatus] ?? ($previewStatus !== '' ? $previewStatus : '—')) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="<?= e(url('/documents/' . $document['id'])) ?>"><?= icon('arrow-left') ?><span>Kembali ke dokumen</span></a>
        <a class="btn btn-outline" href="<?= e(url('/documents/' . $document['id'] . '/download')) ?>"><?= icon('download') ?><span>Unduh dokumen</span></a>
    </div>
</div>
<section class="two-col">
    <article class="card">
        <div class="section-head"><h2>Properti teknis</h2></div>
        <pre class="ocr-box"><?= e(json_encode($properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}') ?></pre>
        <h2 style="margin-top: 16px;">Layer</h2>
        <?php if ($layers === []): ?>
            <p class="muted">Tidak ada inspeksi layer untuk format ini.</p>
        <?php else: ?>
            <ul><?php foreach ($layers as $layer): ?><li><?= e(is_array($layer) ? json_encode($layer, JSON_UNESCAPED_UNICODE) : (string) $layer) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
        <h2>Koordinat</h2>
        <p class="mono"><?= e($coordinates === [] ? 'Tidak tersedia' : json_encode($coordinates, JSON_UNESCAPED_UNICODE)) ?></p>
    </article>
    <article class="card" id="tech-viewer" data-ext="<?= e($ext) ?>" data-src="<?= e(url('/documents/' . $document['id'] . '/preview')) ?>">
        <div class="section-head"><h2>Pratinjau</h2></div>
        <?php if (in_array($ext, ['svg', 'geojson', 'kml'], true)): ?>
            <div id="gis-map" class="gis-map"></div>
            <p class="muted">Peta GIS menampilkan geometri jika format dapat diurai di peramban.</p>
        <?php elseif (in_array($ext, ['obj', 'stl'], true)): ?>
            <div class="preview-stage" id="preview-stage" data-kind="model" data-ext="<?= e($ext) ?>" data-src="<?= e(url('/documents/' . $document['id'] . '/preview')) ?>">
                <canvas id="model-canvas" width="640" height="360"></canvas>
                <p class="muted" id="preview-error" hidden>Model tidak dapat digambar. Unduh berkas asli.</p>
            </div>
            <p class="muted">Penampil lokal menggambar geometri STL/OBJ yang dapat diurai. Jika gagal, unduh berkas asli.</p>
        <?php elseif (in_array($ext, ['gltf', 'glb'], true)): ?>
            <div class="empty">
                <p>glTF/GLB disimpan utuh. Penampil 3D penuh belum tersedia di lingkungan ini. Unduh berkas untuk membukanya di aplikasi eksternal.</p>
            </div>
        <?php elseif ($ext === 'dxf'): ?>
            <div id="gis-map" class="gis-map"></div>
            <p class="muted">DXF ASCII digambar jika berisi garis, polyline, atau lingkaran sederhana.</p>
        <?php else: ?>
            <div class="empty">
                <p>Format <?= e($ext) ?> diklasifikasikan sebagai <?= e($capabilityMap[$capability] ?? $capability) ?>. Berkas asli tetap tersimpan dan dapat diunduh. Pratinjau visual penuh tidak diklaim untuk format ini.</p>
            </div>
        <?php endif; ?>
    </article>
</section>
<script src="<?= e(asset('js/viewer.js')) ?>"></script>
<script src="<?= e(asset('js/technical.js')) ?>"></script>
