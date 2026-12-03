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
    'id, student_id_no, fullname'
);
$profilePhotoUrl = studentProfilePhotoUrl(
    $student ? (string)$student['student_id_no'] : ''
);
$records = [];
$medicalExaminationRecords = [];
$errorMessage = '';
$search = is_string($_GET['search'] ?? null)
    ? mb_substr(trim($_GET['search']), 0, 100)
    : '';

if ($student) {
    $username = $student['fullname'];
    $studentIdNo = (string)$student['student_id_no'];

    if ($search !== '') {
        $searchTerm = '%' . $search . '%';

        $stmt = $conn->prepare(
            'SELECT
                id,
                examination_date,
                height_cm,
                weight_kg,
                temperature,
                blood_pressure,
                findings,
                remarks,
                recorded_by
             FROM health_documentation
             WHERE student_id_no = ?
               AND (
                    CAST(examination_date AS CHAR) LIKE ?
                    OR CAST(findings AS CHAR) LIKE ?
                    OR CAST(remarks AS CHAR) LIKE ?
                    OR CAST(recorded_by AS CHAR) LIKE ?
               )
             ORDER BY examination_date DESC, id DESC'
        );

        if ($stmt) {
            $stmt->bind_param(
                'sssss',
                $studentIdNo,
                $searchTerm,
                $searchTerm,
                $searchTerm,
                $searchTerm
            );
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $records[] = $row;
            }
            $stmt->close();
        } else {
            $errorMessage = 'Unable to retrieve health records.';
        }
    } else {
        $stmt = $conn->prepare(
            'SELECT
                id,
                examination_date,
                height_cm,
                weight_kg,
                temperature,
                blood_pressure,
                findings,
                remarks,
                recorded_by
             FROM health_documentation
             WHERE student_id_no = ?
             ORDER BY examination_date DESC, id DESC'
        );

        if ($stmt) {
            $stmt->bind_param('s', $studentIdNo);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $records[] = $row;
            }
            $stmt->close();
        } else {
            $errorMessage = 'Unable to retrieve health records.';
        }
    }

    $medicalExaminationStmt = $conn->prepare(
        'SELECT
            id,
            examination_date,
            academic_year,
            height_cm,
            weight_kg,
            temperature,
            blood_pressure
         FROM medical_examinations
         WHERE student_id = ?
           AND (
                ? = \'\'
                OR CAST(examination_date AS CHAR) LIKE ?
                OR COALESCE(academic_year, \'\') LIKE ?
           )
         ORDER BY examination_date DESC, id DESC'
    );

    if ($medicalExaminationStmt) {
        $studentDatabaseId = (int)$student['id'];
        $searchTerm = '%' . $search . '%';
        $medicalExaminationStmt->bind_param(
            'isss',
            $studentDatabaseId,
            $search,
            $searchTerm,
            $searchTerm
        );
        $medicalExaminationStmt->execute();
        $medicalExaminationResult = $medicalExaminationStmt->get_result();
        while ($record = $medicalExaminationResult->fetch_assoc()) {
            $medicalExaminationRecords[] = $record;
        }
        $medicalExaminationStmt->close();
    } else {
        error_log('Unable to prepare student medical examination query: ' . $conn->error);
        $errorMessage = 'Unable to retrieve medical examination records.';
    }
} else {
    $errorMessage =
        'Your student account is not linked to a student health profile. '
        . 'Please contact the clinic staff or administrator.';
}

$totalRecords = count($records) + count($medicalExaminationRecords);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Health Records | SHRCMS</title>
    <link rel="stylesheet" href="../../css/Student/student-dashboard.css?v=20261201-role-theme-apply">
    <link rel="stylesheet" href="../../css/Student/student-health-records.css">
    <link rel="stylesheet" href="../../css/Shared/portal-page-shell.css?v=20261201-toolbar-search-fix">
    <link rel="stylesheet" href="../../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <script src="../../node_modules/sweetalert2/dist/sweetalert2.all.min.js" defer></script>
    <script src="../../js/sweetalert-confirm.js" defer></script>
</head>

