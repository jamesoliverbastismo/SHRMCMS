
<?php
session_start();

if (
    !isset($_SESSION['admin_logged_in']) ||
    $_SESSION['admin_logged_in'] !== true
) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../rbac_audit.php';
require_once __DIR__ . '/admin_profile_photo.php';
rbacRequireRole(['Administrator'], '../login.php');
$conn->set_charset('utf8mb4');

function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$username = $_SESSION['admin_username'] ?? 'Administrator';
$adminProfilePhotoUrl = adminProfilePhotoUrl();
$adminProfileInitials = adminProfileInitials($username);
$message = '';
$messageType = 'success';
$profilePhotoCsrfToken = $_SESSION['admin_profile_photo_csrf'] ?? '';
if (!is_string($profilePhotoCsrfToken) || $profilePhotoCsrfToken === '') {
    $profilePhotoCsrfToken = bin2hex(random_bytes(32));
    $_SESSION['admin_profile_photo_csrf'] = $profilePhotoCsrfToken;
}

$defaults = [
    'system_name' => 'SHRCMS',
    'school_name' => 'My School',
    'primary_color' => '#1454bd',
    'sidebar_color' => '#08285e',
    'records_per_page' => 10,
    'date_format' => 'M d, Y',
    'confirm_delete' => 1
];

