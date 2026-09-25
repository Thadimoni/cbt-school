<?php
include '../config.php';
require_once '../includes/password_reset.php';
require_once '../includes/mailer.php';

if (isset($_SESSION['admin_id'])) {
    header("Location: dashboard.php");
    exit();
}

$lockout_remaining = is_locked_out('admin_forgot_password');
$submitted = false;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $lockout_remaining === 0) {
    csrf_verify();
    record_failed_attempt('admin_forgot_password'); // count every request, found-or-not, to rate-limit abuse

    $identifier = trim($_POST['identifier'] ?? '');

    if ($identifier !== '') {
        $stmt = $conn->prepare("SELECT id, username, email FROM admins WHERE username = ? OR email = ?");
        $stmt->bind_param("ss", $identifier, $identifier);
        $stmt->execute();
        $result = $stmt->get_result();
        $admin = $result->num_rows > 0 ? $result->fetch_assoc() : null;

        // Only proceed if we found an account AND it has an email on file.
        if ($admin && !empty($admin['email'])) {
            $token = create_password_reset_token($conn, (int) $admin['id']);
            $appUrl = rtrim(env('APP_URL', ''), '/');
            $resetLink = $appUrl . '/admin/reset-password.php?token=' . urlencode($token);
            send_password_reset_email($admin['email'], $admin['username'], $resetLink);
        }
    }

    // Same message whether or not the account/email exists — don't let this
    // page be used to check which usernames or emails are registered.
    $submitted = true;
} elseif ($lockout_remaining > 0) {
    $error = "Too many requests. Try again in " . ceil($lockout_remaining / 60) . " minute(s).";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body class="login-body">
    <div class="login-container">
        <h1>Reset Admin Password</h1>

        <?php if ($submitted): ?>
            <p>If that account exists and has an email on file, a reset link has been sent to it.
               The link is valid for 30 minutes.</p>
            <p><a href="index.php">Back to login</a></p>
        <?php else: ?>
            <?php if (isset($error)): ?>
                <div class="error-box"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if ($lockout_remaining === 0): ?>
            <form method="POST">
                <?php csrf_field(); ?>
                <input type="text" name="identifier" placeholder="Admin username or email" required>
                <button type="submit" class="btn-primary">Send reset link</button>
            </form>
            <?php endif; ?>
            <p><a href="index.php">Back to login</a></p>
        <?php endif; ?>
    </div>
</body>
</html>
