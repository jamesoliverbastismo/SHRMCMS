<?php
session_start();
require_once __DIR__ . '/staff_profile_photo.php';
require_once __DIR__ . '/../rbac_audit.php';

if (!empty($_SESSION['must_change_password'])) {
    header('Location: ../change_initial_password.php');
    exit();
}

rbacRequireRole(['Staff'], '../login.php');
$profilePhotoUrl = staffProfilePhotoUrl();

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Medical Certificate | SHRCMS</title>
    <link rel="stylesheet" href="../../css/Shared/style.css?v=20261122-steady-buttons">
    <link rel="stylesheet" href="../../css/Staff/staff-dashboard.css?v=20261201-staff-header-search-fix">
    <link rel="stylesheet" href="../../css/Shared/medical-certificate.css">
    <link rel="stylesheet" href="../../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="../../css/Staff/staff-portal-theme.css?v=20261201-staff-header-radius-fix">
    <script src="../../node_modules/sweetalert2/dist/sweetalert2.all.min.js" defer></script>
    <script src="../../js/sweetalert-confirm.js" defer></script>
    <script src="../../js/staff-dashboard.js?v=20261201-staff-header-controls" defer></script>
    <script src="../../js/medical-certificate-scanner.js" defer></script>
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
        <a href="scan_medical_certificate.php" class="active"><span><img class="ui-icon" src="../../image/icon-certificate.svg" alt="" aria-hidden="true"></span> Verify Certificate</a>
        <a href="medicine_inventory.php"><span><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span> Medicine Inventory</a>
        <p class="sidebar-label">REPORTS</p>
        <a href="clinic_reports.php"><span><img class="ui-icon" src="../../image/icon-reports.svg" alt="" aria-hidden="true"></span> Clinic Reports</a>
        <?php if (($_SESSION['user_role'] ?? '') === 'Staff'): ?>
            <a href="staff_profile.php"><span><img class="ui-icon" src="../../image/icon-profile.svg" alt="" aria-hidden="true"></span> My Profile</a>
        <?php endif; ?>
        <?php require __DIR__ . '/sidebar-profile.php'; ?>
        <a href="../logout.php" class="logout-link" onclick="return confirm('Are you sure you want to log out?');"><span><img class="ui-icon" src="../../image/icon-logout.svg" alt="" aria-hidden="true"></span> Logout</a>
    </nav>
</aside>
<main class="staff-main">
    <div class="certificate-page certificate-scanner-page">
        <header class="certificate-scanner-heading">
            <div>
                <p class="staff-page-breadcrumb">
                    <span>Pages</span>
                    <span aria-hidden="true">/</span>
                    <span aria-current="page">Verify Medical Certificate</span>
                </p>
                <h1>Verify Medical Certificate</h1>
            </div>
            <div class="certificate-scanner-header-actions">
                <a class="medical-button medical-button-light" href="health_documentation.php">Back to requests</a>
                <?php require __DIR__ . '/staff-header-controls.php'; ?>
            </div>
        </header>

        <section class="certificate-scanner-card">
            <div class="certificate-scanner-video-wrap">
                <video id="certificate-camera" playsinline muted hidden></video>
                <div id="certificate-camera-placeholder">Camera preview will appear here.</div>
            </div>
            <p id="certificate-scanner-status" role="status">Use the camera on a secure or localhost connection, or enter the code manually.</p>
            <button class="medical-button medical-button-primary" id="start-certificate-scan" type="button">Start camera scanner</button>

            <form action="../verify_medical_certificate.php" method="GET" class="certificate-code-form">
                <label for="certificate-code">Certificate number</label>
                <div>
                    <input type="text" name="code" id="certificate-code" maxlength="67" pattern="MC-[A-Za-z0-9]{4,64}" required placeholder="MC-...">
                    <button class="medical-button medical-button-primary" type="submit">Verify code</button>
                </div>
            </form>
        </section>
    </div>
</main>
</body>
</html>
