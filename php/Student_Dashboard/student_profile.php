<?php
session_start();
require_once __DIR__ . '/student_helper.php';
require_once __DIR__ . '/student_profile_photo.php';
requireStudentSession();

require_once __DIR__ . '/../db.php';
$conn->set_charset('utf8mb4');

$username = $_SESSION['admin_username'] ?? 'Student';
$userId = (int)($_SESSION['user_id'] ?? 0);
$studentIdNo = trim((string)($_SESSION['student_id_no'] ?? ''));
$sessionEmail = trim((string)($_SESSION['email'] ?? ''));

$student = findLinkedStudent(
    $conn,
    $userId,
    $studentIdNo,
    $sessionEmail,
    'id, student_id_no, fullname, age, gender, course_year, contact, email, created_at'
);

if ($student) {
    $username = $student['fullname'];
}

if (empty($_SESSION['student_profile_photo_csrf'])) {
    $_SESSION['student_profile_photo_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['student_profile_photo_csrf'];

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'upload_profile_photo'
) {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $message = '';
    $messageType = 'error';

    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        $message = 'Invalid form submission. Please refresh and try again.';
    } elseif (!$student) {
        $message = 'Your account is not linked to a student profile.';
    } else {
        $uploadError = '';
        $photoFile = $_FILES['profile_photo'] ?? [];
        if (
            is_array($photoFile) &&
            saveStudentProfilePhoto(
                $conn,
                $photoFile,
                $userId,
                (string)$student['student_id_no'],
                $uploadError
            )
        ) {
            header('Location: student_profile.php?message=' . urlencode('Profile photo updated successfully.'));
            exit();
        }
        $message = $uploadError !== '' ? $uploadError : 'The profile photo upload is invalid.';
    }
} else {
    $message = trim((string)($_GET['message'] ?? ''));
    $messageType = ($_GET['type'] ?? '') === 'error' ? 'error' : 'success';
}

$profilePhotoUrl = studentProfilePhotoUrl(
    $conn,
    $userId,
    $student ? (string)$student['student_id_no'] : ''
);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | SHRCMS</title>
    <link rel="stylesheet" href="../../css/Student/student-dashboard.css?v=20261204-student-info-grid-v2">
    <link rel="stylesheet" href="../../css/Shared/portal-page-shell.css?v=20261204-profile-header-text-only">
    <link rel="stylesheet" href="../../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <script src="../../node_modules/sweetalert2/dist/sweetalert2.all.min.js" defer></script>
    <script src="../../js/sweetalert-confirm.js" defer></script>
</head>

