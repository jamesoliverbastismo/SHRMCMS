<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once __DIR__ . '/staff_profile_photo.php';
if (!empty($_SESSION['must_change_password'])) {
    header('Location: ../change_initial_password.php');
    exit();
}
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../rbac_audit.php';
rbacRequireRole(['Staff'], '../login.php');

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

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirectOps(string $msg, string $type = 'success', string $view = 'passes'): void
{
    header('Location: clinic_operations.php?view=' . urlencode($view) . '&message=' . urlencode($msg) . '&type=' . urlencode($type));
    exit();
}

if (empty($_SESSION['ops_csrf'])) {
    $_SESSION['ops_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['ops_csrf'];
$staffId = (int)($_SESSION['staff_id'] ?? $_SESSION['user_id'] ?? 0);
$staffName = $_SESSION['admin_username'] ?? 'Clinic Staff';
$profilePhotoUrl = staffProfilePhotoUrl();

$message = trim((string)($_GET['message'] ?? ''));
$messageType = ($_GET['type'] ?? '') === 'error' ? 'error' : 'success';
$view = (string)($_GET['view'] ?? 'passes');
if (!in_array($view, ['passes', 'referrals', 'incidents'], true)) {
    $view = 'passes';
}
$search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
$search = mb_substr($search, 0, 100);
$searchPattern = '%' . $search . '%';

function ensureReferralTrackingSchema(mysqli $conn): void
{
    $columns = [];
    $result = $conn->query('SHOW COLUMNS FROM clinic_referrals');
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $columns[$row['Field']] = true;
        }
    }
    $definitions = [
        'follow_up_due_date' => 'DATE NULL',
        'follow_up_outcome' => 'TEXT NULL',
        'follow_up_completed_at' => 'DATETIME NULL',
        'last_follow_up_at' => 'DATETIME NULL'
    ];
    foreach ($definitions as $column => $definition) {
        if (!isset($columns[$column])) {
            @$conn->query("ALTER TABLE clinic_referrals ADD COLUMN `{$column}` {$definition}");
        }
    }
    @$conn->query(
        'CREATE TABLE IF NOT EXISTS clinic_referral_followups (
            id INT NOT NULL AUTO_INCREMENT,
            referral_id INT NOT NULL,
            status VARCHAR(60) NOT NULL,
            remarks TEXT NULL,
            outcome TEXT NULL,
            followed_up_by VARCHAR(100) DEFAULT NULL,
            followed_up_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            INDEX idx_referral_followups_referral (referral_id),
            INDEX idx_referral_followups_date (followed_up_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}

ensureReferralTrackingSchema($conn);

$historyTransactionStarted = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        redirectOps('Invalid session token. Refresh and try again.', 'error');
    }

    $action = $_POST['action'] ?? '';

    try {
        // 1. CLINIC PASS ISSUE & RETURN-TO-CLASS
        if ($action === 'issue_pass') {
            $studentNo = trim((string)($_POST['student_id_no'] ?? ''));
            $passDate = trim((string)($_POST['pass_date'] ?? ''));
            $passStatus = trim((string)($_POST['pass_status'] ?? 'Issued'));
            $authStatus = trim((string)($_POST['authorization_status'] ?? 'Authorized'));

            if ($studentNo === '' || $passDate === '') {
                redirectOps('Student ID and pass time are required.', 'error', 'passes');
            }

            rbacEnsureClinicalHistoryTable($conn);
            $conn->begin_transaction();
            $historyTransactionStarted = true;
            $stmt = $conn->prepare(
                "INSERT INTO clinic_passes
                 (student_id_no, pass_date, pass_status, authorization_status, return_status, issued_by_staff_id)
                 VALUES (?, ?, ?, ?, 'Pending', ?)"
            );
            $stmt->bind_param('ssssi', $studentNo, $passDate, $passStatus, $authStatus, $staffId);
            $stmt->execute();
            $stmt->close();
            $passId = (int)$conn->insert_id;
            $afterData = rbacFetchClinicalRecordSnapshot($conn, 'clinic_passes', $passId);
            if (!$afterData || !rbacLogClinicalHistory(
                $conn,
                'Clinic Pass',
                (string)$passId,
                'create',
                null,
                $afterData
            )) {
                throw new RuntimeException('Unable to record clinic-pass history.');
            }
            $conn->commit();
            $historyTransactionStarted = false;
            rbacLog($conn, 'create', 'Clinic Operations', 'Clinic Pass', (string)$passId, 'Clinic pass issued');

            redirectOps('Clinic pass issued for attendance and return-to-class tracking.', 'success', 'passes');
        }

        if ($action === 'mark_returned') {
            $passId = filter_var($_POST['pass_id'] ?? null, FILTER_VALIDATE_INT);
            if ($passId && $passId > 0) {
                rbacEnsureClinicalHistoryTable($conn);
                $conn->begin_transaction();
                $historyTransactionStarted = true;
                $beforeData = rbacFetchClinicalRecordSnapshot($conn, 'clinic_passes', (int)$passId);
                if (!$beforeData) {
                    $conn->rollback();
                    $historyTransactionStarted = false;
                    redirectOps('Clinic pass not found.', 'error', 'passes');
                }
                $stmt = $conn->prepare(
                    "UPDATE clinic_passes
                     SET return_status = 'Returned', pass_status = 'Completed', returned_at = NOW()
                     WHERE id = ?"
                );
                $stmt->bind_param('i', $passId);
                $stmt->execute();
                $updated = $stmt->affected_rows === 1;
                $stmt->close();
                $afterData = rbacFetchClinicalRecordSnapshot($conn, 'clinic_passes', (int)$passId);
                if (!$updated || !$afterData || !rbacLogClinicalHistory(
                    $conn,
                    'Clinic Pass',
                    (string)$passId,
                    'update',
                    $beforeData,
                    $afterData
                )) {
                    throw new RuntimeException('Unable to record clinic-pass history.');
                }
                $conn->commit();
                $historyTransactionStarted = false;
                rbacLog($conn, 'update', 'Clinic Operations', 'Clinic Pass', (string)$passId, 'Return-to-class status recorded');
            } else {
                redirectOps('Invalid clinic pass.', 'error', 'passes');
            }
            redirectOps('Return-to-class time recorded.', 'success', 'passes');
        }

        // 2. REFERRAL CREATION & FOLLOW-UP
        if ($action === 'add_referral') {
            $studentNo = trim((string)($_POST['student_id_no'] ?? ''));
            $refDate = trim((string)($_POST['referral_date'] ?? ''));
            $destination = trim((string)($_POST['destination'] ?? ''));
            $reason = trim((string)($_POST['reason'] ?? ''));
            $reqFollowUp = isset($_POST['action_required']) ? 1 : 0;
            $dueDate = trim((string)($_POST['follow_up_due_date'] ?? ''));

            if ($studentNo === '' || $refDate === '' || $destination === '' || $reason === '') {
                redirectOps('All referral fields are required.', 'error', 'referrals');
            }
            if ($dueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
                redirectOps('Enter a valid follow-up due date.', 'error', 'referrals');
            }

            $status = $reqFollowUp ? 'Pending Follow-Up' : 'No Further Action Needed';
            rbacEnsureClinicalHistoryTable($conn);
            $conn->begin_transaction();
            $historyTransactionStarted = true;
            $stmt = $conn->prepare(
                "INSERT INTO clinic_referrals
                 (student_id_no, referral_date, reason, destination, follow_up_status, action_required, recorded_by_staff_id, follow_up_due_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $dueDateValue = $dueDate !== '' ? $dueDate : null;
            $stmt->bind_param('sssssiss', $studentNo, $refDate, $reason, $destination, $status, $reqFollowUp, $staffId, $dueDateValue);
            $stmt->execute();
            $stmt->close();
            $refId = (int)$conn->insert_id;
            $afterData = rbacFetchClinicalRecordSnapshot($conn, 'clinic_referrals', $refId);
            if (!$afterData || !rbacLogClinicalHistory(
                $conn,
                'Referral',
                (string)$refId,
                'create',
                null,
                $afterData
            )) {
                throw new RuntimeException('Unable to record referral history.');
            }
            $conn->commit();
            $historyTransactionStarted = false;
            rbacLog($conn, 'create', 'Clinic Operations', 'Referral', (string)$refId, 'Referral record created');

            redirectOps('Referral record saved.', 'success', 'referrals');
        }

        if ($action === 'update_referral') {
            $refId = filter_var($_POST['ref_id'] ?? null, FILTER_VALIDATE_INT);
            $status = trim((string)($_POST['follow_up_status'] ?? 'Follow-Up Logged'));
            $remarks = trim((string)($_POST['follow_up_remarks'] ?? ''));
            $outcome = trim((string)($_POST['follow_up_outcome'] ?? ''));
            $reqFollowUp = ($status === 'Pending Follow-Up') ? 1 : 0;
            $closed = in_array($status, ['Closed', 'No Further Action Needed'], true);

            if ($refId && $refId > 0) {
                rbacEnsureClinicalHistoryTable($conn);
                $conn->begin_transaction();
                $historyTransactionStarted = true;
                $beforeData = rbacFetchClinicalRecordSnapshot($conn, 'clinic_referrals', (int)$refId);
                if (!$beforeData) {
                    $conn->rollback();
                    $historyTransactionStarted = false;
                    redirectOps('Referral record not found.', 'error', 'referrals');
                }
                $stmt = $conn->prepare(
                    "UPDATE clinic_referrals
                     SET follow_up_status = ?, action_required = ?, follow_up_remarks = ?,
                         follow_up_outcome = ?, last_follow_up_at = NOW(),
                         follow_up_completed_at = ?
                     WHERE id = ?"
                );
                $completedAt = $closed ? date('Y-m-d H:i:s') : null;
                $stmt->bind_param('sisssi', $status, $reqFollowUp, $remarks, $outcome, $completedAt, $refId);
                $stmt->execute();
                $stmt->close();

                $followedUpBy = mb_substr($staffName, 0, 100);
                $history = $conn->prepare(
                    'INSERT INTO clinic_referral_followups
                     (referral_id, status, remarks, outcome, followed_up_by, followed_up_at)
                     VALUES (?, ?, ?, ?, ?, NOW())'
                );
                $history->bind_param('issss', $refId, $status, $remarks, $outcome, $followedUpBy);
                $history->execute();
                $history->close();
                $afterData = rbacFetchClinicalRecordSnapshot($conn, 'clinic_referrals', (int)$refId);
                if (!$afterData || !rbacLogClinicalHistory(
                    $conn,
                    'Referral',
                    (string)$refId,
                    'update',
                    $beforeData,
                    $afterData
                )) {
                    throw new RuntimeException('Unable to record referral history.');
                }
                $conn->commit();
                $historyTransactionStarted = false;
                rbacLog($conn, 'update', 'Clinic Operations', 'Referral', (string)$refId, 'Referral follow-up status updated');
            } else {
                redirectOps('Invalid referral record.', 'error', 'referrals');
            }
            redirectOps('Referral follow-up status updated.', 'success', 'referrals');
        }

        // 3. INCIDENT & FIRST-AID DOCUMENTATION
        if ($action === 'add_incident') {
            $studentNo = trim((string)($_POST['student_id_no'] ?? ''));
            $incDate = trim((string)($_POST['incident_datetime'] ?? ''));
            $location = trim((string)($_POST['location'] ?? ''));
            $circumstances = trim((string)($_POST['circumstances'] ?? ''));
            $firstAid = trim((string)($_POST['first_aid_action'] ?? ''));
            $refNeeded = isset($_POST['referral_needed']) ? 1 : 0;
            $status = trim((string)($_POST['follow_up_status'] ?? 'Open'));

            if ($studentNo === '' || $incDate === '' || $location === '' || $circumstances === '' || $firstAid === '') {
                redirectOps('All incident and first-aid fields are required.', 'error', 'incidents');
            }

            rbacEnsureClinicalHistoryTable($conn);
            $conn->begin_transaction();
            $historyTransactionStarted = true;
            $stmt = $conn->prepare(
                "INSERT INTO incident_records
                 (student_id_no, incident_datetime, location, circumstances, first_aid_action, referral_needed, follow_up_status, recorded_by_staff_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param('sssssisi', $studentNo, $incDate, $location, $circumstances, $firstAid, $refNeeded, $status, $staffId);
            $stmt->execute();
            $stmt->close();
            $incidentId = (int)$conn->insert_id;
            $afterData = rbacFetchClinicalRecordSnapshot($conn, 'incident_records', $incidentId);
            if (!$afterData || !rbacLogClinicalHistory(
                $conn,
                'Incident',
                (string)$incidentId,
                'create',
                null,
                $afterData
            )) {
                throw new RuntimeException('Unable to record incident history.');
            }
            $conn->commit();
            $historyTransactionStarted = false;
            rbacLog($conn, 'create', 'Clinic Operations', 'Incident', (string)$incidentId, 'Incident and first-aid record created');

            redirectOps('Incident and first-aid record saved.', 'success', 'incidents');
        }

        if ($action === 'update_incident') {
            $incId = filter_var($_POST['inc_id'] ?? null, FILTER_VALIDATE_INT);
            $status = trim((string)($_POST['follow_up_status'] ?? 'Resolved'));
            $outcome = trim((string)($_POST['outcome_notes'] ?? ''));

            if ($incId && $incId > 0) {
                rbacEnsureClinicalHistoryTable($conn);
                $conn->begin_transaction();
                $historyTransactionStarted = true;
                $beforeData = rbacFetchClinicalRecordSnapshot($conn, 'incident_records', (int)$incId);
                if (!$beforeData) {
                    $conn->rollback();
                    $historyTransactionStarted = false;
                    redirectOps('Incident record not found.', 'error', 'incidents');
                }
                $stmt = $conn->prepare(
                    "UPDATE incident_records SET follow_up_status = ?, outcome_notes = ? WHERE id = ?"
                );
                $stmt->bind_param('ssi', $status, $outcome, $incId);
                $stmt->execute();
                $stmt->close();
                $afterData = rbacFetchClinicalRecordSnapshot($conn, 'incident_records', (int)$incId);
                if (!$afterData || !rbacLogClinicalHistory(
                    $conn,
                    'Incident',
                    (string)$incId,
                    'update',
                    $beforeData,
                    $afterData
                )) {
                    throw new RuntimeException('Unable to record incident history.');
                }
                $conn->commit();
                $historyTransactionStarted = false;
                rbacLog($conn, 'update', 'Clinic Operations', 'Incident', (string)$incId, 'Incident follow-up outcome updated');
            } else {
                redirectOps('Invalid incident record.', 'error', 'incidents');
            }
            redirectOps('Incident follow-up outcome updated.', 'success', 'incidents');
        }
    } catch (Throwable $ex) {
        if ($historyTransactionStarted) {
            $conn->rollback();
        }
        error_log('Clinic operations error: ' . $ex->getMessage());
        $errorView = in_array($action, ['add_referral', 'update_referral'], true)
            ? 'referrals'
            : (in_array($action, ['add_incident', 'update_incident'], true) ? 'incidents' : 'passes');
        redirectOps('Unable to save operation record. Check that the required database tables exist.', 'error', $errorView);
    }
}

$passes = [];
$referrals = [];
$incidents = [];
$referralFollowups = [];
$referralStats = ['pending' => 0, 'overdue' => 0, 'closed' => 0];

try {
    $passStmt = $conn->prepare(
        "SELECT p.*, s.fullname, s.course_year
         FROM clinic_passes p
         LEFT JOIN students s ON s.student_id_no = p.student_id_no
         WHERE (? = '' OR p.student_id_no LIKE ? OR s.fullname LIKE ?
                OR s.course_year LIKE ? OR p.pass_status LIKE ?
                OR p.authorization_status LIKE ? OR p.return_status LIKE ?)
         ORDER BY p.pass_date DESC, p.id DESC LIMIT 30"
    );
    $passStmt->bind_param(
        'sssssss',
        $search,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $searchPattern
    );
    $passStmt->execute();
    $passes = $passStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $passStmt->close();

    $referralStmt = $conn->prepare(
        "SELECT r.*, s.fullname, s.course_year
         FROM clinic_referrals r
         LEFT JOIN students s ON s.student_id_no = r.student_id_no
         WHERE (? = '' OR r.student_id_no LIKE ? OR s.fullname LIKE ?
                OR s.course_year LIKE ? OR r.reason LIKE ?
                OR r.destination LIKE ? OR r.follow_up_status LIKE ?)
         ORDER BY r.referral_date DESC, r.id DESC LIMIT 30"
    );
    $referralStmt->bind_param(
        'sssssss',
        $search,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $searchPattern
    );
    $referralStmt->execute();
    $referrals = $referralStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $referralStmt->close();

    $incidentStmt = $conn->prepare(
        "SELECT i.*, s.fullname, s.course_year
         FROM incident_records i
         LEFT JOIN students s ON s.student_id_no = i.student_id_no
         WHERE (? = '' OR i.student_id_no LIKE ? OR s.fullname LIKE ?
                OR s.course_year LIKE ? OR i.location LIKE ?
                OR i.follow_up_status LIKE ? OR i.outcome_notes LIKE ?)
         ORDER BY i.incident_datetime DESC, i.id DESC LIMIT 30"
    );
    $incidentStmt->bind_param(
        'sssssss',
        $search,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $searchPattern,
        $searchPattern
    );
    $incidentStmt->execute();
    $incidents = $incidentStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $incidentStmt->close();

    if ($view === 'referrals') {
        $statsRes = $conn->query(
            "SELECT
                SUM(CASE WHEN action_required=1 AND follow_up_status NOT IN ('Closed','No Further Action Needed') THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN action_required=1
                    AND follow_up_status NOT IN ('Closed','No Further Action Needed')
                    AND follow_up_due_date IS NOT NULL
                    AND follow_up_due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue,
                SUM(CASE WHEN follow_up_status IN ('Closed','No Further Action Needed') THEN 1 ELSE 0 END) AS closed
             FROM clinic_referrals"
        );
        if ($statsRes) {
            $statsRow = $statsRes->fetch_assoc();
            $referralStats = [
                'pending' => (int)($statsRow['pending'] ?? 0),
                'overdue' => (int)($statsRow['overdue'] ?? 0),
                'closed' => (int)($statsRow['closed'] ?? 0)
            ];
        }

        $historyRes = $conn->query(
            'SELECT referral_id, status, remarks, outcome, followed_up_by, followed_up_at
             FROM clinic_referral_followups
             ORDER BY followed_up_at DESC, id DESC'
        );
        if ($historyRes) {
            while ($historyRow = $historyRes->fetch_assoc()) {
                $referralFollowups[(int)$historyRow['referral_id']][] = $historyRow;
            }
        }
    }
} catch (Throwable $ex) {
    error_log('Clinic operations fetch error: ' . $ex->getMessage());
    $message = $message ?: 'Some operational tables are not yet initialized in the database.';
    $messageType = 'error';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $view === 'passes' ? 'Clinic Passes' : ($view === 'referrals' ? 'Clinic Referrals' : 'Clinic Incidents') ?> - SHRCMS</title>
    <link rel="stylesheet" href="../../css/Shared/style.css?v=20261122-steady-buttons">
    <link rel="stylesheet" href="../../css/Staff/staff-dashboard.css?v=20261201-staff-header-search-fix">
    <link rel="stylesheet" href="../../css/Staff/consultation.css?v=20261208-centered-clinic-dialogs">
    <link rel="stylesheet" href="../../node_modules/sweetalert2/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="../../css/Staff/staff-portal-theme.css?v=20261201-staff-header-radius-fix">
    <script src="../../node_modules/sweetalert2/dist/sweetalert2.all.min.js" defer></script>
    <script src="../../js/sweetalert-confirm.js" defer></script>
    <script src="../../js/staff-dashboard.js?v=20261201-staff-header-controls" defer></script>
<?php require_once __DIR__ . '/../Shared/datatables-assets.php'; ?>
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
            <a href="clinic_operations.php?view=passes" class="active"><span><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></span> Clinic Passes</a>
            <a href="health_documentation.php"><span><img class="ui-icon" src="../../image/icon-document.svg" alt="" aria-hidden="true"></span> Health Documentation</a>
            <a href="medical_examinations.php"><span><img class="ui-icon" src="../../image/icon-medical.svg" alt="" aria-hidden="true"></span> Medical Examinations</a>
            <a href="scan_medical_certificate.php"><span><img class="ui-icon" src="../../image/icon-certificate.svg" alt="" aria-hidden="true"></span> Verify Certificate</a>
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
        <header class="staff-header">
            <div>
                <p class="staff-page-breadcrumb">
                    <span>Pages</span>
                    <span aria-hidden="true">/</span>
                    <span aria-current="page"><?= $view === 'passes' ? 'Clinic Passes' : ($view === 'referrals' ? 'Clinic Referrals' : 'Incident &amp; First-Aid') ?></span>
                </p>
                <h1><?= $view === 'passes' ? 'Clinic Passes' : ($view === 'referrals' ? 'Clinic Referrals' : 'Incident &amp; First-Aid') ?></h1>
                <nav class="clinic-operation-header-actions" aria-label="Clinic operation sections">
                    <a href="clinic_operations.php?view=passes" class="<?= $view === 'passes' ? 'active' : '' ?>">Clinic Passes</a>
                    <a href="clinic_operations.php?view=referrals" class="<?= $view === 'referrals' ? 'active' : '' ?>">Referrals</a>
                    <a href="clinic_operations.php?view=incidents" class="<?= $view === 'incidents' ? 'active' : '' ?>">Incidents</a>
                </nav>
            </div>
            <?php require __DIR__ . '/staff-header-controls.php'; ?>
        </header>

        <?php if ($message !== ''): ?>
            <div class="consultation-message <?= $messageType === 'error' ? 'error-message' : 'success-message' ?>">
                <strong><?= $messageType === 'error' ? '! Notice' : 'Success' ?></strong>
                <p><?= e($message) ?></p>
            </div>
        <?php endif; ?>

        <?php if ($view === 'passes'): ?>
        <!-- CLINIC PASSES -->
        <section class="consultation-panel clinic-pass-entry-panel">
            <div class="clinic-pass-entry-heading">
                <div>
                    <h2>Clinic Pass &amp; Return-to-Class</h2>
                    <p>Issue clinic passes and record when a student returns to class. This does not make a medical-clearance decision.</p>
                </div>
                <div class="clinic-pass-entry-actions">
                    <button type="button" class="clinic-operation-dialog-trigger" data-open-clinic-dialog="clinic-referral-dialog">
                        Add Referral
                    </button>
                    <button type="button" class="clinic-operation-dialog-trigger" data-open-clinic-dialog="clinic-pass-dialog">
                        Add Clinic Pass
                    </button>
                </div>
            </div>
        </section>

        <section class="consultation-panel clinic-pass-search-panel">
            <div class="clinic-pass-section-heading">
                <h2>Search Clinic Passes</h2>
                <p>Filter passes by student, ID, course/year, or pass status.</p>
            </div>
            <form method="GET" action="clinic_operations.php" class="consultation-search-form clinic-operations-search<?= $search !== '' ? ' has-search-clear' : '' ?>">
                <input type="hidden" name="view" value="passes">
                <div class="search-input-wrap">
                    <span><img class="ui-icon" src="../../image/icon-search.svg" alt="" aria-hidden="true"></span>
                    <input type="search" name="search" value="<?= e($search) ?>" placeholder="Search student, ID, course/year, or pass status..." aria-label="Search clinic passes">
                </div>
                <button type="submit" class="consultation-search-button">Search passes</button>
                <?php if ($search !== ''): ?><a class="consultation-reset-link" href="clinic_operations.php?view=passes">Clear</a><?php endif; ?>
            </form>
        </section>

        <section class="consultation-panel clinic-pass-data-panel">
            <div class="clinic-pass-section-heading">
                <h2>Clinic Pass Records</h2>
                <p><?= number_format(count($passes)) ?> record<?= count($passes) === 1 ? '' : 's' ?> shown</p>
            </div>
            <div class="consultation-table-wrap clinic-pass-table-wrap">
                <table class="consultation-table">
                    <thead>
                        <tr><th>Student</th><th>Pass Time</th><th>Status</th><th>Auth</th><th>Return-to-Class</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($passes): foreach ($passes as $p): ?>
                            <tr>
                                <td><strong><?= e($p['fullname'] ?: $p['student_id_no']) ?></strong><br><small><?= e($p['student_id_no']) ?></small></td>
                                <td><?= e(date('M j, Y g:i A', strtotime($p['pass_date']))) ?></td>
                                <td><?= e($p['pass_status']) ?></td>
                                <td><?= e($p['authorization_status']) ?></td>
                                <td><?= e($p['return_status']) ?><?= !empty($p['returned_at']) ? '<br><small>' . e(date('M j, Y g:i A', strtotime($p['returned_at']))) . '</small>' : '' ?></td>
                                <td>
                                    <a href="clinic_record_history.php?type=Clinic%20Pass&amp;id=<?= (int)$p['id'] ?>">View History</a>
                                    <?php if ($p['return_status'] === 'Pending'): ?>
                                        <form method="POST" action="clinic_operations.php" class="clinic-pass-return-form">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                            <input type="hidden" name="action" value="mark_returned">
                                            <input type="hidden" name="pass_id" value="<?= (int)$p['id'] ?>">
                                            <button type="submit" class="consultation-search-button">Confirm Return to Class</button>
                                        </form>
                                    <?php else: ?>
                                        <span>Done</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="6"><?= $search !== '' ? 'No clinic passes match your search.' : 'No clinic passes recorded yet.' ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($view === 'referrals'): ?>
        <!-- REFERRALS -->
        <section class="consultation-panel">
            <h2>Referral Management &amp; Follow-Up</h2>
            <button type="button" class="clinic-operation-dialog-trigger" data-open-clinic-dialog="clinic-referral-dialog">
                Add Referral
            </button>
            <div class="referral-tracking-stats">
                <article><span>Pending Follow-Up</span><strong><?= number_format($referralStats['pending']) ?></strong></article>
                <article><span>Overdue</span><strong><?= number_format($referralStats['overdue']) ?></strong></article>
                <article><span>Closed</span><strong><?= number_format($referralStats['closed']) ?></strong></article>
            </div>

            <form method="GET" action="clinic_operations.php" class="consultation-search-form clinic-operations-search">
                <input type="hidden" name="view" value="referrals">
                <div class="search-input-wrap">
                    <span><img class="ui-icon" src="../../image/icon-search.svg" alt="" aria-hidden="true"></span>
                    <input type="search" name="search" value="<?= e($search) ?>" placeholder="Search student, ID, destination, reason, or follow-up status..." aria-label="Search referrals">
                </div>
                <button type="submit" class="consultation-search-button">Search referrals</button>
                <?php if ($search !== ''): ?><a class="consultation-reset-link" href="clinic_operations.php?view=referrals">Clear</a><?php endif; ?>
            </form>

            <div class="consultation-table-wrap" style="margin-top:16px;">
                <table class="consultation-table">
                    <thead>
                        <tr><th>Date</th><th>Student</th><th>Destination &amp; Reason</th><th>Follow-Up Status</th><th>Update</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($referrals): foreach ($referrals as $r): ?>
                            <?php
                            $isClosed = in_array($r['follow_up_status'], ['Closed', 'No Further Action Needed'], true);
                            $isOverdue = (
                                !$isClosed &&
                                (int)$r['action_required'] === 1 &&
                                !empty($r['follow_up_due_date']) &&
                                $r['follow_up_due_date'] < date('Y-m-d')
                            );
                            ?>
                            <tr>
                                <td><?= e(date('M j, Y', strtotime($r['referral_date']))) ?></td>
                                <td><strong><?= e($r['fullname'] ?: $r['student_id_no']) ?></strong><br><small><?= e($r['student_id_no']) ?></small></td>
                                <td><strong><?= e($r['destination']) ?>:</strong> <?= e($r['reason']) ?></td>
                                <td>
                                    <?= e($r['follow_up_status']) ?>
                                    <?php if ($isOverdue): ?><br><span class="reason-tag" style="color:#991b1b;background:#fee2e2;">Overdue</span><?php endif; ?>
                                    <?php if (!empty($r['follow_up_due_date'])): ?><br><small>Due <?= e(date('M j, Y', strtotime($r['follow_up_due_date']))) ?></small><?php endif; ?>
                                    <?= !empty($r['follow_up_remarks']) ? '<br><small>' . e($r['follow_up_remarks']) . '</small>' : '' ?>
                                    <?php if (!empty($referralFollowups[(int)$r['id']])): ?>
                                        <details class="referral-history"><summary>Follow-Up History (<?= count($referralFollowups[(int)$r['id']]) ?>)</summary>
                                            <?php foreach ($referralFollowups[(int)$r['id']] as $followup): ?>
                                                <div>
                                                    <strong><?= e($followup['status']) ?></strong>
                                                    <small><?= e(date('M j, Y g:i A', strtotime($followup['followed_up_at']))) ?> · <?= e($followup['followed_up_by'] ?: 'Clinic Staff') ?></small>
                                                    <?= $followup['remarks'] !== '' ? '<p>' . e($followup['remarks']) . '</p>' : '' ?>
                                                    <?= $followup['outcome'] !== '' ? '<p><b>Outcome:</b> ' . e($followup['outcome']) . '</p>' : '' ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </details>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" action="clinic_operations.php" style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="update_referral">
                                        <input type="hidden" name="ref_id" value="<?= (int)$r['id'] ?>">
                                        <select name="follow_up_status">
                                            <option value="Pending Follow-Up" <?= $r['follow_up_status'] === 'Pending Follow-Up' ? 'selected' : '' ?>>Pending Follow-Up</option>
                                            <option value="Student Checked In" <?= $r['follow_up_status'] === 'Student Checked In' ? 'selected' : '' ?>>Student Checked In</option>
                                            <option value="Closed" <?= $r['follow_up_status'] === 'Closed' ? 'selected' : '' ?>>Closed</option>
                                            <option value="No Further Action Needed" <?= $r['follow_up_status'] === 'No Further Action Needed' ? 'selected' : '' ?>>No Further Action Needed</option>
                                        </select>
                                        <input type="text" name="follow_up_remarks" placeholder="Follow-up note" value="<?= e($r['follow_up_remarks'] ?? '') ?>">
                                        <input type="text" name="follow_up_outcome" placeholder="Outcome" maxlength="2000" value="<?= e($r['follow_up_outcome'] ?? '') ?>">
                                        <button type="submit" class="consultation-search-button">Update</button>
                                    </form>
                                    <a href="clinic_record_history.php?type=Referral&amp;id=<?= (int)$r['id'] ?>">View History</a>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="5"><?= $search !== '' ? 'No referrals match your search.' : 'No referrals recorded yet.' ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($view === 'incidents'): ?>
        <!-- INCIDENT & FIRST-AID -->
        <section class="consultation-panel">
            <h2>Incident &amp; First-Aid Documentation</h2>
            <button type="button" class="clinic-operation-dialog-trigger" data-open-clinic-dialog="clinic-incident-dialog">
                Add Incident Record
            </button>

            <form method="GET" action="clinic_operations.php" class="consultation-search-form clinic-operations-search">
                <input type="hidden" name="view" value="incidents">
                <div class="search-input-wrap">
                    <span><img class="ui-icon" src="../../image/icon-search.svg" alt="" aria-hidden="true"></span>
                    <input type="search" name="search" value="<?= e($search) ?>" placeholder="Search student, ID, course/year, location, or status..." aria-label="Search incident records">
                </div>
                <button type="submit" class="consultation-search-button">Search incidents</button>
                <?php if ($search !== ''): ?><a class="consultation-reset-link" href="clinic_operations.php?view=incidents">Clear</a><?php endif; ?>
            </form>

            <div class="consultation-table-wrap" style="margin-top:16px;">
                <table class="consultation-table">
                    <thead>
                        <tr><th>Date/Time</th><th>Student</th><th>Location &amp; Circumstances</th><th>First-Aid</th><th>Status / Outcome</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($incidents): foreach ($incidents as $inc): ?>
                            <tr>
                                <td><?= e(date('M j, Y g:i A', strtotime($inc['incident_datetime']))) ?></td>
                                <td><strong><?= e($inc['fullname'] ?: $inc['student_id_no']) ?></strong><br><small><?= e($inc['student_id_no']) ?></small></td>
                                <td><strong><?= e($inc['location']) ?>:</strong> <?= e($inc['circumstances']) ?></td>
                                <td><?= e($inc['first_aid_action']) ?></td>
                                <td>
                                    <form method="POST" action="clinic_operations.php" style="display:flex; gap:6px; flex-wrap:wrap;">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="update_incident">
                                        <input type="hidden" name="inc_id" value="<?= (int)$inc['id'] ?>">
                                        <select name="follow_up_status">
                                            <option value="Open" <?= $inc['follow_up_status'] === 'Open' ? 'selected' : '' ?>>Open</option>
                                            <option value="Follow-Up Scheduled" <?= $inc['follow_up_status'] === 'Follow-Up Scheduled' ? 'selected' : '' ?>>Follow-Up Scheduled</option>
                                            <option value="Resolved" <?= $inc['follow_up_status'] === 'Resolved' ? 'selected' : '' ?>>Resolved</option>
                                        </select>
                                        <input type="text" name="outcome_notes" placeholder="Outcome notes" value="<?= e($inc['outcome_notes'] ?? '') ?>">
                                        <button type="submit" class="consultation-search-button">Save</button>
                                    </form>
                                    <a href="clinic_record_history.php?type=Incident&amp;id=<?= (int)$inc['id'] ?>">View History</a>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="5"><?= $search !== '' ? 'No incidents match your search.' : 'No incidents logged yet.' ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endif; ?>
    </main>
<dialog class="clinic-operation-dialog" id="clinic-pass-dialog" aria-labelledby="clinic-pass-dialog-title">
    <div class="clinic-operation-dialog-card">
        <div class="clinic-operation-dialog-heading">
            <div>
                <h2 id="clinic-pass-dialog-title">Add Clinic Pass</h2>
                <p>Issue a clinic pass and track the student's return to class.</p>
            </div>
            <button type="button" class="clinic-operation-dialog-close" data-close-clinic-dialog aria-label="Close dialog">&times;</button>
        </div>
        <form method="POST" action="clinic_operations.php" class="consultation-form clinic-pass-form">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="issue_pass">
            <div class="consultation-form-grid">
                <div class="consultation-field">
                    <label for="clinic_pass_student_id">Student ID No. *</label>
                    <input id="clinic_pass_student_id" type="text" name="student_id_no" required placeholder="e.g., 2026-0001">
                </div>
                <div class="consultation-field">
                    <label for="clinic_pass_date">Pass Date/Time *</label>
                    <input id="clinic_pass_date" type="datetime-local" name="pass_date" required value="<?= e(date('Y-m-d\TH:i')) ?>">
                </div>
                <div class="consultation-field">
                    <label for="clinic_pass_status">Pass Status</label>
                    <select id="clinic_pass_status" name="pass_status">
                        <option value="Issued">Issued</option>
                        <option value="Sent Home">Sent Home</option>
                        <option value="Referred">Referred</option>
                    </select>
                </div>
                <div class="consultation-field">
                    <label for="clinic_pass_authorization">Authorization Status</label>
                    <select id="clinic_pass_authorization" name="authorization_status">
                        <option value="Authorized">Authorized</option>
                        <option value="Pending">Pending</option>
                    </select>
                </div>
            </div>
            <div class="consultation-form-footer clinic-operation-dialog-actions">
                <button type="button" class="clinic-operation-cancel" data-close-clinic-dialog>Cancel</button>
                <button type="submit" class="consultation-submit">Issue Clinic Pass</button>
            </div>
        </form>
    </div>
</dialog>
<dialog class="clinic-operation-dialog" id="clinic-referral-dialog" aria-labelledby="clinic-referral-dialog-title">
    <div class="clinic-operation-dialog-card">
        <div class="clinic-operation-dialog-heading">
            <div>
                <h2 id="clinic-referral-dialog-title">Add Referral</h2>
                <p>Record the destination and follow-up details for this referral.</p>
            </div>
            <button type="button" class="clinic-operation-dialog-close" data-close-clinic-dialog aria-label="Close dialog">&times;</button>
        </div>
        <form method="POST" action="clinic_operations.php" class="consultation-form clinic-referral-form">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="add_referral">
            <div class="consultation-form-grid">
                <div class="consultation-field">
                    <label for="referral_student_id">Student ID No. *</label>
                    <input id="referral_student_id" type="text" name="student_id_no" required placeholder="e.g., 2026-0001">
                </div>
                <div class="consultation-field">
                    <label for="referral_date">Referral Date *</label>
                    <input id="referral_date" type="date" name="referral_date" required value="<?= e(date('Y-m-d')) ?>">
                </div>
                <div class="consultation-field full-width">
                    <label for="referral_destination">Destination *</label>
                    <input id="referral_destination" type="text" name="destination" required placeholder="e.g., Partner Hospital / City Health Unit / Guardian">
                </div>
                <div class="consultation-field full-width">
                    <label for="referral_reason">Referral Reason *</label>
                    <textarea id="referral_reason" name="reason" rows="3" required placeholder="Reason for external referral"></textarea>
                </div>
                <div class="consultation-field full-width consultation-checkbox-field">
                    <label for="action_required">Follow-up action required</label>
                    <input id="action_required" type="checkbox" name="action_required" value="1" checked>
                </div>
                <div class="consultation-field">
                    <label for="follow_up_due_date">Follow-Up Due Date</label>
                    <input id="follow_up_due_date" type="date" name="follow_up_due_date" value="<?= e(date('Y-m-d', strtotime('+7 days'))) ?>">
                </div>
            </div>
            <div class="consultation-form-footer clinic-operation-dialog-actions">
                <button type="button" class="clinic-operation-cancel" data-close-clinic-dialog>Cancel</button>
                <button type="submit" class="consultation-submit">Save Referral</button>
            </div>
        </form>
    </div>
</dialog>
<dialog class="clinic-operation-dialog" id="clinic-incident-dialog" aria-labelledby="clinic-incident-dialog-title">
    <div class="clinic-operation-dialog-card">
        <div class="clinic-operation-dialog-heading">
            <div>
                <h2 id="clinic-incident-dialog-title">Add Incident Record</h2>
                <p>Document the incident and first-aid actions provided.</p>
            </div>
            <button type="button" class="clinic-operation-dialog-close" data-close-clinic-dialog aria-label="Close dialog">&times;</button>
        </div>
        <form method="POST" action="clinic_operations.php" class="consultation-form clinic-incident-form">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="add_incident">
            <div class="consultation-form-grid">
                <div class="consultation-field">
                    <label for="incident_student_id">Student ID No. *</label>
                    <input id="incident_student_id" type="text" name="student_id_no" required placeholder="e.g., 2026-0001">
                </div>
                <div class="consultation-field">
                    <label for="incident_datetime">Incident Date/Time *</label>
                    <input id="incident_datetime" type="datetime-local" name="incident_datetime" required value="<?= e(date('Y-m-d\TH:i')) ?>">
                </div>
                <div class="consultation-field">
                    <label for="incident_location">Location *</label>
                    <input id="incident_location" type="text" name="location" required placeholder="e.g., Campus Gym / Corridor">
                </div>
                <div class="consultation-field">
                    <label for="incident_follow_up_status">Follow-Up Status</label>
                    <select id="incident_follow_up_status" name="follow_up_status">
                        <option value="Open">Open</option>
                        <option value="Resolved">Resolved</option>
                    </select>
                </div>
                <div class="consultation-field full-width">
                    <label for="incident_circumstances">Reported Circumstances *</label>
                    <textarea id="incident_circumstances" name="circumstances" rows="2" required placeholder="Describe incident details"></textarea>
                </div>
                <div class="consultation-field full-width">
                    <label for="incident_first_aid_action">First-Aid Actions Provided *</label>
                    <textarea id="incident_first_aid_action" name="first_aid_action" rows="2" required placeholder="Describe first-aid care provided"></textarea>
                </div>
                <div class="consultation-field full-width consultation-checkbox-field">
                    <label for="incident_referral_needed">Referral needed</label>
                    <input id="incident_referral_needed" type="checkbox" name="referral_needed" value="1">
                </div>
            </div>
            <div class="consultation-form-footer clinic-operation-dialog-actions">
                <button type="button" class="clinic-operation-cancel" data-close-clinic-dialog>Cancel</button>
                <button type="submit" class="consultation-submit">Save Incident Record</button>
            </div>
        </form>
    </div>
</dialog>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-open-clinic-dialog]').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            const dialog = document.getElementById(trigger.dataset.openClinicDialog);
            if (!(dialog instanceof HTMLDialogElement)) return;
            dialog.showModal();
            const firstField = dialog.querySelector('input:not([type="hidden"]), select, textarea');
            if (firstField instanceof HTMLElement) firstField.focus();
        });
    });

    document.querySelectorAll('[data-close-clinic-dialog]').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            trigger.closest('dialog').close();
        });
    });

    document.querySelectorAll('.clinic-operation-dialog').forEach(function (dialog) {
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) dialog.close();
        });
    });
});
</script>
<script src="../../js/site-interactions.js" defer></script>
</body>
</html>