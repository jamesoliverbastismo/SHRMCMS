<?php
session_start();

if (!empty($_SESSION['must_change_password'])) {
    header('Location: ../change_initial_password.php');
    exit();
}

require_once __DIR__ . '/../rbac_audit.php';
rbacRequireRole(['Staff'], '../login.php');

if (
    !isset($_SESSION['admin_logged_in']) ||
    $_SESSION['admin_logged_in'] !== true ||
    ($_SESSION['user_role'] ?? '') !== 'Staff'
) {
    header('Location: ../login.php');
    exit();
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/staff_profile_photo.php';
$conn->set_charset('utf8mb4');

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$staffId = currentStaffProfileId();
$stmt = $conn->prepare(
    'SELECT staff_id_no, fullname, role, email, id_document, created_at
     FROM staff WHERE id = ? LIMIT 1'
);
if (!$stmt) {
    error_log('Staff profile lookup prepare failed: ' . $conn->error);
    http_response_code(500);
    exit('Unable to load your staff profile.');
}
$stmt->bind_param('i', $staffId);
if (!$stmt->execute()) {
    error_log('Staff profile lookup failed: ' . $stmt->error);
    http_response_code(500);
    exit('Unable to load your staff profile.');
}
$staffRecord = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$staffRecord) {
    http_response_code(404);
    exit('Staff profile not found.');
}

$username = (string)$staffRecord['fullname'];
$message = trim((string)($_GET['message'] ?? ''));
$messageType = ($_GET['type'] ?? '') === 'error' ? 'error' : 'success';

if (empty($_SESSION['staff_profile_photo_csrf'])) {
    $_SESSION['staff_profile_photo_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['staff_profile_photo_csrf'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        $message = 'Invalid form submission. Please refresh and try again.';
        $messageType = 'error';
    } else {
        $uploadError = '';
        $photoFile = $_FILES['profile_photo'] ?? [];
        if (
            is_array($photoFile) &&
            saveStaffProfilePhoto($photoFile, $staffId, $uploadError)
        ) {
            header('Location: staff_profile.php?message=' . urlencode('Profile photo updated successfully.'));
            exit();
        }
        $message = $uploadError !== '' ? $uploadError : 'The profile photo upload is invalid.';
        $messageType = 'error';
    }
}

$profilePhotoUrl = staffProfilePhotoUrl();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | SHRCMS</title>
    <link rel="stylesheet" href="../../css/Shared/style.css?v=20261122-steady-buttons">
    <link rel="stylesheet" href="../../css/Staff/staff-dashboard.css?v=20261203-staff-profile-page-offset">
    <link rel="stylesheet" href="../../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="../../css/Staff/staff-portal-theme.css?v=20261203-staff-profile-header-inset">
    <script src="../../node_modules/sweetalert2/dist/sweetalert2.all.min.js" defer></script>
    <script src="../../js/sweetalert-confirm.js" defer></script>
    <script src="../../js/staff-dashboard.js?v=20261201-staff-header-controls" defer></script>
