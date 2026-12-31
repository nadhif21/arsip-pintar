<?php
$groups = [
    'reprocess' => ['Perlu diproses ulang', []],
    'review' => ['Perlu ditinjau', []],
    'processing' => ['Sedang diproses', []],
    'waiting' => ['Menunggu pemrosesan', []],
    'done' => ['Selesai', []],
];
foreach ($documents as $doc) {
    $condition = (string) (($doc['ui']['condition'] ?? '') ?: 'processing');
    if (!isset($groups[$condition])) {
        $condition = 'processing';
    }
    $groups[$condition][1][] = $doc;
}
$order = ['uploaded' => 12, 'validating' => 25, 'extracting' => 38, 'ocr_processing' => 50, 'analyzing' => 62, 'metadata_generated' => 75, 'indexing' => 88, 'completed' => 100, 'failed' => 100, 'cancelled' => 0];
$batch = !empty($batch);
?>
<div class="page-header">
    <div>
        <h1><?= $batch ? 'Hasil unggahan' : 'Pemrosesan' ?></h1>
        <p class="muted"><?= $batch ? 'Setiap berkas diproses terpisah. Status mengikuti data server.' : 'Pantau dokumen yang masih diproses, perlu ditinjau, atau perlu diproses ulang.' ?></p>
    </div>
</div>
<?php if ($documents === []): ?>
    <div class="empty card">
        <?= icon('check-circle') ?>
        <h3>Tidak ada yang perlu ditindaklanjuti</h3>
        <p>Semua dokumen sudah selesai diproses.</p>
        <a class="btn btn-outline" href="<?= e(url('/documents')) ?>"><?= icon('eye') ?><span>Lihat dokumen</span></a>
    </div>
<?php else: ?>
    <div id="processing-batch" data-poll="1">
    <?php foreach ($groups as $key => [$label, $items]): ?>
        <?php if ($items === []) { continue; } ?>
        <section class="section">
            <div class="section-head">
                <h2><?= e($label) ?></h2>
                <span class="muted"><?= e(format_number(count($items))) ?> dokumen</span>
            </div>
            <div class="table-wrap">
                <table class="table processing-table">
                    <thead>
                    <tr>
                        <th>Dokumen</th>
                        <th>Status</th>
                        <th>Progres</th>
                        <th class="col-actions"></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $doc): ?>
                        <?php
                        $ui = $doc['ui'] ?? [];
                        $pct = $order[$doc['processing_status'] ?? ''] ?? 8;
                        $actionHref = (string) ($ui['primary']['href'] ?? url('/documents/' . $doc['id'] . '/processing'));
                        $actionLabel = (string) ($ui['primary']['label'] ?? 'Lihat proses');
                        if (($ui['condition'] ?? '') === 'reprocess') {
                            $actionHref = url('/documents/' . $doc['id'] . '/processing');
                            $actionLabel = 'Proses ulang';
                        } elseif (in_array(($ui['condition'] ?? ''), ['waiting', 'processing'], true)) {
                            $actionHref = url('/documents/' . $doc['id'] . '/processing');
                            $actionLabel = 'Lihat proses';
                        }
                        ?>
                        <tr data-doc-id="<?= (int) $doc['id'] ?>" data-status-url="<?= e(url('/api/documents/' . $doc['id'] . '/processing')) ?>">
                            <td>
                                <a class="doc-title" href="<?= e(url('/documents/' . $doc['id'])) ?>"><?= e($doc['title']) ?></a>
                                <span class="doc-sub mono"><?= e($doc['document_number']) ?></span>
                            </td>
                            <td class="js-status"><?= status_badge((string) ($ui['status_key'] ?? 'processing'), (string) ($ui['status_label'] ?? '')) ?></td>
                            <td>
                                <div class="progress-track" style="margin: 0; min-width: 88px;"><div class="progress-fill js-bar" data-bar="<?= (int) $pct ?>" style="width: <?= (int) $pct ?>%;"></div></div>
                                <span class="doc-sub js-message"><?= e((string) ($ui['message'] ?? 'Menunggu pemrosesan.')) ?></span>
                            </td>
                            <td class="col-actions js-actions">
                                <?php $actionIcon = $actionLabel === 'Tinjau hasil' ? 'clipboard-check' : ($actionLabel === 'Proses ulang' ? 'refresh-cw' : ($actionLabel === 'Lihat proses' ? 'refresh-cw' : 'eye')); ?>
                                <a class="btn btn-sm<?= in_array(($ui['condition'] ?? ''), ['review', 'reprocess'], true) ? ' btn-primary' : ' btn-outline' ?>" href="<?= e($actionHref) ?>"><?= icon($actionIcon) ?><span><?= e($actionLabel) ?></span></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endforeach; ?>
    </div>
    <?php if ($batch): ?>
        <div class="form-actions">
            <a class="btn btn-outline" href="<?= e(url('/documents')) ?>"><?= icon('eye') ?><span>Lihat dokumen</span></a>
            <a class="btn btn-primary" href="<?= e(url('/documents/create')) ?>"><?= icon('upload') ?><span>Unggah dokumen</span></a>
        </div>
    <?php endif; ?>
<?php endif; ?>
