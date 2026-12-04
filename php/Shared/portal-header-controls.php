<?php
$portalHeaderRole = ($portalHeaderRole ?? '') === 'teacher' ? 'teacher' : 'student';
$portalHeaderIsTeacher = $portalHeaderRole === 'teacher';
$portalHeaderName = $portalHeaderIsTeacher
    ? (string)($teacherName ?? 'Teacher')
    : (string)($username ?? 'Student');
$portalHeaderSearchValue = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
$portalHeaderSearchAction = $portalHeaderIsTeacher
    ? 'teacher_dashboard.php'
    : 'student_visit_history.php';
$portalHeaderSearchPlaceholder = $portalHeaderIsTeacher
    ? 'Search students...'
    : 'Search clinic visits...';
$portalHeaderProfileHref = $portalHeaderIsTeacher ? null : 'student_profile.php';
$portalHeaderPhoto = !$portalHeaderIsTeacher && isset($profilePhotoUrl) && is_string($profilePhotoUrl)
    ? $profilePhotoUrl
    : '';
?>
<div class="portal-header-controls">
    <form class="portal-header-search" role="search" method="get"
        action="<?= htmlspecialchars($portalHeaderSearchAction, ENT_QUOTES, 'UTF-8') ?>">
        <label class="sr-only" for="portal-header-search-input">
            <?= $portalHeaderIsTeacher ? 'Search assigned clinic passes' : 'Search clinic visits' ?>
        </label>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="10.8" cy="10.8" r="6.8"></circle>
            <path d="m16 16 4.2 4.2"></path>
        </svg>
        <input id="portal-header-search-input" type="search" name="search"
            value="<?= htmlspecialchars($portalHeaderSearchValue, ENT_QUOTES, 'UTF-8') ?>"
            placeholder="<?= htmlspecialchars($portalHeaderSearchPlaceholder, ENT_QUOTES, 'UTF-8') ?>"
            autocomplete="off">
    </form>

    <div class="portal-header-utilities">
        <span class="portal-header-utility portal-header-notification" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path>
                <path d="M10 21h4"></path>
            </svg>
        </span>
        <button class="portal-header-utility portal-header-theme" id="portal-theme-toggle"
            type="button" data-shrcms-theme-toggle aria-label="Switch to dark mode"
            aria-pressed="false" title="Switch to dark mode">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20.2 15.1A8.5 8.5 0 0 1 8.9 3.8 8.6 8.6 0 1 0 20.2 15.1Z"></path>
            </svg>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden>
                <circle cx="12" cy="12" r="4"></circle>
                <path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"></path>
            </svg>
        </button>
        <span class="portal-header-utility portal-header-clock" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="9"></circle>
                <path d="M12 7v5l3 2"></path>
            </svg>
        </span>
    </div>

    <?php if ($portalHeaderProfileHref !== null): ?>
        <a class="portal-header-avatar" href="<?= htmlspecialchars($portalHeaderProfileHref, ENT_QUOTES, 'UTF-8') ?>"
            aria-label="Open your student profile">
            <?php if ($portalHeaderPhoto !== ''): ?>
                <img src="<?= htmlspecialchars($portalHeaderPhoto, ENT_QUOTES, 'UTF-8') ?>"
                    alt="<?= htmlspecialchars($portalHeaderName, ENT_QUOTES, 'UTF-8') ?> profile photo">
            <?php else: ?>
                <span aria-hidden="true"><?= htmlspecialchars(strtoupper(substr($portalHeaderName, 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
            <?php endif; ?>
        </a>
    <?php else: ?>
        <span class="portal-header-avatar" role="img"
            aria-label="Signed in as <?= htmlspecialchars($portalHeaderName, ENT_QUOTES, 'UTF-8') ?>">
            <span aria-hidden="true"><?= htmlspecialchars(strtoupper(mb_substr($portalHeaderName, 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
        </span>
    <?php endif; ?>
</div>
<script src="../../js/shrcms-theme.js?v=20261203-unified-dark" defer></script>
