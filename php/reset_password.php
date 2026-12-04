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

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$token = trim($_GET['token'] ?? '');
$error = '';
$success = '';
$csrfToken = ensureCsrfToken('reset_password_csrf');

// Validate the reset token
$userRecord = null;
if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $tokenHash = hash('sha256', $token);
    $stmt = $conn->prepare(
        'SELECT user_type, user_id, expires_at, used_at
         FROM password_resets
         WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()
         LIMIT 1'
    );
    $stmt->bind_param('s', $tokenHash);
    $stmt->execute();
    $userRecord = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if (!$userRecord) {
    http_response_code(400);
    sendSecurityHeaders();
    $invalidToken = true;
} else {
    $invalidToken = false;
    $userType = $userRecord['user_type'];
    $userId = (int)$userRecord['user_id'];
}

if (!$invalidToken && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $submittedCsrf = $_POST['csrf_token'] ?? '';

    if (!validateCsrfToken('reset_password_csrf', $submittedCsrf)) {
        $error = 'Your form expired. Refresh the page and try again.';
    } elseif (!is_string($newPassword) || strlen($newPassword) < 12) {
        $error = 'Password must be at least 12 characters.';
    } elseif ($newPassword !== $confirmPassword) {
        $error = 'The new passwords do not match.';
    } else {
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

        try {
            $conn->begin_transaction();
            $usedStmt = $conn->prepare(
                'UPDATE password_resets SET used_at = NOW()
                 WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()'
            );
            $usedStmt->bind_param('s', $tokenHash);
            $usedStmt->execute();
            $tokenConsumed = $usedStmt->affected_rows === 1;
            $usedStmt->close();

            if (!$tokenConsumed) {
                throw new RuntimeException('Password reset token was already consumed.');
            }

            if ($userType === 'admin') {
                $stmt = $conn->prepare('UPDATE admin SET password = ? WHERE id = ?');
            } elseif ($userType === 'teacher') {
                $stmt = $conn->prepare('UPDATE teachers SET password = ? WHERE id = ?');
            } elseif ($userType === 'staff') {
                $stmt = $conn->prepare('UPDATE staff SET password = ? WHERE id = ?');
            } else {
                $stmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
            }
            $stmt->bind_param('si', $newHash, $userId);
            $stmt->execute();
            $accountUpdated = $stmt->affected_rows === 1;
            $stmt->close();

            if (!$accountUpdated) {
                throw new RuntimeException('Password reset account was not found.');
            }

            $conn->commit();
            session_regenerate_id(true);
            header(
                'Location: login.php?message=' .
                urlencode('Your password has been reset. Please log in.') . '&type=success'
            );
            exit();
        } catch (Throwable $exception) {
            $conn->rollback();
            error_log('Password reset update failed: ' . $exception->getMessage());
            $error = 'Unable to reset your password. Please try again.';
        }
    }
}

sendSecurityHeaders();

if ($invalidToken): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invalid Reset Token - SHRCMS</title>
    <link rel="stylesheet" href="../css/Shared/style.css?v=20261122-steady-buttons">
</head>
<body class="login-wrapper">
    <main class="login-card">
        <section class="login-right-section">
            <div class="login-brand-mark">
                <img src="../image/logo2.png" alt="SHRCMS logo">
            </div>
            <h2>Invalid Reset Token</h2>
            <p>This password reset link is invalid or has expired. Please request a new one.</p>
            <p><a href="forgot_password.php">Request a new reset link</a></p>
        </section>
    </main>
    <script src="../js/shrcms-theme.js?v=20261203-unified-dark" defer></script>
</body>
</html>
<?php
    exit();
endif;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - SHRCMS</title>
    <link rel="stylesheet" href="../css/Shared/style.css?v=20261122-steady-buttons">
</head>
<body class="login-wrapper">
    <main class="login-card">
        <section class="login-right-section" aria-labelledby="reset-title">
            <div class="login-brand-mark">
                <img src="../image/logo2.png" alt="SHRCMS logo">
            </div>
            <h2 id="reset-title">Reset Password</h2>
            <p class="login-subtitle">Create a new password (at least 12 characters)</p>

            <?php if ($error !== ''): ?>
                <div class="login-error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="login-success" role="status"><?= e($success) ?></div>
            <?php endif; ?>

            <form action="reset_password.php?token=<?= e($token) ?>" method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="login-input-group">
                    <img class="input-icon" src="../image/login-lock-icon.svg" alt="" aria-hidden="true">
                    <input
                        id="new-password"
                        name="new_password"
                        type="password"
                        required
                        minlength="12"
                        autocomplete="new-password"
                        aria-label="New password"
                        placeholder="New password">
                </div>

                <div class="login-input-group">
                    <img class="input-icon" src="../image/login-lock-icon.svg" alt="" aria-hidden="true">
                    <input
                        id="confirm-password"
                        name="confirm_password"
                        type="password"
                        required
                        minlength="12"
                        autocomplete="new-password"
                        aria-label="Confirm new password"
                        placeholder="Confirm new password">
                </div>

                <button type="submit" class="login-submit-btn">
                    <span>Reset Password</span>
                </button>
            </form>

            <p class="login-return"><a href="login.php">Back to login</a></p>
        </section>
    </main>
    <script src="../js/shrcms-theme.js?v=20261203-unified-dark" defer></script>
</body>
</html>