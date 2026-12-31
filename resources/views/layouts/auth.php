<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? 'Autentikasi') ?> · <?= e(config('app.name', 'Arsip Pintar')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Red+Hat+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/auth.css')) ?>">
</head>
<body class="layout-auth">
    <main class="auth-shell">
        <header class="auth-brand">
            <span class="sidebar-brand-mark"><?= icon('archive') ?></span>
            <p class="brand-kicker">Manajemen dokumen</p>
            <h1><?= e(config('app.name', 'Arsip Pintar')) ?></h1>
            <p class="muted">Kelola arsip, pemrosesan, dan pencarian dalam satu tempat.</p>
        </header>
        <section class="auth-panel">
            <?= \App\Core\View::component('flash') ?>
            <?= $content ?>
        </section>
    </main>
    <div class="toast" id="toast" hidden role="status"></div>
    <script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
