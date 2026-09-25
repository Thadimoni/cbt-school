<?php
include '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    csrf_verify();

    $subject_id = intval($_POST['subject_id']);
    $exam_title = substr(trim($_POST['exam_title'] ?? ''), 0, 150);
    $duration_minutes = intval($_POST['duration_minutes']);
    $total_questions = intval($_POST['total_questions']);
    $is_active = intval($_POST['is_active']);

    if ($subject_id <= 0 || $exam_title === '') {
        $error = "Please choose a subject and enter an exam title.";
    } elseif ($duration_minutes < 1) {
        $error = "Duration must be at least 1 minute.";
    } elseif ($total_questions < 1) {
        $error = "Total questions must be at least 1.";
    } else {
        $stmt = $conn->prepare("
            INSERT INTO exams (subject_id, exam_title, duration_minutes, total_questions, is_active)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("isiii", $subject_id, $exam_title, $duration_minutes, $total_questions, $is_active);

        if ($stmt->execute()) {
            $success = "Exam created successfully.";
        } else {
            $error = "Failed to create exam.";
        }
    }
}

$subjects = $conn->query("SELECT * FROM subjects ORDER BY subject_name ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Exam</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body class="login-body">
    <div class="login-container">
        <h1>Create Exam Session</h1>

        <?php if(isset($success)): ?><div class="success-box"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
        <?php if(isset($error)): ?><div class="error-box"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <form method="POST">
            <?php csrf_field(); ?>
            <label>Exam Title</label>
            <input type="text" name="exam_title" required placeholder="e.g SS3 First Term CBT">

            <label>Subject</label>
            <select name="subject_id" required>
                <option value="">Select Subject</option>
                <?php while($sub = $subjects->fetch_assoc()): ?>
                    <option value="<?php echo $sub['id']; ?>"><?php echo htmlspecialchars($sub['subject_name']); ?></option>
                <?php endwhile; ?>
            </select>

            <label>Duration (Minutes)</label>
            <input type="number" name="duration_minutes" value="30" required>

            <label>Total Questions</label>
            <input type="number" name="total_questions" value="40" required>

            <label>Status</label>
            <select name="is_active" required>
                <option value="1">Active</option>
                <option value="0">Inactive</option>
            </select>

            <button type="submit" class="btn-primary">Create Exam</button>
        </form>

        <a href="dashboard.php" class="btn-danger">Back</a>
    </div>
</body>
</html>