<body class="student-dashboard-body">
    <div class="student-layout">

        <!-- SIDEBAR -->
        <aside class="student-sidebar">
            <div class="student-brand">
                <img src="../../image/logo2.png" alt="SHRCMS Logo">
                <div class="student-brand-text">
                    <strong>SHRCMS</strong>
                    <span>Student Health Record</span>
                </div>
            </div>

            <nav class="student-navigation">
                <p class="student-nav-label">STUDENT MENU</p>

                <a href="student_dashboard.php" class="student-nav-link">
                    <span class="nav-icon"><img class="ui-icon" src="../../image/icon-dashboard.svg" alt="" aria-hidden="true"></span>
                    <span>Dashboard</span>
                </a>

                <a href="student_health_records.php" class="student-nav-link">
                    <span class="nav-icon"><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></span>
                    <span>My Health Records</span>
                </a>

                <a href="student_visit_history.php" class="student-nav-link">
                    <span class="nav-icon"><img class="ui-icon" src="../../image/icon-clock.svg" alt="" aria-hidden="true"></span>
                    <span>Clinic Visit History</span>
                </a>

                <a href="student_medical_certificate.php" class="student-nav-link">
                    <span class="nav-icon"><img class="ui-icon" src="../../image/icon-certificate.svg" alt="" aria-hidden="true"></span>
                    <span>Medical Certificate</span>
                </a>

                <a href="student_profile.php" class="student-nav-link active">
                    <span class="nav-icon"><img class="ui-icon" src="../../image/icon-profile.svg" alt="" aria-hidden="true"></span>
                    <span>My Profile</span>
                </a>
            </nav>

            <div class="student-sidebar-bottom">
                <?php require __DIR__ . '/sidebar-profile.php'; ?>
                <a href="../logout.php" class="student-nav-link student-logout" onclick="return confirm('Are you sure you want to log out?');">
                    <span class="nav-icon"><img class="ui-icon" src="../../image/icon-logout.svg" alt="" aria-hidden="true"></span>
                    <span>Log Out</span>
                </a>
            </div>
        </aside>

        <!-- MAIN CONTENT -->
        <main class="student-main">
            <header class="student-header">
                <div class="student-header-title">
                    <nav class="portal-page-breadcrumb" aria-label="Breadcrumb">
                        <span>Pages</span><span aria-hidden="true">/</span><span aria-current="page">My Profile</span>
                    </nav>
                    <h1>My Profile</h1>
                </div>

                <?php $portalHeaderRole = 'student'; require __DIR__ . '/../Shared/portal-header-controls.php'; ?>
            </header>

            <section class="student-content">

                <?php if ($message !== ''): ?>
                    <div style="padding: 12px; border-radius: 6px; margin-bottom: 20px; background: <?= $messageType === 'error' ? '#fee2e2' : '#dcfce7' ?>; color: <?= $messageType === 'error' ? '#dc2626' : '#166534' ?>;">
                        <?= e($message) ?>
                    </div>
                <?php endif; ?>

                <?php if ($student): ?>
                    <section class="student-panel student-profile-photo-panel">
                        <h2>Student Profile Photo</h2>
                        <p>Upload a JPG, PNG, or WebP photo up to 5 MB. It will appear across your student pages.</p>
                        <div class="student-profile-photo-content">
                            <div class="student-profile-photo-preview">
                                <?php if ($profilePhotoUrl !== null): ?>
                                    <img src="<?= e($profilePhotoUrl) ?>" alt="Current profile photo">
                                <?php else: ?>
                                    <img src="../../image/icon-profile.svg" alt="" aria-hidden="true">
                                <?php endif; ?>
                            </div>
                            <form class="student-profile-photo-form" method="POST"
                                  action="student_profile.php" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="action" value="upload_profile_photo">
                                <input type="file" id="profile_photo" name="profile_photo"
                                       accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                       aria-label="Choose a profile photo" required>
                                <button type="submit" class="student-profile-photo-button">Upload Photo</button>
                            </form>
                        </div>
                    </section>
                <?php endif; ?>

                <section class="student-profile-information">
                    <div class="student-profile-information-content">
                        <div class="student-profile-information-heading">
                            <div>
                                <h2>Student Profile Information</h2>
                                <p>Your official records stored in the clinic management system.</p>
                            </div>
                        </div>

                        <?php if ($student): ?>
                            <div class="student-details-grid">
                                <div class="student-detail">
                                    <span>Student ID Number</span>
                                    <strong><?= e($student['student_id_no']) ?></strong>
                                </div>

                                <div class="student-detail">
                                    <span>Full Name</span>
                                    <strong><?= e($student['fullname']) ?></strong>
                                </div>

                                <div class="student-detail">
                                    <span>Email Address</span>
                                    <strong><?= e($student['email'] ?: 'Not provided') ?></strong>
                                </div>

                                <div class="student-detail">
                                    <span>Age</span>
                                    <strong><?= $student['age'] !== null && $student['age'] !== '' ? e($student['age']) : 'Not provided' ?></strong>
                                </div>

                                <div class="student-detail">
                                    <span>Gender</span>
                                    <strong><?= e($student['gender'] ?: 'Not provided') ?></strong>
                                </div>

                                <div class="student-detail">
                                    <span>Course / Year / Grade</span>
                                    <strong><?= e($student['course_year'] ?: 'Not provided') ?></strong>
                                </div>

                                <div class="student-detail">
                                    <span>Contact Number</span>
                                    <strong><?= e($student['contact'] ?: 'Not provided') ?></strong>
                                </div>

                                <div class="student-detail">
                                    <span>Record Registered</span>
                                    <strong><?= !empty($student['created_at']) ? e(date('M d, Y', strtotime($student['created_at']))) : '—' ?></strong>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="student-empty" style="padding: 40px; text-align: center;">
                                <span class="student-empty-icon" style="font-size: 3rem;"><img class="ui-icon" src="../../image/icon-profile.svg" alt="" aria-hidden="true"></span>
                                <strong>Student profile not found</strong>
                                <p>Your user account is not yet linked to a student record. Please contact the clinic administrator.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

            </section>
        </main>

    </div>
</body>

</html>
<?php
$conn->close();
?>