<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sesi kedaluwarsa · <?= e(config('app.name', 'Arsip Pintar')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="layout-base">
    <main class="foundation">
        <p class="brand-kicker">Arsip Pintar</p>
        <h1>Sesi kedaluwarsa</h1>
        <p><?= e($message ?? 'Sesi kedaluwarsa atau token keamanan tidak valid. Muat ulang halaman lalu coba lagi.') ?></p>
        <p><a class="btn btn-primary" href="<?= e(url('/')) ?>">Kembali ke beranda</a></p>
    </main>
</body>
</html>
