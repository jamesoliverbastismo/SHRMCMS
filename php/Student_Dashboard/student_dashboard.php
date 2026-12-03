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
    'id, student_id_no, fullname, age, gender, course_year'
);
$profilePhotoUrl = studentProfilePhotoUrl(
    $student ? (string)$student['student_id_no'] : ''
);

$totalVisits = 0;
$totalHealthRecords = 0;
$todayVisits = 0;
$recentVisits = [];
$databaseMessage = '';
$studentChartData = [
    'labels' => [],
    'visits' => [],
    'healthRecords' => [],
    'error' => '',
];

if ($student) {
    $studentDatabaseId = (int)$student['id'];
    $studentDatabaseIdStr = (string)$studentDatabaseId;
    $studentIdNo = (string)$student['student_id_no'];
    $username = $student['fullname'];

    // Total clinic consultations (supports both numeric students.id and string student_id_no in consultations.student_id)
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS total
         FROM consultations
         WHERE student_id = ? OR student_id = ?'
    );
    if ($stmt) {
        $stmt->bind_param('ss', $studentDatabaseIdStr, $studentIdNo);
        $stmt->execute();
        $totalVisits = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
    }

    // Total health documentation records for this student
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS total
         FROM health_documentation
         WHERE student_id_no = ?'
    );
    if ($stmt) {
        $stmt->bind_param('s', $studentIdNo);
        $stmt->execute();
        $totalHealthRecords = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
    }

    $examinationCount = $conn->prepare(
        'SELECT COUNT(*) AS total
         FROM medical_examinations
         WHERE student_id = ?'
    );
    if ($examinationCount) {
        $examinationCount->bind_param('i', $studentDatabaseId);
        $examinationCount->execute();
        $totalHealthRecords += (int)($examinationCount->get_result()->fetch_assoc()['total'] ?? 0);
        $examinationCount->close();
    } else {
        error_log('Unable to prepare student examination count: ' . $conn->error);
        $databaseMessage = 'Some of your health-record totals could not be loaded.';
    }

    // Consultations recorded today
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS total
         FROM consultations
         WHERE (student_id = ? OR student_id = ?)
           AND DATE(consultation_date) = CURDATE()'
    );
    if ($stmt) {
        $stmt->bind_param('ss', $studentDatabaseIdStr, $studentIdNo);
        $stmt->execute();
        $todayVisits = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
    }

    // Most recent clinic visits
    $stmt = $conn->prepare(
        'SELECT consultation_date, reason, remarks, staff_name
         FROM consultations
         WHERE student_id = ? OR student_id = ?
         ORDER BY consultation_date DESC, id DESC
         LIMIT 5'
    );
    if ($stmt) {
        $stmt->bind_param('ss', $studentDatabaseIdStr, $studentIdNo);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $recentVisits[] = $row;
        }
        $stmt->close();
    }

    try {
        $currentMonth = new DateTimeImmutable('first day of this month');
        $visitsByMonth = [];
        $healthRecordsByMonth = [];

        for ($offset = 11; $offset >= 0; $offset--) {
            $month = $currentMonth->modify('-' . $offset . ' months');
            $monthKey = $month->format('Y-m');
            $studentChartData['labels'][] = $month->format('M Y');
            $visitsByMonth[$monthKey] = 0;
            $healthRecordsByMonth[$monthKey] = 0;
        }

        $periodStart = $currentMonth->modify('-11 months')->format('Y-m-d');
        $periodEnd = $currentMonth->modify('+1 month')->format('Y-m-d');

        $consultationTrend = $conn->prepare(
            "SELECT DATE_FORMAT(consultation_date, '%Y-%m') AS month_key, COUNT(*) AS total
             FROM consultations
             WHERE (student_id = ? OR student_id = ?)
               AND consultation_date >= ? AND consultation_date < ?
             GROUP BY month_key
             ORDER BY month_key"
        );
        if (!$consultationTrend) {
            throw new mysqli_sql_exception('Unable to prepare student consultation chart query: ' . $conn->error);
        }
        $consultationTrend->bind_param(
            'ssss',
            $studentDatabaseIdStr,
            $studentIdNo,
            $periodStart,
            $periodEnd
        );
        $consultationTrend->execute();
        $consultationRows = $consultationTrend->get_result();
        while ($row = $consultationRows->fetch_assoc()) {
            if (array_key_exists($row['month_key'], $visitsByMonth)) {
                $visitsByMonth[$row['month_key']] = (int)$row['total'];
            }
        }
        $consultationTrend->close();

        $healthRecordTrend = $conn->prepare(
            "SELECT DATE_FORMAT(examination_date, '%Y-%m') AS month_key, COUNT(*) AS total
             FROM health_documentation
             WHERE student_id_no = ?
               AND examination_date >= ? AND examination_date < ?
             GROUP BY month_key
             ORDER BY month_key"
        );
        if (!$healthRecordTrend) {
            throw new mysqli_sql_exception('Unable to prepare student health-record chart query: ' . $conn->error);
        }
        $healthRecordTrend->bind_param('sss', $studentIdNo, $periodStart, $periodEnd);
        $healthRecordTrend->execute();
        $healthRecordRows = $healthRecordTrend->get_result();
        while ($row = $healthRecordRows->fetch_assoc()) {
            if (array_key_exists($row['month_key'], $healthRecordsByMonth)) {
                $healthRecordsByMonth[$row['month_key']] = (int)$row['total'];
            }
        }
        $healthRecordTrend->close();

        $medicalExaminationTrend = $conn->prepare(
            "SELECT DATE_FORMAT(examination_date, '%Y-%m') AS month_key, COUNT(*) AS total
             FROM medical_examinations
             WHERE student_id = ?
               AND examination_date >= ? AND examination_date < ?
             GROUP BY month_key
             ORDER BY month_key"
        );
        if (!$medicalExaminationTrend) {
            throw new mysqli_sql_exception('Unable to prepare student examination chart query: ' . $conn->error);
        }
        $medicalExaminationTrend->bind_param(
            'iss',
            $studentDatabaseId,
            $periodStart,
            $periodEnd
        );
        $medicalExaminationTrend->execute();
        $medicalExaminationRows = $medicalExaminationTrend->get_result();
        while ($row = $medicalExaminationRows->fetch_assoc()) {
            if (array_key_exists($row['month_key'], $healthRecordsByMonth)) {
                $healthRecordsByMonth[$row['month_key']] += (int)$row['total'];
            }
        }
        $medicalExaminationTrend->close();

        $studentChartData['visits'] = array_values($visitsByMonth);
        $studentChartData['healthRecords'] = array_values($healthRecordsByMonth);
    } catch (mysqli_sql_exception $exception) {
        error_log('Student dashboard chart query failed: ' . $exception->getMessage());
        $studentChartData['error'] = 'Clinic activity analytics are temporarily unavailable.';
    }
} else {
    $databaseMessage =
        'Your student account is not linked to a student health profile yet. '
        . 'Please contact the clinic staff or administrator.';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard | SHRCMS</title>
    <link rel="stylesheet" href="../../css/Student/student-dashboard.css?v=20261201-student-dashboard-charts">
    <link rel="stylesheet" href="../../css/Shared/portal-page-shell.css?v=20261201-toolbar-search-fix">
    <link rel="stylesheet" href="../../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <script src="../../node_modules/chart.js/dist/chart.umd.min.js" defer></script>
    <script src="../../js/student-dashboard-charts.js?v=20261201-student-dashboard" defer></script>
    <script src="../../node_modules/sweetalert2/dist/sweetalert2.all.min.js" defer></script>
    <script src="../../js/sweetalert-confirm.js" defer></script>
<?php require_once __DIR__ . '/../Shared/datatables-assets.php'; ?>
</head>

<body class="student-dashboard-body student-dashboard-home-body">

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

                <a href="student_dashboard.php" class="student-nav-link active">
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

                <a href="student_profile.php" class="student-nav-link">
                    <span class="nav-icon"><img class="ui-icon" src="../../image/icon-profile.svg" alt="" aria-hidden="true"></span>
                    <span>My Profile</span>
                </a>
            </nav>

            <div class="student-sidebar-bottom">
                <?php require __DIR__ . '/sidebar-profile.php'; ?>
                <a
                    href="../logout.php"
                    class="student-nav-link student-logout"
                    onclick="return confirm('Are you sure you want to log out?');">
                    <span class="nav-icon"><img class="ui-icon" src="../../image/icon-logout.svg" alt="" aria-hidden="true"></span>
                    <span>Log Out</span>
                </a>
            </div>
        </aside>

        <!-- MAIN CONTENT -->
        <main class="student-main">

            <!-- HEADER -->
            <header class="student-header">
                <div class="student-header-title">
                    <nav class="portal-page-breadcrumb" aria-label="Breadcrumb">
                        <span>Pages</span><span aria-hidden="true">/</span><span aria-current="page">Dashboard</span>
                    </nav>
                    <h1>Student Dashboard</h1>
                    <p>View your health information and clinic activity.</p>
                </div>

                <?php $portalHeaderRole = 'student'; require __DIR__ . '/../Shared/portal-header-controls.php'; ?>
            </header>

            <!-- DASHBOARD CONTENT -->
            <section class="student-content">

                <?php if ($databaseMessage !== ''): ?>
                    <div class="student-notice">
                        <strong>Student profile not found</strong>
                        <p><?= e($databaseMessage) ?></p>
                    </div>
                <?php endif; ?>

                <!-- WELCOME BANNER -->
                <section class="student-welcome">
                    <div class="student-welcome-text">
                        <span class="student-eyebrow">STUDENT PORTAL</span>

                        <h2>
                            Welcome, <?= e($username) ?>!
                        </h2>

                        <p>
                            Keep track of your clinic visits and health records
                            through your personal student dashboard.
                        </p>

                        <?php if ($student): ?>
                            <div class="student-id-badge">
                                Student ID:
                                <strong><?= e($student['student_id_no']) ?></strong>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="student-welcome-icon">
                        <span><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span>
                    </div>
                </section>

                <!-- SUMMARY -->
                <div class="student-section-heading">
                    <div>
                        <h2>Health Overview</h2>
                        <p>A summary of your recorded clinic information.</p>
                    </div>
                </div>

                <section class="student-stats-grid">
                    <article class="student-stat-card">
                        <div class="student-stat-top">
                            <span class="student-stat-label">Clinic Visits</span>
                            <span class="student-stat-icon icon-blue"><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span>
                        </div>

                        <strong class="student-stat-number">
                            <?= number_format($totalVisits) ?>
                        </strong>

                        <span class="student-stat-description">
                            Total recorded consultations
                        </span>
                    </article>

                    <article class="student-stat-card">
                        <div class="student-stat-top">
                            <span class="student-stat-label">Health Records</span>
                            <span class="student-stat-icon icon-green"><img class="ui-icon" src="../../image/icon-heart.svg" alt="" aria-hidden="true"></span>
                        </div>

                        <strong class="student-stat-number">
                            <?= number_format($totalHealthRecords) ?>
                        </strong>

                        <span class="student-stat-description">
                            Recorded examination records
                        </span>
                    </article>

                    <article class="student-stat-card">
                        <div class="student-stat-top">
                            <span class="student-stat-label">Visits Today</span>
                            <span class="student-stat-icon icon-orange"><img class="ui-icon" src="../../image/icon-clock.svg" alt="" aria-hidden="true"></span>
                        </div>

                        <strong class="student-stat-number">
                            <?= number_format($todayVisits) ?>
                        </strong>

                        <span class="student-stat-description">
                            Consultations recorded today
                        </span>
                    </article>
                </section>

                <?php if ($student): ?>
                    <section class="student-panel student-dashboard-chart-panel" aria-labelledby="student-activity-chart-title">
                        <div class="student-panel-heading">
                            <div>
                                <h2 id="student-activity-chart-title">Clinic activity trends</h2>
                                <p>Your clinic visits and health records over the last 12 months.</p>
                            </div>
                        </div>
                        <div class="student-dashboard-chart-frame">
                            <canvas id="student-activity-chart" role="img"
                                aria-label="Line chart showing your clinic visits and health records by month"></canvas>
                            <p class="student-dashboard-chart-empty" hidden>No clinic activity is recorded for this period.</p>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- STUDENT DETAILS -->
                <?php if ($student): ?>
                    <section class="student-details-card">
                        <div class="student-panel-heading">
                            <div>
                                <h2>My Student Information</h2>
                                <p>Basic information linked to your account.</p>
                            </div>
                            <span class="student-details-symbol"><img class="ui-icon" src="../../image/icon-profile.svg" alt="" aria-hidden="true"></span>
                        </div>

                        <div class="student-details-grid">
                            <div class="student-detail">
                                <span>Full Name</span>
                                <strong><?= e($student['fullname']) ?></strong>
                            </div>

                            <div class="student-detail">
                                <span>Student ID</span>
                                <strong><?= e($student['student_id_no']) ?></strong>
                            </div>

                            <div class="student-detail">
                                <span>Age</span>
                                <strong>
                                    <?= $student['age'] !== null && $student['age'] !== ''
                                        ? e($student['age'])
                                        : 'Not provided' ?>
                                </strong>
                            </div>

                            <div class="student-detail">
                                <span>Gender</span>
                                <strong>
                                    <?= e($student['gender'] ?: 'Not provided') ?>
                                </strong>
                            </div>

                            <div class="student-detail">
                                <span>Course / Year / Grade</span>
                                <strong>
                                    <?= e($student['course_year'] ?: 'Not provided') ?>
                                </strong>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- RECENT CLINIC ACTIVITY -->
                <section class="student-panel">
                    <div class="student-panel-heading">
                        <div>
                            <h2>Recent Clinic Activity</h2>
                            <p>Your five most recent recorded clinic visits.</p>
                        </div>

                        <a href="student_visit_history.php" class="student-view-link">
                            View History <span>→</span>
                        </a>
                    </div>

                    <div class="student-table-container">
                        <table class="student-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Reason for Visit</th>
                                    <th>Clinic Staff</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$student): ?>
                                    <tr>
                                        <td colspan="4" class="student-empty">
                                            Your student record is not linked to this account.
                                        </td>
                                    </tr>
                                <?php elseif (count($recentVisits) > 0): ?>
                                    <?php foreach ($recentVisits as $visit): ?>
                                        <tr>
                                            <td>
                                                <?= !empty($visit['consultation_date'])
                                                    ? e(date('M d, Y', strtotime($visit['consultation_date'])))
                                                    : '—' ?>
                                            </td>
                                            <td>
                                                <strong>
                                                    <?= e($visit['reason'] ?: 'Not specified') ?>
                                                </strong>
                                            </td>
                                            <td>
                                                <?= e($visit['staff_name'] ?: 'Clinic Staff') ?>
                                            </td>
                                            <td>
                                                <?= e($visit['remarks'] ?: 'No remarks recorded') ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="student-empty">
                                            <span class="student-empty-icon"><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></span>
                                            <strong>No clinic visits yet</strong>
                                            <p>Your recorded clinic visits will appear here.</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="student-table-footer">
                        Showing <?= number_format(count($recentVisits)) ?> recent visit(s)
                    </div>
                </section>

            </section>
        </main>
    </div>

    <?php if ($student): ?>
        <script id="student-dashboard-chart-data" type="application/json"><?= json_encode(
            $studentChartData,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        ) ?></script>
    <?php endif; ?>
</body>

</html>

<?php
$conn->close();
?>