// Ensure the default settings row exists.
$conn->query(
    "INSERT IGNORE INTO system_settings (id) VALUES (1)"
);

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'upload_admin_profile_photo'
) {
    $submittedToken = $_POST['profile_photo_csrf'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($profilePhotoCsrfToken, $submittedToken)) {
        $message = 'Invalid profile photo submission. Please refresh and try again.';
        $messageType = 'error';
    } else {
        $adminId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
        $uploadError = '';
        if ($adminId === false || $adminId === null || $adminId < 1) {
            $message = 'Unable to identify the administrator account.';
            $messageType = 'error';
        } elseif (saveAdminProfilePhoto($_FILES['admin_profile_photo'] ?? [], $adminId, $uploadError)) {
            $message = 'Profile photo updated successfully.';
            $adminProfilePhotoUrl = adminProfilePhotoUrl();
        } else {
            $message = $uploadError;
            $messageType = 'error';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $systemName = trim($_POST['system_name'] ?? '');
    $schoolName = trim($_POST['school_name'] ?? '');
    $primaryColor = $_POST['primary_color'] ?? '';
    $sidebarColor = $_POST['sidebar_color'] ?? '';
    $recordsPerPage = filter_var(
        $_POST['records_per_page'] ?? null,
        FILTER_VALIDATE_INT
    );
    $dateFormat = $_POST['date_format'] ?? '';
    $confirmDelete = isset($_POST['confirm_delete']) ? 1 : 0;

    $validDateFormats = ['M d, Y', 'Y-m-d', 'd/m/Y'];
    $validPageSizes = [5, 10, 25, 50];

    if (
        $systemName === '' ||
        mb_strlen($systemName) > 150 ||
        $schoolName === '' ||
        mb_strlen($schoolName) > 150
    ) {
        $message = 'Enter a system name and school name within 150 characters.';
        $messageType = 'error';
    } elseif (
        !preg_match('/^#[0-9a-fA-F]{6}$/', $primaryColor) ||
        !preg_match('/^#[0-9a-fA-F]{6}$/', $sidebarColor)
    ) {
        $message = 'Please choose valid colors.';
        $messageType = 'error';
    } elseif (
        !in_array($recordsPerPage, $validPageSizes, true) ||
        !in_array($dateFormat, $validDateFormats, true)
    ) {
        $message = 'Please select valid display settings.';
        $messageType = 'error';
    } else {
        $stmt = $conn->prepare(
            'UPDATE system_settings
             SET system_name = ?,
                 school_name = ?,
                 primary_color = ?,
                 sidebar_color = ?,
                 records_per_page = ?,
                 date_format = ?,
                 confirm_delete = ?
             WHERE id = 1'
        );

        $stmt->bind_param(
            'ssssisi',
            $systemName,
            $schoolName,
            $primaryColor,
            $sidebarColor,
            $recordsPerPage,
            $dateFormat,
            $confirmDelete
        );

        if ($stmt->execute()) {
            $message = 'System settings saved successfully.';
        } else {
            $message = 'Unable to save settings. Please try again.';
            $messageType = 'error';
        }

        $stmt->close();
    }
}

$result = $conn->query(
    'SELECT system_name, school_name, primary_color, sidebar_color,
            records_per_page, date_format, confirm_delete, updated_at
     FROM system_settings WHERE id = 1'
);

$settings = $result
    ? array_merge($defaults, $result->fetch_assoc() ?: [])
    : $defaults;

$settings['confirm_delete'] = (int)$settings['confirm_delete'];
$settings['records_per_page'] = (int)$settings['records_per_page'];

// Preview colors on this page.
$primaryColor = $settings['primary_color'];
$sidebarColor = $settings['sidebar_color'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings | SHRCMS</title>
    <link rel="stylesheet" href="../../css/Shared/style.css?v=20261122-steady-buttons">
    <link rel="stylesheet" href="../../css/Admin/admin-dashboard.css?v=20261122-admin-page-subtitles">

    <style>
        :root {
            --admin-primary: <?= e($primaryColor) ?>;
            --admin-sidebar: <?= e($sidebarColor) ?>;
        }
    </style>
    <link rel="stylesheet" href="../../css/Admin/system-settings.css?v=20261128-admin-profile-photo">
    <link rel="stylesheet" href="../../css/Shared/portal-page-shell.css?v=20261127-role-menu-labels">
    <link rel="stylesheet" href="../../css/Admin/admin-header.css?v=20261201-shared-admin-header">
    <link rel="stylesheet" href="../../css/Admin/admin-cards.css?v=20261201-sidebar-states">
    <link rel="stylesheet" href="../../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <script src="../../node_modules/sweetalert2/dist/sweetalert2.all.min.js" defer></script>
    <script src="../../js/sweetalert-confirm.js" defer></script>
    <script src="../../js/admin-dashboard-theme.js?v=20261201-shared-admin-header" defer></script>
</head>

<body class="admin-dashboard-body">

<aside class="admin-sidebar">
    <div class="admin-sidebar-brand">
        <img src="../../image/logo2.png" alt="SHRCMS Logo">
        <div>
            <h3>SHRCMS</h3>
            <p>Student Health Record &amp; Clinic Management</p>
        </div>
    </div>

    <nav aria-label="Administrator navigation">
        <p class="admin-nav-label">ADMIN MENU</p>
        <a href="admin_dashboard.php"><img class="ui-icon" src="../../image/icon-dashboard.svg?v=20261201-grid-icon" alt="" aria-hidden="true"> Dashboard</a>
        <a href="user_management.php"><img class="ui-icon" src="../../image/icon-users.svg" alt="" aria-hidden="true"> User Accounts</a>
        <a href="staff_management.php"><img class="ui-icon" src="../../image/icon-staff.svg" alt="" aria-hidden="true"> Staff Management</a>
        <a href="system_reports.php"><img class="ui-icon" src="../../image/icon-reports.svg" alt="" aria-hidden="true"> System Reports</a>
        <a href="system_settings.php" class="active" aria-current="page"><img class="ui-icon" src="../../image/icon-settings.svg" alt="" aria-hidden="true"> Security &amp; Settings</a>
        <?php require __DIR__ . '/sidebar-profile.php'; ?>
        <a href="../logout.php" class="logout-link"
           onclick="return confirm('Are you sure you want to log out?');">
            <img class="ui-icon" src="../../image/icon-logout.svg" alt="" aria-hidden="true"> Logout
        </a>
    </nav>
</aside>

<main class="admin-main-content">
    <?php
    $adminHeaderTitle = 'System Settings';
    require __DIR__ . '/admin_header.php';
    ?>

    <div class="admin-dashboard-container settings-content">
        <?php if ($message !== ''): ?>
            <div class="settings-alert <?= $messageType === 'error' ? 'error' : '' ?>">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <section class="settings-panel">
            <h3>Admin Profile Photo</h3>
            <p>Upload a JPG, PNG, or WebP image up to 5 MB. It will appear across admin pages.</p>
            <div class="profile-photo-panel">
                <?php if ($adminProfilePhotoUrl !== null): ?>
                    <img class="profile-photo-preview" src="<?= e($adminProfilePhotoUrl) ?>"
                         alt="<?= e($username) ?> profile photo preview">
                <?php else: ?>
                    <span class="profile-photo-preview admin-profile-avatar" aria-hidden="true">
                        <?= e($adminProfileInitials) ?>
                    </span>
                <?php endif; ?>
                <form class="profile-photo-form" method="POST" action="system_settings.php"
                      enctype="multipart/form-data">
                    <input type="hidden" name="action" value="upload_admin_profile_photo">
                    <input type="hidden" name="profile_photo_csrf"
                           value="<?= e($profilePhotoCsrfToken) ?>">
                    <input type="file" name="admin_profile_photo"
                           accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                    <button type="submit" class="settings-button">Upload Photo</button>
                </form>
            </div>
        </section>

        <form method="POST" action="system_settings.php">
            <section class="settings-panel">
                <h3>General Information</h3>
                <p>Set the names displayed in your system.</p>

                <div class="settings-grid">
                    <div class="settings-field">
                        <label for="system_name">System Name</label>
                        <input type="text" id="system_name" name="system_name"
                               maxlength="150" required
                               value="<?= e($settings['system_name']) ?>">
                    </div>

                    <div class="settings-field">
                        <label for="school_name">School Name</label>
                        <input type="text" id="school_name" name="school_name"
                               maxlength="150" required
                               value="<?= e($settings['school_name']) ?>">
                    </div>
                </div>
            </section>

            <section class="settings-panel">
                <h3>Appearance</h3>
                <p>Customize the colors used in the admin dashboard.</p>

                <div class="settings-grid">
                    <div class="settings-field">
                        <label for="primary_color">Primary Color</label>
                        <input type="color" id="primary_color"
                               name="primary_color"
                               value="<?= e($settings['primary_color']) ?>">
                        <small>Used for primary buttons and active navigation.</small>
                    </div>

                    <div class="settings-field">
                        <label for="sidebar_color">Sidebar Color</label>
                        <input type="color" id="sidebar_color"
                               name="sidebar_color"
                               value="<?= e($settings['sidebar_color']) ?>">
                        <small>Changes the admin sidebar background.</small>
                    </div>
                </div>

                <div class="settings-preview">
                    <div class="preview-swatch" id="primaryPreview"
                         style="background: <?= e($settings['primary_color']) ?>"></div>
                    <div class="preview-swatch" id="sidebarPreview"
                         style="background: <?= e($settings['sidebar_color']) ?>"></div>
                    <div class="preview-text">
                        <strong>Color preview</strong><br>
                        First swatch: primary color. Second swatch: sidebar color.
                    </div>
                </div>
            </section>

            <section class="settings-panel">
                <h3>Display Preferences</h3>
                <p>Choose how records and dates should be displayed.</p>

                <div class="settings-grid">
                    <div class="settings-field">
                        <label for="records_per_page">Records Per Page</label>
                        <select id="records_per_page" name="records_per_page">
                            <?php foreach ([5, 10, 25, 50] as $number): ?>
                                <option value="<?= $number ?>"
                                    <?= $settings['records_per_page'] === $number ? 'selected' : '' ?>>
                                    <?= $number ?> records
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small>Pages must read this setting to apply it to their tables.</small>
                    </div>

                    <div class="settings-field">
                        <label for="date_format">Date Format</label>
                        <select id="date_format" name="date_format">
                            <option value="M d, Y"
                                <?= $settings['date_format'] === 'M d, Y' ? 'selected' : '' ?>>
                                Oct 17, 2026
                            </option>
                            <option value="Y-m-d"
                                <?= $settings['date_format'] === 'Y-m-d' ? 'selected' : '' ?>>
                                2026-10-17
                            </option>
                            <option value="d/m/Y"
                                <?= $settings['date_format'] === 'd/m/Y' ? 'selected' : '' ?>>
                                17/10/2026
                            </option>
                        </select>
                        <small>Pages must use this setting when formatting dates.</small>
                    </div>
                </div>

                <div style="margin-top: 22px;">
                    <label class="settings-checkbox">
                        <input type="checkbox" name="confirm_delete" value="1"
                            <?= $settings['confirm_delete'] === 1 ? 'checked' : '' ?>>
                        <span>
                            <strong>Confirm before deleting records</strong><br>
                            Ask for confirmation before a delete action, where supported.
                        </span>
                    </label>
                </div>
            </section>

            <div class="settings-actions">
                <button type="submit" class="settings-button">
                    Save Settings
                </button>

                <a href="admin_dashboard.php"
                   class="settings-button secondary">
                    Back to Dashboard
                </a>
            </div>
        </form>
    </div>
</main>

<script>
    const primaryInput = document.getElementById('primary_color');
    const sidebarInput = document.getElementById('sidebar_color');

    primaryInput.addEventListener('input', function () {
        document.getElementById('primaryPreview').style.background = this.value;
    });

    sidebarInput.addEventListener('input', function () {
        document.getElementById('sidebarPreview').style.background = this.value;
    });
</script>

</body>
</html>

<?php
$conn->close();
?>
