<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/staff_profile_photo.php';
if (!empty($_SESSION['must_change_password'])) {
    header('Location: ../change_initial_password.php');
    exit();
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../rbac_audit.php';
rbacRequireRole(['Staff'], '../login.php');

$conn->set_charset('utf8mb4');
$username = $_SESSION['admin_username'] ?? 'Clinic Staff';
$profilePhotoUrl = staffProfilePhotoUrl();

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatHistorySnapshot(?string $snapshot): ?string
{
    if ($snapshot === null || $snapshot === '') {
        return null;
    }

    $decoded = json_decode($snapshot, true);
    if (!is_array($decoded)) {
        error_log('A clinic record history snapshot could not be decoded.');
        return 'Snapshot unavailable.';
    }

    $formatted = json_encode(
        $decoded,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    if ($formatted === false) {
        error_log('A clinic record history snapshot could not be formatted.');
        return 'Snapshot unavailable.';
    }

    return $formatted;
}

$historyTypes = [
    'Clinic Pass' => ['title' => 'Clinic Pass', 'back' => 'clinic_operations.php?view=passes'],
    'Consultation' => ['title' => 'Clinic Consultation', 'back' => 'clinic_consultation.php'],
    'Medical Examination' => ['title' => 'Medical Examination', 'back' => 'medical_examinations.php'],
    'Medical Certificate Request' => ['title' => 'Medical Certificate Request', 'back' => 'health_documentation.php'],
    'Walk-In Medical Certificate' => ['title' => 'Walk-In Medical Certificate', 'back' => 'health_documentation.php'],
    'Referral' => ['title' => 'Referral', 'back' => 'clinic_operations.php?view=referrals'],
    'Incident' => ['title' => 'Incident / First Aid', 'back' => 'clinic_operations.php?view=incidents']
];

$recordType = is_string($_GET['type'] ?? null) ? trim($_GET['type']) : '';
$recordId = is_string($_GET['id'] ?? null) ? trim($_GET['id']) : '';
$historyRows = [];
$errorMessage = '';

if (
    !isset($historyTypes[$recordType]) ||
    $recordId === '' ||
    !ctype_digit($recordId) ||
    (int)$recordId < 1
) {
    $errorMessage = 'Select a valid clinic record to view its history.';
} else {
    try {
        rbacEnsureClinicalHistoryTable($conn);
        $stmt = $conn->prepare(
            'SELECT action, actor_name, actor_role, before_data, after_data, created_at
             FROM clinic_record_history
             WHERE record_type = ? AND record_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT 100'
        );
        if (!$stmt) {
            throw new mysqli_sql_exception('Unable to prepare clinic history query: ' . $conn->error);
        }

        $stmt->bind_param('ss', $recordType, $recordId);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $historyRows[] = $row;
        }
        $stmt->close();

        rbacLog(
            $conn,
            'view',
            'Clinical Record History',
            $recordType,
            $recordId,
            'Clinic staff viewed a record history'
        );
    } catch (mysqli_sql_exception $exception) {
        error_log('Clinic record history query failed: ' . $exception->getMessage());
        $errorMessage = 'Unable to retrieve this record history.';
    }
}

$recordTitle = $historyTypes[$recordType]['title'] ?? 'Clinic Record';
$backLink = $historyTypes[$recordType]['back'] ?? 'staff_dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Record History | SHRCMS</title>
    <link rel="stylesheet" href="../../css/Shared/style.css?v=20261122-steady-buttons">
    <link rel="stylesheet" href="../../css/Staff/staff-dashboard.css?v=20261201-staff-header-search-fix">
    <link rel="stylesheet" href="../../css/Staff/staff-portal-theme.css?v=20261201-staff-header-radius-fix">
    <style>
        .clinic-history-content { max-width: 1200px; margin: 0 auto; }
        .clinic-history-event { margin: 0 0 18px; padding: 20px; border: 1px solid #dfe7ed; border-radius: 14px; background: #fff; }
        .clinic-history-event header { display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 14px; }
        .clinic-history-event h2, .clinic-history-snapshot h3 { margin: 0 0 6px; }
        .clinic-history-meta { margin: 0; color: #64748b; }
        .clinic-history-snapshots { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .clinic-history-snapshot { min-width: 0; padding: 14px; border-radius: 10px; background: #f8fafc; }
        .clinic-history-snapshot pre { max-height: 360px; overflow: auto; margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; font: 13px/1.6 Consolas, monospace; }
        .clinic-history-empty { padding: 24px; border: 1px solid #dfe7ed; border-radius: 14px; background: #fff; }
        .clinic-history-back { display: inline-flex; margin-bottom: 18px; }
        @media (max-width: 760px) { .clinic-history-snapshots { grid-template-columns: 1fr; } }
    </style>
</head>
<body class="staff-dashboard-body">
    <aside class="staff-sidebar">
        <a href="staff_dashboard.php" class="staff-brand">
            <img src="../../image/logo2.png" alt="SHRCMS Logo">
            <div><h2>SHRCMS</h2><p>Student Health Record</p></div>
        </a>
        <p class="sidebar-label">STAFF MENU</p>
        <nav class="staff-nav">
            <a href="staff_dashboard.php">Dashboard</a>
            <a href="clinic_consultation.php">Clinic Consultation</a>
            <a href="student_profiles.php">Student Profiles</a>
            <a href="clinic_operations.php?view=passes">Clinic Operations</a>
            <a href="health_documentation.php">Health Documentation</a>
            <a href="medical_examinations.php">Medical Examinations</a>
            <a href="medicine_inventory.php">Medicine Inventory</a>
            <a href="clinic_reports.php">Clinic Reports</a>
            <a href="staff_profile.php">My Profile</a>
            <?php require __DIR__ . '/sidebar-profile.php'; ?>
            <a href="../logout.php" class="logout-link">Log Out</a>
        </nav>
    </aside>

    <main class="staff-main clinic-history-content">
        <header class="staff-header">
            <div>
                <p class="staff-page-breadcrumb">
                    <span>Pages</span><span aria-hidden="true">/</span>
                    <span aria-current="page">Record History</span>
                </p>
                <h1><?= e($recordTitle) ?> History</h1>
                <p>Record #<?= e($recordId) ?> · recent revisions</p>
            </div>
            <?php require __DIR__ . '/staff-header-controls.php'; ?>
        </header>

        <a class="clinic-history-back" href="<?= e($backLink) ?>">Back to <?= e($recordTitle) ?></a>

        <?php if ($errorMessage !== ''): ?>
            <div class="health-record-notice" role="alert"><?= e($errorMessage) ?></div>
        <?php elseif (!$historyRows): ?>
            <div class="clinic-history-empty">
                <h2>No history has been recorded yet</h2>
                <p>Changes made before history tracking was enabled are not available here.</p>
            </div>
        <?php else: ?>
            <?php foreach ($historyRows as $history): ?>
                <?php
                $beforeSnapshot = formatHistorySnapshot($history['before_data']);
                $afterSnapshot = formatHistorySnapshot($history['after_data']);
                ?>
                <article class="clinic-history-event">
                    <header>
                        <div>
                            <h2><?= e(ucfirst($history['action'])) ?></h2>
                            <p class="clinic-history-meta">
                                <?= e($history['actor_name']) ?> (<?= e($history['actor_role']) ?>)
                                · <?= e(date('M d, Y h:i A', strtotime($history['created_at']))) ?>
                            </p>
                        </div>
                    </header>
                    <div class="clinic-history-snapshots">
                        <section class="clinic-history-snapshot">
                            <h3>Before</h3>
                            <?php if ($beforeSnapshot === null): ?>
                                <p>No previous version.</p>
                            <?php else: ?>
                                <pre><?= e($beforeSnapshot) ?></pre>
                            <?php endif; ?>
                        </section>
                        <section class="clinic-history-snapshot">
                            <h3>After</h3>
                            <?php if ($afterSnapshot === null): ?>
                                <p>Record removed.</p>
                            <?php else: ?>
                                <pre><?= e($afterSnapshot) ?></pre>
                            <?php endif; ?>
                        </section>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</body>
</html>
<?php $conn->close(); ?>
