<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

function shrcmsMailConfig(): array
{
    $config = [
        'host' => $_ENV['SHRCMS_SMTP_HOST'] ?? getenv('SHRCMS_SMTP_HOST') ?: '',
        'port' => $_ENV['SHRCMS_SMTP_PORT'] ?? getenv('SHRCMS_SMTP_PORT') ?: '',
        'username' => $_ENV['SHRCMS_SMTP_USERNAME'] ?? getenv('SHRCMS_SMTP_USERNAME') ?: '',
        'password' => $_ENV['SHRCMS_SMTP_PASSWORD'] ?? getenv('SHRCMS_SMTP_PASSWORD') ?: '',
        'encryption' => $_ENV['SHRCMS_SMTP_ENCRYPTION'] ?? getenv('SHRCMS_SMTP_ENCRYPTION') ?: '',
        'from_email' => $_ENV['SHRCMS_MAIL_FROM_ADDRESS'] ?? getenv('SHRCMS_MAIL_FROM_ADDRESS') ?: '',
        'from_name' => $_ENV['SHRCMS_MAIL_FROM_NAME'] ?? getenv('SHRCMS_MAIL_FROM_NAME') ?: 'SHRCMS',
        'base_url' => $_ENV['SHRCMS_BASE_URL'] ?? getenv('SHRCMS_BASE_URL') ?: ''
    ];

    $localConfigPath = __DIR__ . '/mail-config.local.php';
    if (is_file($localConfigPath)) {
        $localConfig = require $localConfigPath;
        if (!is_array($localConfig)) {
            throw new RuntimeException('The local mail configuration must return an array.');
        }
        $config = array_merge($config, $localConfig);
    }

    $required = ['host', 'port', 'username', 'password', 'encryption', 'from_email', 'base_url'];
    foreach ($required as $key) {
        if (!isset($config[$key]) || trim((string)$config[$key]) === '') {
            throw new RuntimeException('Mail configuration is missing: ' . $key);
        }
    }

    if (!filter_var($config['from_email'], FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('The configured sender email address is invalid.');
    }
    $baseUrlParts = parse_url((string)$config['base_url']);
    if (
        !filter_var($config['base_url'], FILTER_VALIDATE_URL) ||
        !is_array($baseUrlParts) ||
        !in_array(strtolower((string)($baseUrlParts['scheme'] ?? '')), ['http', 'https'], true) ||
        empty($baseUrlParts['host'])
    ) {
        throw new RuntimeException('The configured SHRCMS base URL is invalid.');
    }

    $encryption = strtolower((string)$config['encryption']);
    if (!in_array($encryption, ['tls', 'ssl'], true)) {
        throw new RuntimeException('SMTP encryption must be set to tls or ssl.');
    }

    $config['port'] = filter_var($config['port'], FILTER_VALIDATE_INT);
    if ($config['port'] === false || $config['port'] < 1 || $config['port'] > 65535) {
        throw new RuntimeException('The configured SMTP port is invalid.');
    }
    $config['encryption'] = $encryption;

    return $config;
}

function shrcmsSendPasswordResetEmail(
    string $recipientEmail,
    string $recipientName,
    string $token
): void {
    $autoloadPath = dirname(__DIR__, 2) . '/vendor/autoload.php';
    if (!is_file($autoloadPath)) {
        throw new RuntimeException('PHPMailer is not installed. Run composer install.');
    }
    require_once $autoloadPath;

    $config = shrcmsMailConfig();
    $baseUrl = rtrim((string)$config['base_url'], '/');
    $resetUrl = $baseUrl . '/php/reset_password.php?token=' . rawurlencode($token);

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = (string)$config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = (string)$config['username'];
    $mail->Password = (string)$config['password'];
    $mail->SMTPSecure = $config['encryption'] === 'ssl'
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int)$config['port'];
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->setFrom((string)$config['from_email'], (string)$config['from_name']);
    $mail->addAddress($recipientEmail, $recipientName);
    $mail->isHTML(true);
    $mail->Subject = 'Reset your SHRCMS password';

    $safeResetUrl = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
    $mail->Body = '<p>A password reset was requested for your SHRCMS account.</p>'
        . '<p><a href="' . $safeResetUrl . '">Reset your password</a></p>'
        . '<p>This link expires in one hour. If you did not request this, you can ignore this email.</p>';
    $mail->AltBody = "A password reset was requested for your SHRCMS account.\n\n"
        . "Reset your password using this link: {$resetUrl}\n\n"
        . 'This link expires in one hour. If you did not request this, you can ignore this email.';
    $mail->send();
}
