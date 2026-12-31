<?php
$maxCat = 1;
foreach ($summary['by_category'] as $row) {
    $maxCat = max($maxCat, (int) $row['total']);
}
$maxStatus = 1;
foreach ($summary['by_status'] as $row) {
    $maxStatus = max($maxStatus, (int) $row['total']);
}
$labelMap = [
    'none' => 'Tidak ada',
    'queued' => 'Mengantre',
    'processing' => 'Sedang diproses',
    'done' => 'Selesai',
    'verified' => 'Terverifikasi',
    'failed' => 'Gagal',
    'pending' => 'Menunggu',
    'reviewed' => 'Ditinjau',
    'analyze' => 'Analisis',
    'chat' => 'Percakapan',
    'upload' => 'Unggah',
    'download' => 'Unduh',
    'view' => 'Lihat',
    'preview' => 'Pratinjau',
    'active' => 'Aktif',
    'archived' => 'Diarsipkan',
    'draft' => 'Draf',
];
$pretty = static function (string $label) use ($labelMap): string {
    return $labelMap[$label] ?? $label;
};
?>
<div class="page-header">
    <div>
        <h1>Laporan</h1>
        <p class="muted">Ringkasan arsip berdasarkan data yang tersimpan di sistem.</p>
    </div>
</div>
<form class="filter-bar" method="get" action="<?= e(url('/reports')) ?>">
    <input type="date" name="date_from" value="<?= e((string) ($filters['date_from'] ?? '')) ?>" aria-label="Dari tanggal">
    <input type="date" name="date_to" value="<?= e((string) ($filters['date_to'] ?? '')) ?>" aria-label="Sampai tanggal">
    <button class="btn btn-secondary" type="submit">Terapkan</button>
    <a class="btn btn-outline" href="<?= e(url('/reports/export?format=csv&date_from=' . urlencode((string) ($filters['date_from'] ?? '')) . '&date_to=' . urlencode((string) ($filters['date_to'] ?? '')))) ?>"><?= icon('download') ?><span>CSV</span></a>
    <a class="btn btn-outline" href="<?= e(url('/reports/export?format=excel&date_from=' . urlencode((string) ($filters['date_from'] ?? '')) . '&date_to=' . urlencode((string) ($filters['date_to'] ?? '')))) ?>"><?= icon('download') ?><span>Excel</span></a>
    <a class="btn btn-outline" href="<?= e(url('/reports/export?format=pdf&date_from=' . urlencode((string) ($filters['date_from'] ?? '')) . '&date_to=' . urlencode((string) ($filters['date_to'] ?? '')))) ?>"><?= icon('download') ?><span>PDF</span></a>
    <button class="btn btn-ghost" type="button" onclick="window.print()"><?= icon('printer') ?><span>Cetak</span></button>
</form>
<section class="stat-strip">
    <article class="card stat-card"><p>Dokumen</p><strong data-count="<?= (int) $summary['documents'] ?>"><?= e(format_number((int) $summary['documents'])) ?></strong></article>
    <article class="card stat-card"><p>Diarsipkan</p><strong data-count="<?= (int) $summary['archived'] ?>"><?= e(format_number((int) $summary['archived'])) ?></strong></article>
    <article class="card stat-card"><p>Pindaian selesai</p><strong data-count="<?= (int) $summary['ocr_done'] ?>"><?= e(format_number((int) $summary['ocr_done'])) ?></strong></article>
    <article class="card stat-card"><p>AI selesai</p><strong data-count="<?= (int) $summary['ai_done'] ?>"><?= e(format_number((int) $summary['ai_done'])) ?></strong></article>
</section>
<p class="meta-quiet" style="margin: -4px 0 16px;">Penyimpanan <?= e(format_bytes((int) $summary['storage_bytes'])) ?> · Pengguna <?= e(format_number((int) $summary['users'])) ?></p>
<section class="two-col">
    <article class="card">
        <div class="section-head"><h2>Distribusi kategori</h2></div>
        <?php if ($summary['by_category'] === []): ?>
            <p class="muted">Belum ada data kategori.</p>
        <?php else: ?>
            <div class="bar-chart">
                <?php foreach ($summary['by_category'] as $row): ?>
                    <div class="bar-row" title="<?= e($row['label'] . ': ' . $row['total']) ?>">
                        <span><?= e($pretty((string) $row['label'])) ?></span>
                        <div class="bar-track"><div class="bar-fill" data-bar="<?= e((string) round(((int) $row['total'] / $maxCat) * 100)) ?>"></div></div>
                        <strong><?= e(format_number((int) $row['total'])) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>
    <article class="card">
        <div class="section-head"><h2>Status dokumen</h2></div>
        <?php if ($summary['by_status'] === []): ?>
            <p class="muted">Belum ada data status.</p>
        <?php else: ?>
            <div class="bar-chart">
                <?php foreach ($summary['by_status'] as $row): ?>
                    <div class="bar-row">
                        <span><?= e($pretty((string) $row['label'])) ?></span>
                        <div class="bar-track"><div class="bar-fill" data-bar="<?= e((string) round(((int) $row['total'] / $maxStatus) * 100)) ?>"></div></div>
                        <strong><?= e(format_number((int) $row['total'])) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>
</section>
<section class="two-col">
    <article class="card">
        <div class="section-head"><h2>Pindaian</h2></div>
        <ul class="plain-list">
            <?php foreach ($summary['ocr'] as $row): ?>
                <li><span><?= e($pretty((string) $row['label'])) ?></span><strong><?= e(format_number((int) $row['total'])) ?></strong></li>
            <?php endforeach; ?>
        </ul>
    </article>
    <article class="card">
        <div class="section-head"><h2>Penggunaan AI</h2></div>
        <ul class="plain-list">
            <?php foreach ($summary['ai_usage'] as $row): ?>
                <li><span><?= e($pretty((string) $row['label'])) ?></span><strong><?= e(format_number((int) $row['total'])) ?></strong></li>
            <?php endforeach; ?>
        </ul>
    </article>
</section>
<section class="two-col">
    <article class="card">
        <div class="section-head"><h2>Akses dokumen</h2></div>
        <ul class="plain-list">
            <?php foreach ($summary['access'] as $row): ?>
                <li><span><?= e($pretty((string) $row['label'])) ?></span><strong><?= e(format_number((int) $row['total'])) ?></strong></li>
            <?php endforeach; ?>
        </ul>
    </article>
    <article class="card">
        <div class="section-head"><h2>Retensi</h2></div>
        <ul class="plain-list">
            <?php foreach ($summary['retention'] as $row): ?>
                <li><span><?= e($pretty((string) $row['label'])) ?></span><strong><?= e(format_number((int) $row['total'])) ?></strong></li>
            <?php endforeach; ?>
        </ul>
    </article>
</section>
