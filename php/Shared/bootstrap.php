<?php
declare(strict_types=1);

/**
 * SHRCMS Shared Bootstrap
 * Session hardening, security headers, and shared helpers.
 * Include this early in every PHP entry point (before session_start() for cookie settings).
 */

// --- Session cookie hardening (only before session_start) ---
if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
}

// --- Error handling: log errors, never display to end users ---
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Shared output encoding helper
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

// Generate / retrieve a CSRF token for the given session key
if (!function_exists('ensureCsrfToken')) {
    function ensureCsrfToken(string $sessionKey): string
    {
        if (empty($_SESSION[$sessionKey])) {
            $_SESSION[$sessionKey] = bin2hex(random_bytes(32));
        }
        return $_SESSION[$sessionKey];
    }
}

// Validate a submitted CSRF token against the stored one (timing-safe)
if (!function_exists('validateCsrfToken')) {
    function validateCsrfToken(string $sessionKey, string $submittedToken): bool
    {
        $stored = $_SESSION[$sessionKey] ?? '';
        return is_string($submittedToken)
            && is_string($stored)
            && $stored !== ''
            && hash_equals($stored, $submittedToken);
    }
}

// Send security headers (call before any output / HTML)
if (!function_exists('sendSecurityHeaders')) {
    function sendSecurityHeaders(): void
    {
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}

// Auth guard: require logged-in user with one of the allowed roles
if (!function_exists('requireAuth')) {
    function requireAuth(array $allowedRoles, string $redirect = '../login.php'): void
    {
        if (
            !isset($_SESSION['logged_in'])
            || $_SESSION['logged_in'] !== true
            || !isset($_SESSION['user_role'])
            || !in_array($_SESSION['user_role'], $allowedRoles, true)
        ) {
            header('Location: ' . $redirect);
            exit();
        }
    }
}

// Redirect with a flash message (message + type)
if (!function_exists('redirectWithMessage')) {
    function redirectWithMessage(string $url, string $message, string $type = 'success'): void
    {
        header(
            'Location: ' . $url . '?message=' . urlencode($message) . '&type=' . urlencode($type)
        );
        exit();
    }
}