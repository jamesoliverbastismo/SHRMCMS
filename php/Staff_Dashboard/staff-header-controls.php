<?php
$staffHeaderPhoto = isset($profilePhotoUrl) && is_string($profilePhotoUrl) ? $profilePhotoUrl : null;
$staffHeaderSearch = isset($_GET['search']) && is_string($_GET['search']) ? $_GET['search'] : '';
?>
<div class="staff-header-actions">
    <form class="staff-header-search" role="search" method="get" action="student_profiles.php">
        <label class="sr-only" for="staff-student-search">Search student profiles</label>
        <div class="staff-header-search-field">
            <button class="staff-header-search-submit" type="submit" aria-label="Search student profiles">
                <img src="../../image/icon-search.svg" alt="" aria-hidden="true">
            </button>
            <input id="staff-student-search" type="search" name="search"
                   value="<?= htmlspecialchars($staffHeaderSearch, ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="Search students..." autocomplete="off">
        </div>
        <script src="../../js/shrcms-theme.js?v=20261203-unified-dark" defer></script>
    </form>

    <a class="staff-header-action staff-header-notifications" href="health_documentation.php"
       aria-label="Open certificate requests" title="Certificate requests">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
            <path d="M10 21h4"></path>
        </svg>
    </a>

    <button class="staff-header-action staff-theme-toggle" id="staff-theme-toggle" data-shrcms-theme-toggle type="button"
            aria-label="Switch to dark mode" aria-pressed="false" title="Switch to dark mode">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M20.2 15.1A8.5 8.5 0 0 1 8.9 3.8 8.6 8.6 0 1 0 20.2 15.1Z"></path>
        </svg>
        <svg class="staff-theme-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden>
            <circle cx="12" cy="12" r="4"></circle>
            <path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"></path>
        </svg>
    </button>

    <a class="staff-header-action staff-header-clock" href="clinic_reports.php?report=visits"
       aria-label="Open clinic reports" title="Clinic reports">
        <img src="../../image/icon-clock.svg" alt="" aria-hidden="true">
    </a>

    <div class="staff-header-profile">
        <?php if ($staffHeaderPhoto !== null && $staffHeaderPhoto !== ''): ?>
            <img src="<?= htmlspecialchars($staffHeaderPhoto, ENT_QUOTES, 'UTF-8') ?>" alt="Staff profile photo">
        <?php else: ?>
            <img src="../../image/logo2.png" alt="Staff profile">
        <?php endif; ?>
    </div>
</div>
