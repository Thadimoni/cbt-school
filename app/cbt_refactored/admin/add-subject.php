<?php
include '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

$message = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    csrf_verify();
    $subject_name = substr(trim($_POST['subject_name'] ?? ''), 0, 100);

    if (!empty($subject_name)) {
        $stmt = $conn->prepare("INSERT INTO subjects (subject_name) VALUES (?)");
        $stmt->bind_param("s", $subject_name);

        if ($stmt->execute()) {
            $message = "Subject added successfully!";
        } else {
            $message = "Error: Could not add subject.";
        }
    }
}

$subjects = $conn->query("SELECT * FROM subjects ORDER BY id DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Subject - CBT Admin</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body class="admin-body">

<div class="admin-layout">
    <aside class="admin-sidebar">
        <h2>CBT Admin</h2>
        <ul>
            <li><a href="dashboard.php">Dashboard</a></li>
            <li><a href="add-subject.php">Add Subject</a></li>
            <li><a href="add-question.php">Add Question</a></li>
            <li><a href="manage-questions.php">Manage Questions</a></li>
            <li><a href="view_results.php">View Results</a></li>
            <li><a href="logout.php">Logout</a></li>
        </ul>
    </aside>

    <main class="admin-main">
        <div class="admin-card">
            <h1>Add Subject</h1>

            <?php if (!empty($message)): ?>
                <div class="alert-success"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <form method="POST">
                <?php csrf_field(); ?>
                <input type="text" name="subject_name" placeholder="Enter Subject Name" required>
                <button type="submit" class="btn-primary">Add Subject</button>
            </form>
        </div>

        <div class="admin-card">
            <h2>Existing Subjects</h2>
            <table class="admin-table">
                <tr>
                    <th>ID</th>
                    <th>Subject Name</th>
                </tr>
                <?php while($row = $subjects->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo $row['id']; ?></td>
                        <td><?php echo htmlspecialchars($row['subject_name']); ?></td>
                    </tr>
                <?php endwhile; ?>
            </table>
        </div>
    </main>
</div>

</body>
</html>