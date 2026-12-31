<div class="page-header">
    <div>
        <h1>Profil</h1>
        <p class="muted">Perbarui data akun dan kata sandi Anda.</p>
    </div>
</div>
<section class="two-col">
    <article class="card">
        <div class="section-head"><h2>Data akun</h2></div>
        <form method="post" action="<?= e(url('/profile')) ?>" class="stack">
            <?= csrf_field() ?>
            <label>Nama lengkap <input type="text" name="full_name" value="<?= e($user['full_name'] ?? '') ?>" required></label>
            <label>Email <input type="email" name="email" value="<?= e($user['email'] ?? '') ?>" required></label>
            <label>Telepon <input type="text" name="phone" value="<?= e((string) ($user['phone'] ?? '')) ?>"></label>
            <button class="btn btn-primary" type="submit" data-loading-label="Menyimpan..."><?= icon('save') ?><span>Simpan profil</span></button>
        </form>
    </article>
    <article class="card">
        <div class="section-head"><h2>Ubah kata sandi</h2></div>
        <form method="post" action="<?= e(url('/profile/password')) ?>" class="stack">
            <?= csrf_field() ?>
            <label>Kata sandi saat ini <input type="password" name="current_password" required></label>
            <label>Kata sandi baru <input type="password" name="password" required minlength="8"></label>
            <label>Konfirmasi <input type="password" name="password_confirmation" required minlength="8"></label>
            <button class="btn btn-primary" type="submit" data-loading-label="Menyimpan..."><?= icon('save') ?><span>Ubah kata sandi</span></button>
        </form>
    </article>
</section>
<section class="card">
    <div class="section-head"><h2>Aktivitas masuk</h2></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Waktu</th><th>IP</th><th>Hasil</th></tr></thead>
            <tbody>
            <?php foreach ($history as $row): ?>
                <tr>
                    <td><?= e(format_date((string) $row['created_at'])) ?></td>
                    <td class="mono"><?= e($row['ip_address']) ?></td>
                    <td><?= ((int) $row['success'] === 1) ? 'Berhasil' : 'Gagal' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
