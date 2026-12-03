<div class="student-sidebar-profile" role="group" aria-label="Signed-in student">
    <span class="student-sidebar-avatar">
        <?php if ($profilePhotoUrl !== null): ?>
            <img src="<?= e($profilePhotoUrl) ?>" alt="">
        <?php else: ?>
            <span aria-hidden="true"><?= e(strtoupper(substr($username, 0, 1))) ?></span>
        <?php endif; ?>
    </span>
    <span class="student-sidebar-copy">
        <strong><?= e($username) ?></strong>
        <span>Student</span>
    </span>
</div>
