<?php
$user = auth_user();
$userId = \App\Core\Auth::id();
$unread = $userId ? \App\Services\Notification\NotificationService::unreadCount($userId) : 0;
$crumb = (string) ($breadcrumb ?? '');
$crumb = str_replace(' / ', ' > ', $crumb);
?>
<div class="topbar-inner">
    <button class="icon-btn" type="button" id="sidebar-toggle" aria-label="Buka navigasi" data-tooltip="Buka navigasi">
        <?= icon('menu') ?>
    </button>
    <p class="breadcrumb"><?= e($crumb !== '' ? $crumb : 'Arsip Pintar') ?></p>
    <form class="topbar-search" method="get" action="<?= e(url('/search')) ?>">
        <?= icon('search') ?>
        <input type="search" name="q" placeholder="Cari dokumen, nomor, atau isi" aria-label="Cari dokumen">
    </form>
    <div class="topbar-actions">
        <a class="icon-btn notify" href="<?= e(url('/notifications')) ?>" title="Notifikasi" aria-label="Notifikasi" data-tooltip="Notifikasi">
            <?= icon('bell') ?>
            <?php if ($unread > 0): ?><span class="notify-dot" aria-hidden="true"></span><?php endif; ?>
        </a>
        <a class="icon-btn" href="<?= e(url('/profile')) ?>" title="<?= e(($user['full_name'] ?? 'Profil') . ' • ' . ($user['roles'][0]['name'] ?? '')) ?>" aria-label="Profil" data-tooltip="Profil">
            <?= icon('user') ?>
        </a>
    </div>
</div>