<body class="student-dashboard-body">

    <div class="student-layout">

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

                <a href="student_health_records.php"
                    class="student-nav-link active">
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

                <a href="student_profile.php" class="student-nav-link">
                    <span class="nav-icon"><img class="ui-icon" src="../../image/icon-profile.svg" alt="" aria-hidden="true"></span>
                    <span>My Profile</span>
                </a>
            </nav>

            <div class="student-sidebar-bottom">
                <?php require __DIR__ . '/sidebar-profile.php'; ?>
                <a href="../logout.php"
                    class="student-nav-link student-logout"
                    onclick="return confirm('Are you sure you want to log out?');">
                    <span class="nav-icon"><img class="ui-icon" src="../../image/icon-logout.svg" alt="" aria-hidden="true"></span>
                    <span>Log Out</span>
                </a>
            </div>

        </aside>

        <main class="student-main">

            <header class="student-header">
                <div class="student-header-title">
                    <nav class="portal-page-breadcrumb" aria-label="Breadcrumb">
                        <span>Pages</span><span aria-hidden="true">/</span><span aria-current="page">Health Records</span>
                    </nav>
                    <h1>My Health Records</h1>
                    <p>View your recorded physical examinations and health information.</p>
                </div>

                <?php $portalHeaderRole = 'student'; require __DIR__ . '/../Shared/portal-header-controls.php'; ?>
            </header>

            <section class="student-content">

                <?php if ($errorMessage !== ''): ?>
                    <div class="health-record-notice" role="alert">
                        <?= e($errorMessage) ?>
                    </div>
                <?php endif; ?>

                <?php if ($student): ?>

                    <section class="student-welcome">
                        <div class="student-welcome-text">
                            <span class="student-eyebrow">STUDENT PORTAL</span>
                            <h2>Your Health Information</h2>
                            <p>
                                Review the examination records saved by your
                                campus clinic.
                            </p>

                            <div class="student-id-badge">
                                Student ID:
                                <strong><?= e($student['student_id_no']) ?></strong>
                            </div>
                        </div>

                        <div class="student-welcome-icon">
                            <span><img class="ui-icon" src="../../image/icon-heart.svg" alt="" aria-hidden="true"></span>
                        </div>
                    </section>

                    <div class="student-section-heading">
                        <div>
                            <h2>Health Records Overview</h2>
                            <p>Your recorded physical examinations.</p>
                        </div>
                    </div>

                    <div class="health-records-summary">
                        <span>Total health records</span>
                        <strong><?= number_format($totalRecords) ?></strong>
                    </div>

                    <div class="health-records-toolbar">
                        <form method="GET"
                            action="student_health_records.php"
                            class="health-records-search">

                            <input
                                type="search"
                                name="search"
                                placeholder="Search date, findings, remarks, or academic year..."
                                value="<?= e($search) ?>"
                                aria-label="Search health records">

                            <button type="submit">Search</button>

                            <?php if ($search !== ''): ?>
                                <a href="student_health_records.php">Clear</a>
                            <?php endif; ?>
                        </form>
                    </div>

                    <?php if ($totalRecords > 0): ?>

                        <?php foreach ($records as $record): ?>

                            <article class="health-record-card">

                                <div class="health-record-card-header">
                                    <h3>
                                        Physical Examination
                                        #<?= (int)$record['id'] ?>
                                    </h3>

                                    <span>
                                        <?= !empty($record['examination_date'])
                                            ? e(date(
                                                'F d, Y',
                                                strtotime($record['examination_date'])
                                            ))
                                            : 'Date not recorded' ?>
                                    </span>
                                </div>

                                <div class="health-measurements">

                                    <div class="health-measurement">
                                        <span>Height</span>
                                        <strong>
                                            <?= $record['height_cm'] !== null
                                                && $record['height_cm'] !== ''
                                                ? e($record['height_cm']) . ' cm'
                                                : 'Not recorded' ?>
                                        </strong>
                                    </div>

                                    <div class="health-measurement">
                                        <span>Weight</span>
                                        <strong>
                                            <?= $record['weight_kg'] !== null
                                                && $record['weight_kg'] !== ''
                                                ? e($record['weight_kg']) . ' kg'
                                                : 'Not recorded' ?>
                                        </strong>
                                    </div>

                                    <div class="health-measurement">
                                        <span>Temperature</span>
                                        <strong>
                                            <?= $record['temperature'] !== null
                                                && $record['temperature'] !== ''
                                                ? e($record['temperature']) . ' °C'
                                                : 'Not recorded' ?>
                                        </strong>
                                    </div>

                                    <div class="health-measurement">
                                        <span>Blood Pressure</span>
                                        <strong>
                                            <?= e($record['blood_pressure'] ?: 'Not recorded') ?>
                                        </strong>
                                    </div>

                                </div>

                                <div class="health-record-details">

                                    <div class="health-record-detail">
                                        <span>Examination Findings</span>
                                        <p><?= e($record['findings'] ?: 'No findings recorded.') ?></p>
                                    </div>

                                    <div class="health-record-detail">
                                        <span>Remarks</span>
                                        <p><?= e($record['remarks'] ?: 'No remarks recorded.') ?></p>
                                    </div>

                                    <div class="health-record-detail">
                                        <span>Recorded By</span>
                                        <p><?= e($record['recorded_by'] ?: 'Clinic Staff') ?></p>
                                    </div>

                                </div>

                            </article>

                        <?php endforeach; ?>

                        <div class="student-section-heading">
                            <div>
                                <h2>Medical Examinations</h2>
                                <p>Only the examination date and recorded measurements are shown here.</p>
                            </div>
                        </div>

                        <?php if ($medicalExaminationRecords): ?>
                            <?php foreach ($medicalExaminationRecords as $record): ?>
                                <article class="health-record-card">
                                    <div class="health-record-card-header">
                                        <h3>Medical Examination #<?= (int)$record['id'] ?></h3>
                                        <span>
                                            <?= !empty($record['examination_date'])
                                                ? e(date('F d, Y', strtotime($record['examination_date'])))
                                                : 'Date not recorded' ?>
                                            <?php if (!empty($record['academic_year'])): ?>
                                                - Academic Year <?= e($record['academic_year']) ?>
                                            <?php endif; ?>
                                        </span>
                                    </div>

                                    <div class="health-measurements">
                                        <div class="health-measurement">
                                            <span>Height</span>
                                            <strong>
                                                <?= $record['height_cm'] !== null && $record['height_cm'] !== ''
                                                    ? e($record['height_cm']) . ' cm'
                                                    : 'Not recorded' ?>
                                            </strong>
                                        </div>
                                        <div class="health-measurement">
                                            <span>Weight</span>
                                            <strong>
                                                <?= $record['weight_kg'] !== null && $record['weight_kg'] !== ''
                                                    ? e($record['weight_kg']) . ' kg'
                                                    : 'Not recorded' ?>
                                            </strong>
                                        </div>
                                        <div class="health-measurement">
                                            <span>Temperature</span>
                                            <strong>
                                                <?= $record['temperature'] !== null && $record['temperature'] !== ''
                                                    ? e($record['temperature']) . ' °C'
                                                    : 'Not recorded' ?>
                                            </strong>
                                        </div>
                                        <div class="health-measurement">
                                            <span>Blood Pressure</span>
                                            <strong><?= e($record['blood_pressure'] ?: 'Not recorded') ?></strong>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="health-record-empty">
                                <p>No medical examination records are available for this account and search.</p>
                            </div>
                        <?php endif; ?>

                    <?php else: ?>

                        <div class="health-record-empty">
                            <h3>
                                <?= $search !== ''
                                    ? 'No matching health records'
                                    : 'No health records yet' ?>
                            </h3>

                            <p>
                                <?= $search !== ''
                                    ? 'Try another search term or clear your search.'
                                    : 'Your physical examination records will appear here after clinic staff record them.' ?>
                            </p>
                        </div>

                    <?php endif; ?>

                <?php endif; ?>

            </section>

        </main>

    </div>

</body>

</html>

<?php
$conn->close();
?>