</head>
<body class="staff-dashboard-body">
    <aside class="staff-sidebar">
        <a href="staff_dashboard.php" class="staff-brand">
            <img src="../../image/logo2.png" alt="SHRCMS Logo">
            <div><h2>SHRCMS</h2><p>Student Health Record</p></div>
        </a>
        <p class="sidebar-label">STAFF MENU</p>
        <nav class="staff-nav">
            <a href="staff_dashboard.php"><span><img class="ui-icon" src="../../image/icon-dashboard.svg" alt="" aria-hidden="true"></span> Dashboard</a>
            <a href="clinic_consultation.php"><span><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span> Clinic Consultation</a>
            <a href="student_profiles.php"><span><img class="ui-icon" src="../../image/icon-student.svg" alt="" aria-hidden="true"></span> Student Profiles</a>
            <a href="clinic_operations.php?view=passes"><span><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></span> Clinic Passes</a>
            <a href="health_documentation.php"><span><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></span> Health Documentation</a>
            <a href="medical_examinations.php"><span><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span> Medical Examinations</a>
            <a href="scan_medical_certificate.php"><span><img class="ui-icon" src="../../image/icon-certificate.svg" alt="" aria-hidden="true"></span> Verify Certificate</a>
            <a href="medicine_inventory.php"><span><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span> Medicine Inventory</a>
            <p class="sidebar-label">REPORTS</p>
            <a href="clinic_reports.php"><span><img class="ui-icon" src="../../image/icon-reports.svg" alt="" aria-hidden="true"></span> Clinic Reports</a>
            <a href="staff_profile.php" class="active" aria-current="page"><span><img class="ui-icon" src="../../image/icon-profile.svg" alt="" aria-hidden="true"></span> My Profile</a>
            <?php require __DIR__ . '/sidebar-profile.php'; ?>
            <a href="../logout.php" class="logout-link" onclick="return confirm('Are you sure you want to log out?');"><span><img class="ui-icon" src="../../image/icon-logout.svg" alt="" aria-hidden="true"></span> Logout</a>
        </nav>
    </aside>

    <main class="staff-main staff-profile-page">
        <div class="staff-profile-shell">
            <header class="staff-header">
                <div>
                    <p class="staff-page-breadcrumb">
                        <span>Pages</span>
                        <span aria-hidden="true">/</span>
                        <span aria-current="page">My Profile</span>
                    </p>
                    <h1>My Profile</h1>
                </div>
                <?php require __DIR__ . '/staff-header-controls.php'; ?>
            </header>

            <section class="staff-profile-photo-panel">
                <h2>Staff Profile Photo</h2>
                <p>Upload a JPG, PNG, or WebP photo up to 5 MB. It will appear across your staff pages.</p>
                <?php if ($message !== ''): ?>
                    <div class="staff-profile-photo-alert <?= $messageType === 'error' ? 'is-error' : '' ?>" role="<?= $messageType === 'error' ? 'alert' : 'status' ?>">
                        <?= e($message) ?>
                    </div>
                <?php endif; ?>
                <div class="staff-profile-photo-content">
                    <div class="staff-profile-photo-preview">
                        <?php if ($profilePhotoUrl !== null): ?>
                            <img src="<?= e($profilePhotoUrl) ?>" alt="Current profile photo">
                        <?php else: ?>
                            <span class="staff-avatar-fallback" aria-hidden="true"><?= e(strtoupper(substr($username, 0, 1))) ?></span>
                        <?php endif; ?>
                    </div>
                    <form class="staff-profile-photo-form" method="POST" action="staff_profile.php" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="file" name="profile_photo"
                               accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                               aria-label="Choose a profile photo" required>
                        <button type="submit" class="staff-profile-photo-button">Upload Photo</button>
                    </form>
                </div>
            </section>

            <section class="staff-profile-photo-panel staff-profile-information">
                <h2>My Information</h2>
                <p>These details are managed by your administrator.</p>
                <dl class="staff-profile-information-grid">
                    <div>
                        <dt>Full Name</dt>
                        <dd><?= e($staffRecord['fullname']) ?></dd>
                    </div>
                    <div>
                        <dt>Staff ID</dt>
                        <dd><?= e($staffRecord['staff_id_no'] ?: 'Not provided') ?></dd>
                    </div>
                    <div>
                        <dt>Account Role</dt>
                        <dd><?= e($staffRecord['role']) ?></dd>
                    </div>
                    <div>
                        <dt>Email Address</dt>
                        <dd><?= e($staffRecord['email'] ?: 'Not provided') ?></dd>
                    </div>
                    <div class="staff-profile-information-document">
                        <dt>ID / Credential Document</dt>
                        <dd>
                            <?php if (!empty($staffRecord['id_document'])): ?>
                                <a href="../../<?= e($staffRecord['id_document']) ?>" target="_blank" rel="noopener noreferrer">
                                    View uploaded document
                                </a>
                            <?php else: ?>
                                Not provided
                            <?php endif; ?>
                        </dd>
                    </div>
                    <div>
                        <dt>Account Created</dt>
                        <dd><?= e(date('M j, Y', strtotime((string)$staffRecord['created_at']))) ?></dd>
                    </div>
                </dl>
            </section>
        </div>
    </main>
</body>
</html>
<?php $conn->close(); ?>
