<?php
include '../config.php';
require_once '../includes/password_reset.php';

if (isset($_SESSION['admin_id'])) {
    header("Location: dashboard.php");
    exit();
}

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$admin = $token !== '' ? find_admin_for_reset_token($conn, $token) : null;
$done = false;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && $admin) {
    csrf_verify();

    $password = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';

    if (strlen($password) < 10) {
        $error = "Password must be at least 10 characters.";
    } elseif (!hash_equals($password, $confirm)) {
        $error = "Passwords do not match.";
    } else {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE admins SET password = ? WHERE id = ?");
        $stmt->bind_param("si", $hashed, $admin['id']);
        $updated = $stmt->execute();

        if (!$updated) {
            $error = "Unable to update the password. Please try again.";
        } else {
            // The admin session fingerprint check in config.php will invalidate
            // every older authenticated session after this password changes.
            consume_password_reset_token($conn, $token, (int) $admin['id']);
            $done = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body class="login-body">
    <div class="login-container">
        <h1>Set a New Password</h1>

        <?php if ($done): ?>
            <p>Your password has been updated. You can now log in.</p>
            <p><a href="index.php">Go to login</a></p>
        <?php elseif (!$admin): ?>
            <div class="error-box">This reset link is invalid or has expired. Please request a new one.</div>
            <p><a href="forgot-password.php">Request a new link</a></p>
        <?php else: ?>
            <?php if (isset($error)): ?>
                <div class="error-box"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <form method="POST">
                <?php csrf_field(); ?>
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                <input type="password" name="password" placeholder="New password (min 10 characters)" required minlength="10">
                <input type="password" name="password_confirm" placeholder="Confirm new password" required minlength="10">
                <button type="submit" class="btn-primary">Set new password</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
