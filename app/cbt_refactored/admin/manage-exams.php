<?php
include '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

// Toggle status (POST + CSRF token required — GET requests must never mutate data)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle'])) {
    csrf_verify();
    $id = intval($_POST['toggle']);
    $stmt = $conn->prepare("UPDATE exams SET is_active = IF(is_active=1,0,1) WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header("Location: manage-exams.php");
    exit();
}

$exams = $conn->query("
    SELECT exams.*, subjects.subject_name
    FROM exams
    JOIN subjects ON exams.subject_id = subjects.id
    ORDER BY exams.id DESC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Exams</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body class="dashboard-body">
    <div class="dashboard-card" style="max-width: 1000px;">
        <h1>Manage Exams</h1>

        <table class="result-table">
            <tr>
                <th>ID</th>
                <th>Title</th>
                <th>Subject</th>
                <th>Duration</th>
                <th>Total Qs</th>
                <th>Status</th>
                <th>Action</th>
            </tr>

            <?php while($exam = $exams->fetch_assoc()): ?>
            <tr>
                <td><?php echo $exam['id']; ?></td>
                <td><?php echo htmlspecialchars($exam['exam_title']); ?></td>
                <td><?php echo htmlspecialchars($exam['subject_name']); ?></td>
                <td><?php echo $exam['duration_minutes']; ?> mins</td>
                <td><?php echo $exam['total_questions']; ?></td>
                <td><?php echo $exam['is_active'] ? 'Active' : 'Inactive'; ?></td>
                <td>
                    <form method="POST" style="display:inline;">
                        <?php csrf_field(); ?>
                        <input type="hidden" name="toggle" value="<?php echo (int) $exam['id']; ?>">
                        <button type="submit" class="btn-primary" style="padding:8px 10px; font-size:14px;">
                            Toggle
                        </button>
                    </form>
                </td>
            </tr>
            <?php endwhile; ?>
        </table>

        <a href="dashboard.php" class="btn-danger">Back</a>
    </div>
</body>
</html>