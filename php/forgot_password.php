<?php
declare(strict_types=1);

// Session cookie hardening (must be set before session_start)
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    ini_set('session.cookie_secure', '1');
}

session_start();
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/Shared/bootstrap.php';

$conn->set_charset('utf8mb4');
require_once __DIR__ . '/Shared/mailer.php';

// Ensure password_resets table exists
$conn->query(
    'CREATE TABLE IF NOT EXISTS password_resets (
        id INT NOT NULL AUTO_INCREMENT,
        user_type VARCHAR(20) NOT NULL,
        user_id INT NOT NULL,
        token_hash VARCHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        INDEX idx_password_resets_token (token_hash),
        INDEX idx_password_resets_user (user_type, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function hasUnifiedRoleColumns(mysqli $conn): bool
{
    $result = $conn->query('SHOW COLUMNS FROM users');
    if (!$result) {
        return false;
    }
    $columns = [];
    while ($row = $result->fetch_assoc()) {
        $columns[$row['Field']] = true;
    }
    $result->free();
    return isset(
        $columns['staff_id_no'],
        $columns['teacher_id_no'],
        $columns['parent_id_no']
    );
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $schoolId = trim($_POST['school_id'] ?? '');

    if ($schoolId === '') {
        $error = 'Please enter your School ID, Staff ID, or Teacher ID.';
    } else {
        $userId = null;
        $userType = null;
        $recipientEmail = '';
        $recipientName = '';

        // Check admin
        $stmt = $conn->prepare('SELECT id, email, username FROM admin WHERE admin_id_no = ? LIMIT 1');
        $stmt->bind_param('s', $schoolId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            $userId = (int)$row['id'];
            $userType = 'admin';
            $recipientEmail = trim((string)($row['email'] ?? ''));
            $recipientName = (string)($row['username'] ?? '');
        }

        // All non-administrator role accounts use a single users row.
        if (!$userId) {
            if (hasUnifiedRoleColumns($conn)) {
                $stmt = $conn->prepare(
                    "SELECT id, COALESCE(NULLIF(email, ''), student_contact_email) AS email, name
                     FROM users
                     WHERE student_id_no = ? OR staff_id_no = ? OR teacher_id_no = ?
                        OR parent_id_no = ?
                        OR (LOWER(role) = 'parent' AND email = ?)
                     LIMIT 2"
                );
                $stmt->bind_param('sssss', $schoolId, $schoolId, $schoolId, $schoolId, $schoolId);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result->num_rows === 1 ? $result->fetch_assoc() : null;
                if ($result->num_rows > 1) {
                    error_log('Password reset requested with an ambiguous role login ID.');
                }
                $stmt->close();
                if ($row) {
                    $userId = (int)$row['id'];
                    $userType = 'user';
                    $recipientEmail = trim((string)($row['email'] ?? ''));
                    $recipientName = (string)($row['name'] ?? '');
                }
            } else {
                $stmt = $conn->prepare('SELECT id, email, fullname FROM teachers WHERE teacher_id_no = ? LIMIT 1');
                $stmt->bind_param('s', $schoolId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    $userId = (int)$row['id'];
                    $userType = 'teacher';
                    $recipientEmail = trim((string)($row['email'] ?? ''));
                    $recipientName = (string)($row['fullname'] ?? '');
                }
                if (!$userId) {
                    $stmt = $conn->prepare('SELECT id, email, fullname FROM staff WHERE staff_id_no = ? LIMIT 1');
                    $stmt->bind_param('s', $schoolId);
                    $stmt->execute();
                    $row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if ($row) {
                        $userId = (int)$row['id'];
                        $userType = 'staff';
                        $recipientEmail = trim((string)($row['email'] ?? ''));
                        $recipientName = (string)($row['fullname'] ?? '');
                    }
                }
                if (!$userId) {
                    $stmt = $conn->prepare('SELECT id, email, name FROM users WHERE student_id_no = ? LIMIT 1');
                    $stmt->bind_param('s', $schoolId);
                    $stmt->execute();
                    $row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if ($row) {
                        $userId = (int)$row['id'];
                        $userType = 'user';
                        $recipientEmail = trim((string)($row['email'] ?? ''));
                        $recipientName = (string)($row['name'] ?? '');
                    }
                }
            }
        }

        // Always respond generically to prevent user enumeration
        $success = 'If an account exists for this ID and has a registered email, reset instructions will be sent.';

        if ($userId && $userType && filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            // Invalidate any existing unused tokens for this user
            $stmt = $conn->prepare(
                'UPDATE password_resets SET used_at = NOW()
                 WHERE user_type = ? AND user_id = ? AND used_at IS NULL'
            );
            $stmt->bind_param('si', $userType, $userId);
            $stmt->execute();
            $stmt->close();

            // Create new reset token (valid for 1 hour)
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            $stmt = $conn->prepare(
                'INSERT INTO password_resets (user_type, user_id, token_hash, expires_at)
                 VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))'
            );
            $stmt->bind_param('sis', $userType, $userId, $tokenHash);
            $stmt->execute();
            $resetId = (int)$conn->insert_id;
            $stmt->close();

            try {
                shrcmsSendPasswordResetEmail($recipientEmail, $recipientName, $token);
            } catch (Throwable $exception) {
                $revokeStmt = $conn->prepare(
                    'UPDATE password_resets SET used_at = NOW()
                     WHERE id = ? AND used_at IS NULL'
                );
                $revokeStmt->bind_param('i', $resetId);
                $revokeStmt->execute();
                $revokeStmt->close();
                error_log('Password reset email delivery failed: ' . $exception->getMessage());
            }
        } elseif ($userId && $userType) {
            error_log('Password reset requested for an account without a valid email address.');
        }
    }
}

sendSecurityHeaders();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - SHRCMS</title>
    <link rel="stylesheet" href="../css/Shared/style.css?v=20261130-login-back">
</head>
<body class="login-wrapper">
    <main class="login-card">
        <a
            href="login.php"
            class="login-back-button"
            aria-label="Back to login"
            title="Back to login">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M19 12H5m7 7-7-7 7-7" />
            </svg>
        </a>
        <section class="login-right-section" aria-labelledby="reset-title">
            <div class="login-brand-mark">
                <img src="../image/logo2.png" alt="SHRCMS logo">
            </div>
            <h2 id="reset-title">Forgot Password</h2>
            <p class="login-subtitle">Enter your School ID, Staff ID, Teacher ID, or parent email</p>

            <?php if ($error !== ''): ?>
                <div class="login-error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="login-success" role="status"><?= e($success) ?></div>
            <?php endif; ?>

            <form action="forgot_password.php" method="POST" novalidate>
                <div class="login-input-group">
                    <img class="input-icon" src="../image/login-id-icon.svg" alt="" aria-hidden="true">
                    <input
                        type="text"
                        name="school_id"
                        required
                        maxlength="50"
                        autocomplete="username"
                        aria-label="School ID, Staff ID, Teacher ID, or parent email"
                        placeholder="Enter your ID or email"
                        value="<?= e($_POST['school_id'] ?? '') ?>">
                </div>

                <button type="submit" class="login-submit-btn">
                    <span>Send Reset Link</span>
                </button>
            </form>
        </section>
    </main>
    <script src="../js/shrcms-theme.js?v=20261203-unified-dark" defer></script>
</body>
</html>