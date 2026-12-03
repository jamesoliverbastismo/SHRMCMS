<?php
session_start();
require_once __DIR__ . '/staff_profile_photo.php';
if (!empty($_SESSION['must_change_password'])) {
    header('Location: ../change_initial_password.php');
    exit();
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../rbac_audit.php';
rbacRequireRole(['Staff'], '../login.php');

// Check if the user is logged in and has the correct role
if (
    !isset($_SESSION['admin_logged_in']) ||
    $_SESSION['admin_logged_in'] !== true ||
    !isset($_SESSION['user_role']) ||
    $_SESSION['user_role'] !== 'Staff'
) {
    header('Location: ../login.php');
    exit();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn->set_charset('utf8mb4');

// Get the username from the session
$username = $_SESSION['admin_username'] ?? 'Clinic Staff';
$profilePhotoUrl = staffProfilePhotoUrl();
rbacLog($conn, 'view', 'Staff Dashboard', 'Page', 'staff_dashboard', 'Staff dashboard accessed');

$dashboardError = '';
$dashboardStats = [
    'today_consultations' => null,
    'month_consultations' => null,
    'month_examinations' => null,
    'low_stock_medicines' => null,
];
$dashboardChartData = [
    'labels' => [],
    'values' => [],
];

try {
    $countQueries = [
        'today_consultations' => 'SELECT COUNT(*) AS total
                                  FROM consultations
                                  WHERE consultation_date >= CURDATE()
                                    AND consultation_date < DATE_ADD(CURDATE(), INTERVAL 1 DAY)',
        'month_consultations' => "SELECT COUNT(*) AS total
                                  FROM consultations
                                  WHERE consultation_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                                    AND consultation_date < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)",
        'month_examinations' => "SELECT COUNT(*) AS total
                                 FROM health_documentation
                                 WHERE examination_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                                   AND examination_date < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)",
        'low_stock_medicines' => 'SELECT COALESCE(SUM(CASE WHEN quantity <= reorder_level THEN 1 ELSE 0 END), 0) AS total
                                  FROM medicine_inventory',
    ];

    foreach ($countQueries as $key => $query) {
        $result = $conn->query($query);
        $dashboardStats[$key] = (int)($result->fetch_assoc()['total'] ?? 0);
        $result->free();
    }

    $currentMonth = new DateTimeImmutable('first day of this month');
    $periodStart = $currentMonth->modify('-5 months')->format('Y-m-d');
    $periodEnd = $currentMonth->modify('+1 month')->format('Y-m-d');
    $monthlyConsultations = [];

    $trendStmt = $conn->prepare(
        "SELECT DATE_FORMAT(consultation_date, '%Y-%m') AS month_key, COUNT(*) AS total
         FROM consultations
         WHERE consultation_date >= ? AND consultation_date < ?
         GROUP BY month_key
         ORDER BY month_key"
    );
    $trendStmt->bind_param('ss', $periodStart, $periodEnd);
    $trendStmt->execute();
    $trendResult = $trendStmt->get_result();

    while ($row = $trendResult->fetch_assoc()) {
        $monthlyConsultations[(string)$row['month_key']] = (int)$row['total'];
    }

    $trendStmt->close();

    for ($offset = 5; $offset >= 0; $offset--) {
        $month = $currentMonth->modify('-' . $offset . ' months');
        $monthKey = $month->format('Y-m');
        $dashboardChartData['labels'][] = $month->format('M Y');
        $dashboardChartData['values'][] = $monthlyConsultations[$monthKey] ?? 0;
    }
} catch (mysqli_sql_exception $exception) {
    error_log('Staff dashboard data query failed: ' . $exception->getMessage());
    $dashboardError = 'Some dashboard information could not be loaded. Please try again later.';
}
?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Staff Dashboard - SHRCMS</title>

    <link rel="stylesheet" href="../../css/Shared/style.css?v=20261122-steady-buttons">
    <link rel="stylesheet" href="../../css/Staff/staff-dashboard.css?v=20261201-staff-header-search-fix">
    <link rel="stylesheet" href="../../css/Staff/staff-home-dashboard.css?v=20261201-staff-header-radius-fix">
    <link rel="stylesheet" href="../../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <script src="../../node_modules/chart.js/dist/chart.umd.min.js" defer></script>
    <script src="../../node_modules/sweetalert2/dist/sweetalert2.all.min.js" defer></script>
    <script src="../../js/sweetalert-confirm.js" defer></script>
    <script src="../../js/staff-dashboard.js?v=20261201-staff-header-controls" defer></script>
</head>

