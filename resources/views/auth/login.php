<h2>Masuk</h2>
<p class="muted">Gunakan akun Arsip Pintar Anda.</p>
<form method="post" action="<?= e(url('/login')) ?>" class="stack">
    <?= csrf_field() ?>
    <label>Nama pengguna
        <input type="text" name="login" required autocomplete="username" value="<?= e((string) old('login')) ?>">
    </label>
    <label>Kata sandi
        <span class="password-wrap">
            <input type="password" name="password" id="password" required autocomplete="current-password">
            <button type="button" class="icon-btn" data-toggle-password="password" aria-label="Tampilkan kata sandi" data-tooltip="Tampilkan kata sandi">
                <?= icon('eye') ?>
            </button>
        </span>
    </label>
    <label class="check"><input type="checkbox" name="remember" value="1"> Ingat sesi</label>
    <button class="btn btn-primary btn-auth" type="submit" data-loading-label="Memeriksa...">Masuk</button>
</form>
