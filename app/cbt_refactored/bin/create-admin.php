#!/usr/bin/env php
<?php
/**
 * Create or reset an admin account. CLI-only — this used to be a public,
 * unauthenticated web page (admin/create-admin.php) that reset the admin
 * password to a hardcoded "admin123" for anyone who requested it. That was
 * a critical vulnerability and has been removed; use this script instead:
 *
 *   php bin/create-admin.php <username> [email]
 *
 * You will be prompted for a password (input is not echoed where the
 * terminal supports it). The password is hashed with password_hash()
 * before being stored — it is never kept in plain text.
 *
 * The optional [email] is stored on the account and is required for that
 * admin to be able to use the "Forgot password?" self-service reset flow
 * (admin/forgot-password.php) — accounts with no email on file can only be
 * reset by re-running this script.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('This script can only be run from the command line.');
}

require_once __DIR__ . '/../includes/env.php';
load_env(__DIR__ . '/../.env');

$host   = env('DB_HOST', '127.0.0.1');
$user   = env('DB_USER', '');
$pass   = env('DB_PASS', '');
$dbname = env('DB_NAME', 'cbt_system');
$port   = (int) env('DB_PORT', 3306);

$username = $argv[1] ?? null;
$email = $argv[2] ?? null;
if (!$username) {
    fwrite(STDERR, "Usage: php bin/create-admin.php <username> [email]\n");
    exit(1);
}
if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "That doesn't look like a valid email address.\n");
    exit(1);
}

fwrite(STDOUT, "Password: ");
if (stripos(PHP_OS, 'WIN') === 0) {
    // No portable hidden-input on Windows CLI without extra tooling.
    $password = trim(fgets(STDIN));
} else {
    system('stty -echo');
    $password = trim(fgets(STDIN));
    system('stty echo');
    fwrite(STDOUT, "\n");
}

if (strlen($password) < 10) {
    fwrite(STDERR, "Password must be at least 10 characters.\n");
    exit(1);
}

$conn = new mysqli($host, $user, $pass, $dbname, $port);
if ($conn->connect_error) {
    fwrite(STDERR, "Database connection failed: {$conn->connect_error}\n");
    exit(1);
}

$hashed = password_hash($password, PASSWORD_DEFAULT);

$check = $conn->prepare("SELECT id FROM admins WHERE username = ?");
$check->bind_param("s", $username);
$check->execute();
$exists = $check->get_result()->num_rows > 0;

if ($exists) {
    if ($email !== null) {
        $stmt = $conn->prepare("UPDATE admins SET password = ?, email = ? WHERE username = ?");
        $stmt->bind_param("sss", $hashed, $email, $username);
    } else {
        $stmt = $conn->prepare("UPDATE admins SET password = ? WHERE username = ?");
        $stmt->bind_param("ss", $hashed, $username);
    }
    $ok = $stmt->execute();
    fwrite(STDOUT, $ok ? "Password updated for admin '$username'.\n" : "Failed: {$conn->error}\n");
} else {
    $stmt = $conn->prepare("INSERT INTO admins (username, email, password) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $username, $email, $hashed);
    $ok = $stmt->execute();
    fwrite(STDOUT, $ok ? "Admin '$username' created.\n" : "Failed: {$conn->error}\n");
}

exit($ok ? 0 : 1);
