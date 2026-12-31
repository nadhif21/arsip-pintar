<div class="page-header">
    <div>
        <h1>Retensi arsip</h1>
        <p class="muted">Atur masa simpan, legal hold, dan usulan pemusnahan. Dokumen tidak dihapus otomatis.</p>
    </div>
</div>
<div class="two-col">
    <section class="card">
        <div class="section-head"><h2>Kebijakan retensi</h2></div>
        <form class="stack" method="post" action="<?= e(url('/retention/policies')) ?>">
            <?= csrf_field() ?>
            <label>Nama <input type="text" name="name" required></label>
            <label>Deskripsi <input type="text" name="description"></label>
            <label>Masa retensi (hari) <input type="number" name="period_days" min="1" value="1825" required></label>
            <label>Tindakan saat jatuh tempo
                <select name="action_on_expiry">
                    <option value="review">Tinjau</option>
                    <option value="propose_disposal">Usulkan pemusnahan</option>
                    <option value="permanent">Permanen</option>
                </select>
            </label>
            <button class="btn btn-primary" type="submit" data-loading-label="Menyimpan..."><?= icon('save') ?><span>Simpan kebijakan</span></button>
        </form>
        <ul class="plain-list" style="margin-top: 12px;">
            <?php foreach ($policies as $policy): ?>
                <li><strong><?= e($policy['name']) ?></strong> · <?= (int) $policy['period_days'] ?> hari</li>
            <?php endforeach; ?>
        </ul>
    </section>
    <section class="card">
        <div class="section-head"><h2>Legal hold dan pemusnahan</h2></div>
        <form class="stack" method="post" action="<?= e(url('/retention/hold')) ?>">
            <?= csrf_field() ?>
            <label>ID dokumen <input type="number" name="document_id" required></label>
            <label class="check"><input type="checkbox" name="hold" value="1" checked> Aktifkan legal hold</label>
            <button class="btn btn-secondary" type="submit" data-loading-label="Menyimpan...">Simpan legal hold</button>
        </form>
        <form class="stack" method="post" action="<?= e(url('/retention/propose')) ?>" style="margin-top: 16px;">
            <?= csrf_field() ?>
            <label>ID dokumen <input type="number" name="document_id" required></label>
            <label>Alasan <textarea name="reason" rows="3" required></textarea></label>
            <button class="btn btn-danger" type="submit" data-loading-label="Mengirim..."><?= icon('trash-2') ?><span>Ajukan pemusnahan</span></button>
        </form>
        <p class="muted">Pemusnahan menunggu persetujuan.</p>
    </section>
</div>
<section class="card">
    <div class="section-head"><h2>Mendekati jatuh tempo</h2></div>
    <?php if ($due === []): ?>
        <p class="muted">Tidak ada dokumen mendekati jatuh tempo.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Dokumen</th><th>Kebijakan</th><th>Jatuh tempo</th><th>Status</th></tr></thead>
                <tbody>
                <?php foreach ($due as $row): ?>
                    <tr>
                        <td>
                            <span class="doc-title"><?= e($row['title']) ?></span>
                            <span class="doc-sub mono"><?= e($row['document_number']) ?></span>
                        </td>
                        <td><?= e($row['policy_name']) ?></td>
                        <td><?= e(format_date((string) $row['expires_at'])) ?></td>
                        <td><?= status_badge((string) $row['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<section class="card">
    <div class="section-head"><h2>Usulan pemusnahan</h2></div>
    <?php if ($proposals === []): ?>
        <p class="muted">Belum ada usulan pemusnahan.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Dokumen</th><th>Alasan</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($proposals as $proposal): ?>
                    <tr>
                        <td><?= e($proposal['title']) ?></td>
                        <td><?= e($proposal['reason']) ?></td>
                        <td><?= status_badge((string) $proposal['status']) ?></td>
                        <td>
                            <?php if (($proposal['status'] ?? '') === 'pending'): ?>
                                <form method="post" action="<?= e(url('/retention/proposals/' . $proposal['id'])) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <select name="decision">
                                        <option value="approved">Setujui</option>
                                        <option value="rejected">Tolak</option>
                                    </select>
                                    <button class="btn btn-primary btn-sm" type="submit" data-loading-label="Menyimpan...">Tinjau</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
