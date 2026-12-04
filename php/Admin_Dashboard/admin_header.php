<header class="admin-header-bar admin-shared-header">
    <div class="admin-shared-heading">
        <nav class="admin-shared-breadcrumb" aria-label="Breadcrumb">
            <span>Pages</span>
            <span aria-hidden="true">/</span>
            <span aria-current="page"><?= e($adminHeaderTitle) ?></span>
        </nav>
        <h1><?= e($adminHeaderTitle) ?></h1>
    </div>

    <div class="admin-header-actions">
        <form class="admin-header-search" role="search" method="get" action="user_management.php">
            <label class="sr-only" for="admin-user-search">Search user accounts</label>
            <div class="admin-header-search-field">
                <button class="admin-header-search-submit" type="submit" aria-label="Search user accounts">
                    <img src="../../image/icon-search.svg" alt="" aria-hidden="true">
                </button>
                <input id="admin-user-search" type="search" name="search" placeholder="Search users..." autocomplete="off">
            </div>
            <a class="admin-header-action admin-header-notifications" href="admin_dashboard.php#activity-heading" aria-label="Go to recent clinic activity" title="Recent activity">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
                    <path d="M10 21h4"></path>
                </svg>
            </a>
            <button class="admin-header-action admin-theme-toggle" id="admin-theme-toggle"
                    data-shrcms-theme-toggle
                    type="button" aria-label="Switch to dark mode" aria-pressed="false" title="Switch to dark mode">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20.2 15.1A8.5 8.5 0 0 1 8.9 3.8 8.6 8.6 0 1 0 20.2 15.1Z"></path>
                </svg>
                <svg class="admin-theme-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden>
                    <circle cx="12" cy="12" r="4"></circle>
                    <path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"></path>
                </svg>
            </button>
            <a class="admin-header-action admin-header-clock" href="system_reports.php?report=consultations" aria-label="Open consultation reports" title="Consultation reports">
                <img src="../../image/icon-clock.svg" alt="" aria-hidden="true">
            </a>
            <div class="admin-profile-info">
                <?php if ($adminProfilePhotoUrl !== null): ?>
                    <img src="<?= e($adminProfilePhotoUrl) ?>" alt="<?= e($username) ?> profile photo">
                <?php else: ?>
                    <span class="admin-profile-avatar" aria-hidden="true"><?= e($adminProfileInitials) ?></span>
                <?php endif; ?>
                <div class="admin-profile-text">
                    <p class="admin-header-profile-label">Administrator</p>
                </div>
            </div>
        </form>
    </div>
</header>
