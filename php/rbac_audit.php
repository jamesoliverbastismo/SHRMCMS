<?php
declare(strict_types=1);

function rbacHasRole(array $allowedRoles): bool
{
    $role = (string)($_SESSION['user_role'] ?? '');
    return isset($_SESSION['admin_logged_in'])
        && $_SESSION['admin_logged_in'] === true
        && in_array($role, $allowedRoles, true);
}

function rbacRequireRole(array $allowedRoles, string $redirect = 'login.php'): void
{
    if (!rbacHasRole($allowedRoles)) {
        header('Location: ' . $redirect);
        exit();
    }
}

function rbacSessionTarget(): string
{
    if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
        return 'login.php';
    }
    $role = (string)($_SESSION['user_role'] ?? '');
    if ($role === 'Administrator') {
        return 'Admin_Dashboard/admin_dashboard.php';
    }
    if ($role === 'Staff') {
        return 'Staff_Dashboard/staff_dashboard.php';
    }
    if ($role === 'Teacher') {
        return 'Teacher_Dashboard/teacher_dashboard.php';
    }
    if ($role === 'Student') {
        return 'Student_Dashboard/student_dashboard.php';
    }
    return 'login.php';
}

function rbacEnsureTeacherReturnSchema(mysqli $conn): void
{
    $teacherTable = 'staff';
    $tableType = $conn->prepare(
        'SELECT TABLE_TYPE FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'staff\' LIMIT 1'
    );
    $tableType->execute();
    if ($tableType->get_result()->fetch_column() === 'VIEW') {
        $teacherTable = 'users';
    }
    $tableType->close();

    $conn->query(
        'CREATE TABLE IF NOT EXISTS teacher_course_assignments (
            id INT NOT NULL AUTO_INCREMENT,
            teacher_id INT NOT NULL,
            course_year VARCHAR(50) NOT NULL,
            can_view_passes TINYINT(1) NOT NULL DEFAULT 0,
            can_view_authorization TINYINT(1) NOT NULL DEFAULT 0,
            can_view_return_records TINYINT(1) NOT NULL DEFAULT 0,
            can_confirm_returns TINYINT(1) NOT NULL DEFAULT 0,
            can_review TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_teacher_course (teacher_id, course_year),
            CONSTRAINT fk_tca_teacher FOREIGN KEY (teacher_id) REFERENCES ' . $teacherTable . '(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $assignmentColumns = [];
    $assignmentResult = $conn->query('SHOW COLUMNS FROM teacher_course_assignments');
    while ($column = $assignmentResult->fetch_assoc()) {
        $assignmentColumns[$column['Field']] = true;
    }
    $assignmentResult->free();

    if (!isset($assignmentColumns['can_confirm_returns'])) {
        $conn->query(
            'ALTER TABLE teacher_course_assignments
             ADD COLUMN can_confirm_returns TINYINT(1) NOT NULL DEFAULT 0
             AFTER can_view_return_records'
        );
    }

    $passColumns = [];
    $passResult = $conn->query('SHOW COLUMNS FROM clinic_passes');
    while ($column = $passResult->fetch_assoc()) {
        $passColumns[$column['Field']] = true;
    }
    $passResult->free();

    if (!isset($passColumns['teacher_confirmed_return_at'])) {
        $conn->query(
            'ALTER TABLE clinic_passes
             ADD COLUMN teacher_confirmed_return_at DATETIME DEFAULT NULL
             AFTER returned_at'
        );
    }

    if (!isset($passColumns['return_confirmed_by_teacher_id'])) {
        $conn->query(
            'ALTER TABLE clinic_passes
             ADD COLUMN return_confirmed_by_teacher_id INT DEFAULT NULL
             AFTER returned_at'
        );
    }
}

function rbacEnsureAuditTable(mysqli $conn): void
{
    try {
        $created = $conn->query(
            'CREATE TABLE IF NOT EXISTS audit_trail (
                id INT NOT NULL AUTO_INCREMENT,
                actor_name VARCHAR(100) NOT NULL,
                actor_role VARCHAR(50) NOT NULL,
                actor_user_id INT DEFAULT NULL,
                action VARCHAR(100) NOT NULL,
                module VARCHAR(100) NOT NULL,
                record_type VARCHAR(100) DEFAULT NULL,
                record_id VARCHAR(100) DEFAULT NULL,
                details TEXT DEFAULT NULL,
                ip_address VARCHAR(45) DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                INDEX idx_audit_created (created_at),
                INDEX idx_audit_actor_role (actor_role),
                INDEX idx_audit_module (module)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        if (!$created) {
            error_log('Unable to ensure audit_trail table: ' . $conn->error);
        }
    } catch (mysqli_sql_exception $exception) {
        error_log('Unable to ensure audit_trail table: ' . $exception->getMessage());
    }
}

function rbacLog(mysqli $conn, string $action, string $module, string $recordType = '', string $recordId = '', string $details = ''): bool
{
    rbacEnsureAuditTable($conn);
    $actorName = (string)($_SESSION['admin_username'] ?? 'Unknown');
    $actorRole = (string)($_SESSION['user_role'] ?? 'Unknown');
    $actorUserId = (int)($_SESSION['user_id'] ?? 0);
    $ipAddress = (string)(
        $_SERVER['REMOTE_ADDR'] ??
        $_SERVER['HTTP_X_FORWARDED_FOR'] ??
        ''
    );
    $ipAddress = substr(trim($ipAddress), 0, 45);
    if ($actorUserId < 1) {
        $actorUserId = 0;
    }

    try {
        $stmt = $conn->prepare(
            'INSERT INTO audit_trail
             (actor_name, actor_role, actor_user_id, action, module, record_type, record_id, details, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$stmt) {
            error_log('Unable to prepare audit event: ' . $conn->error);
            return false;
        }

        $recordType = $recordType !== '' ? $recordType : null;
        $recordId = $recordId !== '' ? $recordId : null;
        $details = $details !== '' ? $details : null;
        $stmt->bind_param(
            'ssissssss',
            $actorName,
            $actorRole,
            $actorUserId,
            $action,
            $module,
            $recordType,
            $recordId,
            $details,
            $ipAddress
        );
        $logged = $stmt->execute();
        if (!$logged) {
            error_log('Unable to write audit event: ' . $stmt->error);
        }
        $stmt->close();

        return $logged;
    } catch (mysqli_sql_exception $exception) {
        error_log('Unable to write audit event: ' . $exception->getMessage());
        return false;
    }
}

function rbacEnsureClinicalHistoryTable(mysqli $conn): void
{
    static $tableReady = false;
    if ($tableReady) {
        return;
    }

    try {
        $created = $conn->query(
            'CREATE TABLE IF NOT EXISTS clinic_record_history (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                record_type VARCHAR(80) NOT NULL,
                record_id VARCHAR(100) NOT NULL,
                action VARCHAR(30) NOT NULL,
                actor_user_id INT DEFAULT NULL,
                actor_name VARCHAR(100) NOT NULL,
                actor_role VARCHAR(50) NOT NULL,
                before_data LONGTEXT DEFAULT NULL,
                after_data LONGTEXT DEFAULT NULL,
                ip_address VARCHAR(45) DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                INDEX idx_clinic_history_record (record_type, record_id, created_at),
                INDEX idx_clinic_history_actor (actor_user_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        if (!$created) {
            error_log('Unable to ensure clinic_record_history table: ' . $conn->error);
        } else {
            $tableReady = true;
        }
    } catch (mysqli_sql_exception $exception) {
        error_log('Unable to ensure clinic_record_history table: ' . $exception->getMessage());
    }
}

function rbacFetchClinicalRecordSnapshot(mysqli $conn, string $table, int $recordId): ?array
{
    $allowedTables = [
        'consultations',
        'medical_examinations',
        'clinic_passes',
        'clinic_referrals',
        'incident_records',
        'med_cert_requests'
    ];
    if (!in_array($table, $allowedTables, true) || $recordId < 1) {
        throw new InvalidArgumentException('Invalid clinical history record lookup.');
    }

    $stmt = $conn->prepare("SELECT * FROM `{$table}` WHERE id = ? LIMIT 1");
    if (!$stmt) {
        throw new mysqli_sql_exception('Unable to prepare clinical history snapshot query: ' . $conn->error);
    }

    $stmt->bind_param('i', $recordId);
    $stmt->execute();
    $snapshot = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $snapshot ?: null;
}

function rbacLogClinicalHistory(
    mysqli $conn,
    string $recordType,
    string $recordId,
    string $action,
    ?array $beforeData,
    ?array $afterData
): bool {
    $beforeJson = $beforeData === null
        ? null
        : json_encode($beforeData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $afterJson = $afterData === null
        ? null
        : json_encode($afterData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    if (
        ($beforeData !== null && $beforeJson === false) ||
        ($afterData !== null && $afterJson === false)
    ) {
        error_log('Unable to serialize clinic record history snapshot.');
        return false;
    }

    $actorUserId = (int)($_SESSION['user_id'] ?? 0);
    $actorName = mb_substr((string)($_SESSION['admin_username'] ?? 'Unknown'), 0, 100);
    $actorRole = mb_substr((string)($_SESSION['user_role'] ?? 'Unknown'), 0, 50);
    $ipAddress = substr(
        trim((string)($_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')),
        0,
        45
    );

    try {
        $stmt = $conn->prepare(
            'INSERT INTO clinic_record_history
             (record_type, record_id, action, actor_user_id, actor_name, actor_role,
              before_data, after_data, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$stmt) {
            error_log('Unable to prepare clinic history event: ' . $conn->error);
            return false;
        }

        $stmt->bind_param(
            'sssisssss',
            $recordType,
            $recordId,
            $action,
            $actorUserId,
            $actorName,
            $actorRole,
            $beforeJson,
            $afterJson,
            $ipAddress
        );
        $logged = $stmt->execute();
        if (!$logged) {
            error_log('Unable to write clinic history event: ' . $stmt->error);
        }
        $stmt->close();

        return $logged;
    } catch (mysqli_sql_exception $exception) {
        error_log('Unable to write clinic history event: ' . $exception->getMessage());
        return false;
    }
}
