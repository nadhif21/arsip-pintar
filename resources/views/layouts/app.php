<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? 'Aplikasi') ?> · <?= e(config('app.name', 'Arsip Pintar')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Red+Hat+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="layout-app<?= !empty($bodyClass) ? ' ' . e((string) $bodyClass) : '' ?>">
    <div class="app-shell" id="app-shell">
        <aside class="app-sidebar" id="app-sidebar">
            <?= \App\Core\View::component('sidebar', ['active' => $activeNav ?? '']) ?>
        </aside>
        <div class="sidebar-backdrop" id="sidebar-backdrop"></div>
        <div class="app-main">
            <header class="app-topbar">
                <?= \App\Core\View::component('topbar', [
                    'title' => $title ?? 'Aplikasi',
                    'breadcrumb' => $breadcrumb ?? ('Arsip Pintar / ' . ($title ?? 'Aplikasi')),
                ]) ?>
            </header>
            <main class="app-content<?= !empty($narrow) ? ' is-narrow' : '' ?>" id="app-content">
                <?= \App\Core\View::component('flash') ?>
                <?= $content ?>
            </main>
        </div>
    </div>
    <div class="toast" id="toast" hidden role="status"></div>
    <div class="dialog-backdrop" id="confirm-dialog" hidden>
        <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
            <h2 id="confirm-title">Konfirmasi</h2>
            <p id="confirm-message">Lanjutkan tindakan ini?</p>
            <div class="toolbar">
                <button class="btn btn-ghost" type="button" id="confirm-cancel">Batal</button>
                <button class="btn btn-primary" type="button" id="confirm-ok">Ya</button>
            </div>
        </div>
    </div>
    <script src="<?= e(asset('js/app.js')) ?>"></script>
    <?php
    $scripts = [];
    if (!empty($pageScripts) && is_array($pageScripts)) {
        $scripts = $pageScripts;
    } elseif (!empty($pageScript)) {
        $scripts = [(string) $pageScript];
    }
    foreach ($scripts as $script):
        $script = (string) $script;
        $src = str_starts_with($script, 'vendor/') ? asset($script) : asset('js/' . $script);
    ?>
        <script src="<?= e($src) ?>"></script>
    <?php endforeach; ?>
</body>
</html>
