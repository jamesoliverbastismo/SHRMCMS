<?php
require_once __DIR__ . '/staff_profile_photo.php';

$sidebarUserName = trim((string)($staffRecord['fullname'] ?? $_SESSION['admin_username'] ?? ''));
if ($sidebarUserName === '') {
    $sidebarUserName = 'Clinic Staff';
}

$sidebarRoleLabel = ($_SESSION['user_role'] ?? '') === 'Administrator'
    ? 'Administrator'
    : 'Clinic Staff';
$sidebarPhotoUrl = staffProfilePhotoUrl();
$sidebarInitial = strtoupper(substr($sidebarUserName, 0, 1));
?>
<div class="sidebar-profile" role="group" aria-label="Signed-in user">
    <span class="sidebar-profile-avatar">
        <?php if ($sidebarPhotoUrl !== null): ?>
            <img src="<?= htmlspecialchars($sidebarPhotoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="">
        <?php else: ?>
            <span aria-hidden="true"><?= htmlspecialchars($sidebarInitial, ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
    </span>
    <span class="sidebar-profile-copy">
        <strong><?= htmlspecialchars($sidebarUserName, ENT_QUOTES, 'UTF-8') ?></strong>
        <span><?= htmlspecialchars($sidebarRoleLabel, ENT_QUOTES, 'UTF-8') ?></span>
    </span>
</div>
