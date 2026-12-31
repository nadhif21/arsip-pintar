<div class="page-header">
    <div>
        <h1>Notifikasi</h1>
        <p class="muted">Pemberitahuan terkait unggahan, pemrosesan, dan aktivitas akun.</p>
    </div>
</div>
<?php if ($items === []): ?>
    <div class="empty card"><?= icon('bell') ?><p>Tidak ada notifikasi.</p></div>
<?php else: ?>
    <ul class="plain-list card">
        <?php foreach ($items as $item): ?>
            <?php
            $title = (string) ($item['title'] ?? $item['type'] ?? 'Notifikasi');
            $title = match ($title) {
                'Dokumen siap direview' => 'Hasil analisis siap diperiksa',
                'OCR selesai' => 'Pemindaian selesai',
                default => $title,
            };
            $link = trim((string) ($item['link'] ?? ''));
            $href = $link === '' ? '' : (str_starts_with($link, 'http') ? $link : url($link));
            ?>
            <li>
                <span>
                    <?php if ($href !== ''): ?>
                        <strong><a href="<?= e($href) ?>"><?= e($title) ?></a></strong>
                    <?php else: ?>
                        <strong><?= e($title) ?></strong>
                    <?php endif; ?>
                    <p class="muted"><?= e($item['body'] ?? $item['message'] ?? '') ?></p>
                    <?php if ($href !== ''): ?>
                        <a class="btn btn-outline btn-sm" href="<?= e($href) ?>"><?= icon('eye') ?><span>Lihat</span></a>
                    <?php endif; ?>
                </span>
                <small><?= e(format_date((string) ($item['created_at'] ?? ''))) ?></small>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
