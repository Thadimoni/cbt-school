<?php
/**
 * Application bootstrap: environment, database connection, session, security headers.
 * Every entry-point script includes this file first.
 */

require_once __DIR__ . '/includes/env.php';
load_env(__DIR__ . '/.env');

$app_env = env('APP_ENV', 'production'); // 'production' or 'development'
$is_https = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
    ($_SERVER['SERVER_PORT'] ?? null) == 443 ||
    (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
);

// --- Error handling -------------------------------------------------------
// Never show raw PHP errors/DB errors to visitors in production; log instead.
if ($app_env === 'production') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}
ini_set('log_errors', '1');

// --- Secure session settings ----------------------------------------------
ini_set('session.cookie_httponly', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.cookie_secure', $is_https ? '1' : '0');
ini_set('session.use_strict_mode', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Invalidate authenticated admin sessions created before a password change.
// The login stores a fingerprint of the password hash; after a reset the hash
// changes, so all older sessions are rejected on their next request.
if (isset($_SESSION['admin_id'])) {
    if (empty($_SESSION['admin_password_fingerprint'])) {
        unset($_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_password_fingerprint']);
    }
}

// --- Database connection ---------------------------------------------------
// Credentials come from the environment (.env in development, real env vars
// in production) — never hardcoded and never committed to source control.
$host   = env('DB_HOST', '127.0.0.1');
$user   = env('DB_USER', '');
$pass   = env('DB_PASS', '');
$dbname = env('DB_NAME', 'cbt_system');
$port   = (int) env('DB_PORT', 3306);

mysqli_report(MYSQLI_REPORT_OFF); // we check errors explicitly below
$conn = @new mysqli($host, $user, $pass, $dbname, $port);

if ($conn->connect_error) {
    error_log('Database connection failed: ' . $conn->connect_error);
    http_response_code(500);
    die($app_env === 'production'
        ? 'Service temporarily unavailable. Please try again shortly.'
        : 'Database connection failed: ' . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

if (isset($_SESSION['admin_id'], $_SESSION['admin_password_fingerprint'])) {
    $sessionAdminId = (int) $_SESSION['admin_id'];
    $sessionAdminStmt = $conn->prepare("SELECT password FROM admins WHERE id = ? LIMIT 1");
    if (!$sessionAdminStmt) {
        unset($_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_password_fingerprint']);
    } else {
        $sessionAdminStmt->bind_param('i', $sessionAdminId);
        $sessionAdminStmt->execute();
        $sessionAdminRow = $sessionAdminStmt->get_result()->fetch_assoc();
        if (!$sessionAdminRow || !hash_equals(
            $_SESSION['admin_password_fingerprint'],
            hash('sha256', $sessionAdminRow['password'])
        )) {
            unset($_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_password_fingerprint']);
        }
    }
}

date_default_timezone_set(env('APP_TIMEZONE', 'Africa/Lagos'));

// --- Basic security headers -------------------------------------------------
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer-when-downgrade');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self';");

// --- Shared helpers ----------------------------------------------------------
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/throttle.php';

/** Escape output for safe HTML display. */
function sanitize($data)
{
    return htmlspecialchars(trim((string) $data), ENT_QUOTES, 'UTF-8');
}

/** Require an authenticated student session, or redirect to the login page. */
function require_student_login(string $redirect = 'index.php'): void
{
    if (!isset($_SESSION['student_id'])) {
        header("Location: $redirect");
        exit();
    }
}

/** Require an authenticated admin session, or redirect to the admin login page. */
function require_admin_login(string $redirect = 'index.php'): void
{
    if (!isset($_SESSION['admin_id'])) {
        header("Location: $redirect");
        exit();
    }
}
