<?php
include '../config.php';

// Already logged in? Go straight to the dashboard.
if (isset($_SESSION['admin_id'])) {
    header("Location: dashboard.php");
    exit();
}

$lockout_remaining = is_locked_out('admin_login');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $lockout_remaining === 0) {
    csrf_verify();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT id, username, password FROM admins WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    $admin = $result->num_rows > 0 ? $result->fetch_assoc() : null;

    if ($admin && password_verify($password, $admin['password'])) {
        clear_attempts('admin_login');
        session_regenerate_id(true); // prevent session fixation
        $_SESSION['admin_id'] = $admin['id'];
        $_SESSION['admin_username'] = $admin['username'];
        // Bind this session to the current password hash. A password reset
        // automatically invalidates older authenticated admin sessions.
        $_SESSION['admin_password_fingerprint'] = hash('sha256', $admin['password']);
        header("Location: dashboard.php");
        exit();
    }

    record_failed_attempt('admin_login');
    $error = "Invalid username or password";
} elseif ($lockout_remaining > 0) {
    $error = "Too many failed attempts. Try again in " . ceil($lockout_remaining / 60) . " minute(s).";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body class="login-body">
    <div class="login-container">
        <h1>Admin Login</h1>

        <?php if(isset($error)): ?>
            <div class="error-box"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if ($lockout_remaining === 0): ?>
        <form method="POST">
            <?php csrf_field(); ?>
            <input type="text" name="username" placeholder="Admin Username" required>
            <input type="password" name="password" placeholder="Admin Password" required>
            <button type="submit" class="btn-primary">Login</button>
        </form>
        <p><a href="forgot-password.php">Forgot password?</a></p>
        <?php endif; ?>
    </div>
</body>
</html>