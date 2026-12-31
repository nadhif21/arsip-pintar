<?php
$m = $metrics;
$user = auth_user();
$byType = $m['by_type'] ?? [];
$byCategory = $m['by_category'] ?? [];
$maxType = 1;
foreach ($byType as $row) {
    $maxType = max($maxType, (int) $row['total']);
}
$maxCat = 1;
foreach ($byCategory as $row) {
    $maxCat = max($maxCat, (int) $row['total']);
}
$needsReview = (int) ($m['needs_review'] ?? 0);
$failed = (int) ($m['failed'] ?? 0);
$processing = (int) ($m['processing'] ?? 0);
$attention = $needsReview + $failed + $processing;
?>
<section class="page-header">
    <div>
        <h1>Selamat datang, <?= e((string) ($user['full_name'] ?? '')) ?></h1>
        <p class="muted">Ringkasan arsip, pemrosesan, dan pekerjaan yang menunggu tindakan Anda.</p>
    </div>
    <div class="page-actions">
        <?php if (can('documents.upload')): ?>
            <a class="btn btn-primary" href="<?= e(url('/documents/create')) ?>"><?= icon('upload') ?><span>Unggah dokumen</span></a>
        <?php endif; ?>
    </div>
</section>
<?php if ($attention > 0): ?>
    <div class="attention-banner">
        <div>
            <strong><?= e(format_number($attention)) ?> dokumen perlu perhatian</strong>
            <p class="muted">
                <?= e(format_number($needsReview)) ?> perlu ditinjau
                · <?= e(format_number($processing)) ?> sedang diproses
                · <?= e(format_number($failed)) ?> perlu diproses ulang
            </p>
        </div>
        <a class="btn btn-secondary" href="<?= e(url('/processing')) ?>"><?= icon('refresh-cw') ?><span>Lihat proses</span></a>
    </div>
<?php endif; ?>
<section class="stat-strip">
    <a class="card stat-card card-interactive" href="<?= e(url('/documents')) ?>">
        <p>Total dokumen</p>
        <strong data-count="<?= (int) $m['documents'] ?>"><?= e(format_number((int) $m['documents'])) ?></strong>
    </a>
    <a class="card stat-card card-interactive<?= $processing > 0 ? ' is-warn' : '' ?>" href="<?= e(url('/processing')) ?>">
        <p>Sedang diproses</p>
        <strong data-count="<?= $processing ?>"><?= e(format_number($processing)) ?></strong>
    </a>
    <a class="card stat-card card-interactive<?= $needsReview > 0 ? ' is-warn' : '' ?>" href="<?= e(url('/processing')) ?>">
        <p>Perlu ditinjau</p>
        <strong data-count="<?= $needsReview ?>"><?= e(format_number($needsReview)) ?></strong>
    </a>
    <a class="card stat-card card-interactive<?= $failed > 0 ? ' is-alert' : '' ?>" href="<?= e(url('/processing')) ?>">
        <p>Perlu diproses ulang</p>
        <strong data-count="<?= $failed ?>"><?= e(format_number($failed)) ?></strong>
    </a>
</section>
<p class="meta-quiet" style="margin: -4px 0 16px;">
    Penyimpanan <?= e(format_bytes((int) $m['storage_bytes'])) ?>
    · Baru 7 hari <?= e(format_number((int) ($m['new_documents'] ?? 0))) ?>
    · Berhasil diproses <?= e(format_number((int) ($m['processed'] ?? 0))) ?>
</p>
<section class="two-col">
    <article class="card">
        <div class="section-head">
            <h2>Dokumen terbaru</h2>
            <a href="<?= e(url('/documents')) ?>">Lihat semua</a>
        </div>
        <?php if ($m['recent_documents'] === []): ?>
            <div class="empty">
                <?= icon('folder-open') ?>
                <p>Belum ada dokumen.</p>
            </div>
        <?php else: ?>
            <ul class="plain-list">
                <?php foreach ($m['recent_documents'] as $doc): ?>
                    <li>
                        <span>
                            <a href="<?= e(url('/documents/' . $doc['id'])) ?>"><?= e($doc['title']) ?></a>
                            <small class="mono"><?= e($doc['document_number']) ?></small>
                        </span>
                        <?= status_badge((string) $doc['status']) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
    <article class="card">
        <div class="section-head"><h2>Aktivitas terbaru</h2></div>
        <?php if ($m['recent_activities'] === []): ?>
            <p class="muted">Belum ada aktivitas.</p>
        <?php else: ?>
            <ul class="plain-list">
                <?php foreach ($m['recent_activities'] as $row): ?>
                    <li>
                        <span>
                            <?= e(($row['full_name'] ?? 'Sistem')) ?>
                            <small><?= e(activity_label((string) $row['action'])) ?></small>
                        </span>
                        <small><?= e(format_date((string) $row['created_at'])) ?></small>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
</section>
<section class="two-col">
    <article class="card">
        <div class="section-head"><h2>Jenis dokumen</h2></div>
        <?php if ($byType === []): ?>
            <div class="empty"><?= icon('bar-chart-3') ?><p>Belum ada dokumen untuk ditampilkan.</p></div>
        <?php else: ?>
            <div class="bar-chart">
                <?php foreach ($byType as $row): ?>
                    <div class="bar-row" title="<?= e((string) $row['label'] . ': ' . (int) $row['total']) ?>">
                        <span><?= e((string) $row['label']) ?></span>
                        <div class="bar-track"><div class="bar-fill" data-bar="<?= e((string) round(((int) $row['total'] / $maxType) * 100)) ?>"></div></div>
                        <strong class="tabular-nums"><?= e(format_number((int) $row['total'])) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>
    <article class="card">
        <div class="section-head"><h2>Kategori</h2></div>
        <?php if ($byCategory === []): ?>
            <div class="empty"><?= icon('tag') ?><p>Belum ada kategori terpakai.</p></div>
        <?php else: ?>
            <div class="bar-chart">
                <?php foreach ($byCategory as $row): ?>
                    <div class="bar-row" title="<?= e((string) $row['label'] . ': ' . (int) $row['total']) ?>">
                        <span><?= e((string) $row['label']) ?></span>
                        <div class="bar-track"><div class="bar-fill" data-bar="<?= e((string) round(((int) $row['total'] / $maxCat) * 100)) ?>"></div></div>
                        <strong><?= e(format_number((int) $row['total'])) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <details class="disclose">
            <summary>Detail pemrosesan</summary>
            <ul class="plain-list">
                <li><span>Menunggu pemrosesan</span><strong><?= e(format_number((int) $m['queue'])) ?></strong></li>
                <li><span>Sedang diproses</span><strong><?= e(format_number((int) ($m['queue_running'] ?? 0))) ?></strong></li>
                <li><span>Pekerjaan gagal</span><strong><?= e(format_number((int) ($m['failed_jobs'] ?? 0))) ?></strong></li>
                <li><span>Pindaian tertunda</span><strong><?= e(format_number((int) $m['ocr_pending'])) ?></strong></li>
                <li><span>Perlu ditinjau</span><strong><?= e(format_number((int) $m['ai_pending_review'])) ?></strong></li>
            </ul>
            <p class="muted">Folder <?= e(format_number((int) $m['folders'])) ?> · Kategori <?= e(format_number((int) $m['categories'])) ?></p>
        </details>
    </article>
</section>
