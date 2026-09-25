<?php

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php create-installer-admin.php <config-file>\n");
    exit(1);
}

$configFile = $argv[1];

if (!is_file($configFile)) {
    fwrite(STDERR, "Admin configuration file not found.\n");
    exit(1);
}

$json = file_get_contents($configFile);
$json = preg_replace('/^\xEF\xBB\xBF/', '', $json);
$config = json_decode($json, true);

if (!is_array($config)) {
    fwrite(STDERR, "Invalid admin configuration.\n");
    exit(1);
}

$username = trim((string)($config['username'] ?? ''));
$email    = trim((string)($config['email'] ?? ''));
$password = (string)($config['password'] ?? '');

if ($username === '' || strlen($username) > 50) {
    fwrite(STDERR, "Invalid username.\n");
    exit(1);
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Invalid email address.\n");
    exit(1);
}

if (strlen($password) < 10) {
    fwrite(STDERR, "Password must be at least 10 characters.\n");
    exit(1);
}

require_once __DIR__ . '/includes/env.php';
load_env(__DIR__ . '/.env');

$host   = env('DB_HOST', '127.0.0.1');
$user   = env('DB_USER', '');
$pass   = env('DB_PASS', '');
$dbname = env('DB_NAME', 'cbt_system');
$port   = (int) env('DB_PORT', 3306);

$conn = new mysqli($host, $user, $pass, $dbname, $port);

if ($conn->connect_error) {
    fwrite(STDERR, "Database connection failed: {$conn->connect_error}\n");
    exit(1);
}

$conn->set_charset('utf8mb4');
$existingAdminResult = $conn->query(
    "SELECT COUNT(*) AS admin_count FROM admins"
);

if (!$existingAdminResult) {
    fwrite(STDERR, "Could not check existing administrator accounts.\n");
    exit(1);
}

$existingAdminRow = $existingAdminResult->fetch_assoc();
$existingAdminCount = (int)($existingAdminRow['admin_count'] ?? 0);

if ($existingAdminCount > 0) {
    fwrite(STDOUT, "Existing administrator account detected. Preserving existing administrator accounts.\n");
    $conn->close();
    exit(0);
}


$hashed = password_hash($password, PASSWORD_DEFAULT);

$stmt = $conn->prepare(
    "INSERT INTO admins (username, email, password) VALUES (?, NULLIF(?, ''), ?)"
);

if (!$stmt) {
    fwrite(STDERR, "Failed to prepare admin creation query.\n");
    exit(1);
}

$stmt->bind_param('sss', $username, $email, $hashed);

if (!$stmt->execute()) {
    fwrite(STDERR, "Failed to create administrator: {$stmt->error}\n");
    exit(1);
}

fwrite(STDOUT, "Administrator account created successfully.\n");
exit(0);



