<div class="page-header">
    <div>
        <h1>Pengguna</h1>
        <p class="muted">Kelola akun, peran, dan status masuk ke sistem.</p>
    </div>
</div>
<form class="filter-bar" method="get" action="<?= e(url('/users')) ?>">
    <input type="search" name="q" value="<?= e((string) ($q ?? '')) ?>" placeholder="Cari pengguna">
    <button class="btn btn-secondary" type="submit"><?= icon('search') ?><span>Cari</span></button>
</form>
<section class="card">
    <details class="disclose">
        <summary>Tambah pengguna</summary>
        <form class="form-grid" method="post" action="<?= e(url('/users')) ?>">
            <?= csrf_field() ?>
            <label>Nama lengkap <input type="text" name="full_name" required></label>
            <label>Nama pengguna <input type="text" name="username" required></label>
            <label>Email <input type="email" name="email" required></label>
            <label>Kata sandi <input type="password" name="password" required minlength="8"></label>
            <label>Departemen
                <select name="department_id">
                    <?php foreach ($departments as $department): ?>
                        <option value="<?= (int) $department['id'] ?>"><?= e($department['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Peran
                <select name="role_ids[]">
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= (int) $role['id'] ?>"><?= e($role['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="form-actions"><button class="btn btn-primary" type="submit" data-loading-label="Menyimpan..."><?= icon('plus') ?><span>Buat pengguna</span></button></div>
        </form>
    </details>
</section>
<div class="table-wrap">
    <table class="table users-table">
        <thead><tr><th>Nama</th><th>Pengguna</th><th>Peran</th><th>Status</th><th class="col-actions"></th></tr></thead>
        <tbody>
        <?php foreach ($users as $user): ?>
            <tr>
                <td><?= e($user['full_name']) ?></td>
                <td><?= e($user['username']) ?></td>
                <td><?= e($user['role_names'] ?? '') ?></td>
                <td><?= status_badge((string) $user['status'], $user['status'] === 'active' ? 'Aktif' : 'Nonaktif') ?></td>
                <td>
                    <details class="disclose">
                        <summary>Kelola</summary>
                        <form method="post" action="<?= e(url('/users/' . $user['id'])) ?>" class="stack">
                            <?= csrf_field() ?>
                            <input type="hidden" name="username" value="<?= e($user['username']) ?>">
                            <input type="text" name="full_name" value="<?= e($user['full_name']) ?>">
                            <input type="email" name="email" value="<?= e($user['email']) ?>">
                            <input type="hidden" name="department_id" value="<?= e((string) ($user['department_id'] ?? '')) ?>">
                            <input type="hidden" name="status" value="<?= e($user['status']) ?>">
                            <button class="btn btn-primary btn-sm" type="submit" data-loading-label="Menyimpan..."><?= icon('save') ?><span>Simpan</span></button>
                        </form>
                        <form method="post" action="<?= e(url('/users/' . $user['id'] . '/status')) ?>" class="inline-form" data-confirm="<?= $user['status'] === 'active' ? 'Nonaktifkan pengguna ini?' : 'Aktifkan pengguna ini?' ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="status" value="<?= $user['status'] === 'active' ? 'inactive' : 'active' ?>">
                            <button class="btn btn-sm<?= $user['status'] === 'active' ? ' btn-danger' : ' btn-secondary' ?>" type="submit"><?= $user['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                        </form>
                        <form method="post" action="<?= e(url('/users/' . $user['id'] . '/password')) ?>" class="inline-form">
                            <?= csrf_field() ?>
                            <input type="password" name="password" minlength="8" placeholder="Kata sandi baru" required>
                            <button class="btn btn-secondary btn-sm" type="submit" data-loading-label="Menyimpan...">Reset</button>
                        </form>
                    </details>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<section class="card" style="margin-top: 16px;">
    <div class="section-head"><h2>Riwayat masuk</h2></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Waktu</th><th>Identitas</th><th>IP</th><th>Hasil</th></tr></thead>
            <tbody>
            <?php foreach ($history as $row): ?>
                <tr>
                    <td><?= e(format_date((string) $row['created_at'])) ?></td>
                    <td><?= e($row['username_attempt']) ?></td>
                    <td class="mono"><?= e($row['ip_address']) ?></td>
                    <td><?= ((int) $row['success'] === 1) ? status_badge('completed', 'Berhasil') : status_badge('failed', 'Gagal') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
