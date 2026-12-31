<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data tidak valid · <?= e(config('app.name', 'Arsip Pintar')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="layout-base">
    <main class="foundation">
        <p class="brand-kicker">Arsip Pintar</p>
        <h1>Data tidak valid</h1>
        <p><?= e($message ?? 'Data yang dikirim tidak valid.') ?></p>
        <?php if (!empty($errors) && is_array($errors)): ?>
            <ul>
                <?php foreach ($errors as $messages): ?>
                    <?php foreach ((array) $messages as $item): ?>
                        <li><?= e((string) $item) ?></li>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p><a class="btn btn-primary" href="<?= e(url('/')) ?>">Kembali</a></p>
    </main>
</body>
</html>
