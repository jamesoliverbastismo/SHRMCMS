<div class="admin-sidebar-profile" role="group" aria-label="Signed-in administrator">
    <span class="admin-sidebar-avatar">
        <?php if ($adminProfilePhotoUrl !== null): ?>
            <img src="<?= e($adminProfilePhotoUrl) ?>" alt="">
        <?php else: ?>
            <span aria-hidden="true"><?= e($adminProfileInitials) ?></span>
        <?php endif; ?>
    </span>
    <span class="admin-sidebar-copy">
        <strong><?= e($username) ?></strong>
        <span>Administrator</span>
    </span>
</div>
