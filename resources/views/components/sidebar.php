<?php
$user = auth_user();
$attention = processing_attention_count();
$groups = [
    'Utama' => [
        ['dashboard', 'Beranda', 'home', '/dashboard', true],
        ['documents', 'Dokumen', 'folder-open', '/documents', can('documents.read')],
        ['upload', 'Unggah dokumen', 'upload', '/documents/create', can('documents.upload')],
        ['folders', 'Folder', 'folder', '/folders', can('documents.read')],
        ['categories', 'Kategori', 'tag', '/categories', can('documents.read')],
    ],
    'Kecerdasan' => [
        ['ai', 'Arsip Pintar AI', 'sparkles', '/ai/chat', can('documents.read')],
        ['search', 'Pencarian', 'file-search', '/search', can('search.use')],
        ['processing', 'Pemrosesan', 'refresh-cw', '/processing', can('documents.read'), $attention],
    ],
    'Manajemen' => [
        ['reports', 'Laporan', 'bar-chart-3', '/reports', can('reports.view')],
        ['users', 'Pengguna', 'users', '/users', can('users.manage')],
        ['retention', 'Retensi', 'archive', '/retention', can('retention.manage')],
    ],
];
?>
<div class="sidebar-brand-row">
    <a class="sidebar-brand" href="<?= e(url('/dashboard')) ?>">
        <span class="sidebar-brand-mark"><?= icon('archive') ?></span>
        <span class="sidebar-brand-text">
            <strong><?= e(config('app.name', 'Arsip Pintar')) ?></strong>
            <small>Manajemen dokumen</small>
        </span>
    </a>
    <button class="icon-btn sidebar-collapse" type="button" id="sidebar-collapse" aria-label="Ringkas sidebar" data-tooltip="Ringkas sidebar">
        <?= icon('panel-left') ?>
    </button>
</div>
<nav class="sidebar-nav" aria-label="Navigasi utama">
    <?php foreach ($groups as $label => $items): ?>
        <?php
        $visibleItems = array_values(array_filter($items, static fn ($item) => !empty($item[4])));
        if ($visibleItems === []) {
            continue;
        }
        ?>
        <div class="sidebar-group">
            <p class="sidebar-label"><?= e($label) ?></p>
            <?php foreach ($visibleItems as $item): ?>
                <?php
                [$key, $text, $icon, $href] = $item;
                $count = $item[5] ?? 0;
                ?>
                <a class="sidebar-link<?= ($active ?? '') === $key ? ' is-active' : '' ?>" href="<?= e(url($href)) ?>" title="<?= e($text) ?>">
                    <?= icon($icon) ?>
                    <span><?= e($text) ?></span>
                    <?php if ((int) $count > 0): ?><span class="sidebar-count"><?= (int) $count ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</nav>
<div class="sidebar-footer">
    <?php if (can('settings.manage')): ?>
        <a class="sidebar-link<?= ($active ?? '') === 'settings' ? ' is-active' : '' ?>" href="<?= e(url('/settings')) ?>" title="Pengaturan">
            <?= icon('settings') ?>
            <span>Pengaturan</span>
        </a>
    <?php endif; ?>
    <a class="sidebar-link<?= ($active ?? '') === 'help' ? ' is-active' : '' ?>" href="<?= e(url('/help')) ?>" title="Bantuan">
        <?= icon('help-circle') ?>
        <span>Bantuan</span>
    </a>
    <a class="sidebar-user" href="<?= e(url('/profile')) ?>">
        <span class="avatar"><?= e(mb_substr((string) ($user['full_name'] ?? 'U'), 0, 1)) ?></span>
        <span>
            <strong><?= e($user['full_name'] ?? '') ?></strong>
            <small><?= e($user['roles'][0]['name'] ?? '') ?></small>
        </span>
    </a>
    <form method="post" action="<?= e(url('/logout')) ?>">
        <?= csrf_field() ?>
        <button class="btn btn-ghost sidebar-logout" type="submit"><?= icon('log-out') ?><span>Keluar</span></button>
    </form>
</div>
