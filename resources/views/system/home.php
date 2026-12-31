<main class="foundation">
    <p class="brand-kicker">Intelligent Document Management System</p>
    <h1><?= e($appName ?? 'Arsip Pintar') ?></h1>
    <p class="lead">Fondasi aplikasi telah disiapkan. Modul fitur akan dibangun secara bertahap di atas arsitektur ini.</p>
    <dl class="status-list">
        <div>
            <dt>Lingkungan</dt>
            <dd><?= e($environment ?? 'production') ?></dd>
        </div>
        <div>
            <dt>Status fondasi</dt>
            <dd>Siap untuk pengembangan modul</dd>
        </div>
    </dl>
    <p class="muted">Pemeriksaan teknis tersedia di <a href="<?= e(url('/health')) ?>">/health</a>.</p>
</main>
