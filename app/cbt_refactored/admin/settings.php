<?php
include '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

$settings = $conn->query("SELECT * FROM settings LIMIT 1")->fetch_assoc();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    csrf_verify();

    $school_name = substr(trim($_POST['school_name'] ?? ''), 0, 150);
    $practice_mode = isset($_POST['practice_mode']) ? 1 : 0;

    $stmt = $conn->prepare("UPDATE settings SET school_name = ?, practice_mode = ? WHERE id = ?");
    $stmt->bind_param("sii", $school_name, $practice_mode, $settings['id']);

    if ($stmt->execute()) {
        $success = "Settings updated successfully.";
        $settings = $conn->query("SELECT * FROM settings LIMIT 1")->fetch_assoc();
    } else {
        $error = "Could not save settings. Please try again.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Settings</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body class="login-body">
    <div class="login-container">
        <h1>School Settings</h1>

        <?php if(isset($success)): ?><div class="success-box"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
        <?php if(isset($error)): ?><div class="error-box"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <form method="POST">
            <?php csrf_field(); ?>
            <label>School Name</label>
            <input type="text" name="school_name" value="<?php echo htmlspecialchars($settings['school_name']); ?>" required>

            <label style="margin-top: 10px;">
                <input type="checkbox" name="practice_mode" <?php echo $settings['practice_mode'] ? 'checked' : ''; ?>>
                Enable Practice Mode (Allow retakes)
            </label>

            <button type="submit" class="btn-primary">Save Settings</button>
        </form>

        <a href="dashboard.php" class="btn-danger">Back</a>
    </div>
</body>
</html>