<body class="staff-dashboard-body staff-home-dashboard-body">

    <!-- SIDEBAR -->
    <aside class="staff-sidebar">
        <a href="staff_dashboard.php" class="staff-brand">
            <img src="../../image/logo2.png" alt="SHRCMS Logo">

            <div>
                <h2>SHRCMS</h2>
                <p>Student Health Record</p>
            </div>
        </a>

        <p class="sidebar-label">STAFF MENU</p>

        <nav class="staff-nav">
            <a href="staff_dashboard.php" class="active" aria-current="page">
                <span><img class="ui-icon" src="../../image/icon-dashboard.svg?v=20261201-grid-icon" alt="" aria-hidden="true"></span> Dashboard
            </a>

            <a href="clinic_consultation.php">
                <span><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span> Clinic Consultation
            </a>

            <a href="student_profiles.php">
                <span><img class="ui-icon" src="../../image/icon-student.svg" alt="" aria-hidden="true"></span> Student Profiles
            </a>

            <a href="clinic_operations.php?view=passes"><span><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></span> Clinic Passes</a>
            
            <a href="health_documentation.php">
                <span><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></span> Health Documentation
            </a>

            <a href="medical_examinations.php">
                <span><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span> Medical Examinations
            </a>

            <a href="scan_medical_certificate.php">
                <span><img class="ui-icon" src="../../image/icon-certificate.svg" alt="" aria-hidden="true"></span> Verify Certificate
            </a>

            <a href="medicine_inventory.php">
                <span><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span> Medicine Inventory
            </a>

            <p class="sidebar-label">REPORTS</p>

            <a href="clinic_reports.php">
                <span><img class="ui-icon" src="../../image/icon-reports.svg" alt="" aria-hidden="true"></span> Clinic Reports
            </a>

            <?php if (($_SESSION['user_role'] ?? '') === 'Staff'): ?>
                <a href="staff_profile.php">
                    <span><img class="ui-icon" src="../../image/icon-profile.svg" alt="" aria-hidden="true"></span> My Profile
                </a>
            <?php endif; ?>

            <?php require __DIR__ . '/sidebar-profile.php'; ?>
            <a href="../logout.php" class="logout-link" onclick="return confirm('Are you sure you want to log out?');">
                <span><img class="ui-icon" src="../../image/icon-logout.svg" alt="" aria-hidden="true"></span> Logout
            </a>
        </nav>

    </aside>

    <!-- MAIN CONTENT -->
    <main class="staff-main">

        <!-- HEADER -->
        <header id="staff-dashboard-header" class="staff-header">
            <div>
                <nav class="staff-page-breadcrumb" aria-label="Breadcrumb">
                    <span>Pages</span>
                    <span aria-hidden="true">/</span>
                    <span aria-current="page">Dashboard</span>
                </nav>
                <h1>Dashboard</h1>
            </div>

            <?php require __DIR__ . '/staff-header-controls.php'; ?>
        </header>

        <?php if ($dashboardError !== ''): ?>
            <div class="staff-dashboard-alert is-error" role="alert">
                <?= htmlspecialchars($dashboardError, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <section class="staff-summary-grid" aria-label="Clinic summary">
            <article class="staff-summary-card">
                <div class="staff-summary-top">
                    <span>Consultations today</span>
                    <span class="staff-summary-icon blue"><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span>
                </div>
                <strong class="staff-summary-value"><?= $dashboardError === '' ? number_format((int)$dashboardStats['today_consultations']) : '—' ?></strong>
                <a href="clinic_consultation.php">Open consultations <span aria-hidden="true">→</span></a>
            </article>

            <article class="staff-summary-card">
                <div class="staff-summary-top">
                    <span>Consultations this month</span>
                    <span class="staff-summary-icon teal"><img class="ui-icon" src="../../image/icon-reports.svg" alt="" aria-hidden="true"></span>
                </div>
                <strong class="staff-summary-value"><?= $dashboardError === '' ? number_format((int)$dashboardStats['month_consultations']) : '—' ?></strong>
                <a href="clinic_reports.php?report=visits">View clinic reports <span aria-hidden="true">→</span></a>
            </article>

            <article class="staff-summary-card">
                <div class="staff-summary-top">
                    <span>Examinations this month</span>
                    <span class="staff-summary-icon mint"><img class="ui-icon" src="../../image/icon-certificate.svg" alt="" aria-hidden="true"></span>
                </div>
                <strong class="staff-summary-value"><?= $dashboardError === '' ? number_format((int)$dashboardStats['month_examinations']) : '—' ?></strong>
                <a href="medical_examinations.php">Manage examinations <span aria-hidden="true">→</span></a>
            </article>

            <article class="staff-summary-card">
                <div class="staff-summary-top">
                    <span>Low-stock medicines</span>
                    <span class="staff-summary-icon amber"><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span>
                </div>
                <strong class="staff-summary-value"><?= $dashboardError === '' ? number_format((int)$dashboardStats['low_stock_medicines']) : '—' ?></strong>
                <a href="medicine_inventory.php?status=low_stock">Review stock levels <span aria-hidden="true">→</span></a>
            </article>
        </section>

        <section class="staff-dashboard-chart-card" aria-labelledby="staff-consultation-trend-heading">
            <div class="staff-chart-heading">
                <div>
                    <h2 id="staff-consultation-trend-heading">Consultation trend</h2>
                    <p>Recorded clinic consultations over the last six months.</p>
                </div>
                <a href="clinic_reports.php?report=visits">View reports <span aria-hidden="true">→</span></a>
            </div>
            <div class="staff-chart-frame">
                <?php if ($dashboardError !== ''): ?>
                    <p class="staff-chart-empty"><?= htmlspecialchars($dashboardError, ENT_QUOTES, 'UTF-8') ?></p>
                <?php else: ?>
                    <canvas id="staff-consultation-trend" role="img"
                            aria-label="Line chart showing consultation counts by month for the last six months"></canvas>
                    <p class="staff-chart-empty" hidden>No consultation records were found for the last six months.</p>
                <?php endif; ?>
            </div>
        </section>

        <!-- QUICK ACCESS -->
        <section class="dashboard-section">
            <div class="section-heading">
                <div>
                    <h2>Clinic Management</h2>
                    <p>Choose a module to get started.</p>
                </div>
            </div>

            <div class="module-grid">

                <a href="clinic_consultation.php" class="module-card">
                    <div class="module-icon green"><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></div>
                    <h3>Clinic Consultation</h3>
                    <p>Record and manage student consultations.</p>
                    <span class="module-link">Open consultations →</span>
                </a>

                <a href="student_profiles.php" class="module-card">
                    <div class="module-icon blue"><img class="ui-icon" src="../../image/icon-student.svg" alt="" aria-hidden="true"></div>
                    <h3>Student Profiles</h3>
                    <p>View, add, edit, and maintain student profile information.</p>
                    <span class="module-link">Manage profiles →</span>
                </a>

                <a href="clinic_operations.php?view=passes" class="module-card">
                    <div class="module-icon purple"><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></div>
                    <h3>Clinic Passes</h3>
                    <p>Issue passes and track return-to-class status.</p>
                    <span class="module-link">Manage passes →</span>
                </a>

                <a href="clinic_operations.php?view=referrals" class="module-card">
                    <div class="module-icon teal"><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></div>
                    <h3>Referrals</h3>
                    <p>Create referrals and manage follow-up actions.</p>
                    <span class="module-link">Manage referrals →</span>
                </a>

                <a href="clinic_operations.php?view=incidents" class="module-card">
                    <div class="module-icon red"><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></div>
                    <h3>Incidents</h3>
                    <p>Document incidents and first-aid care.</p>
                    <span class="module-link">Manage incidents →</span>
                </a>

                <a href="health_documentation.php" class="module-card">
                    <div class="module-icon orange"><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></div>
                    <h3>Health Documentation</h3>
                    <p>Review certificate requests and generate QR-verified certificates.</p>
                    <span class="module-link">View documents →</span>
                </a>

                <a href="medical_examinations.php" class="module-card">
                    <div class="module-icon teal"><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></div>
                    <h3>Medical Examinations</h3>
                    <p>Record clinic-conducted assessments and review history by date or academic year.</p>
                    <span class="module-link">Manage examinations →</span>
                </a>

                <a href="medicine_inventory.php" class="module-card">
                    <div class="module-icon orange"><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></div>
                    <h3>Medicine Inventory</h3>
                    <p>Monitor stock levels and receive low-stock and expiration alerts.</p>
                    <span class="module-link">View inventory alerts →</span>
                </a>

                <a href="clinic_reports.php" class="module-card">
                    <div class="module-icon navy"><img class="ui-icon" src="../../image/icon-reports.svg" alt="" aria-hidden="true"></div>
                    <h3>Clinic Reports</h3>
                    <p>View clinic activity, health trends, and inventory reports.</p>
                    <span class="module-link">View summaries and trends →</span>
                </a>

            </div>
        </section>

    </main>

    <script id="staff-dashboard-chart-data" type="application/json"><?= json_encode(
        $dashboardChartData,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
    ) ?></script>
</body>

</html>