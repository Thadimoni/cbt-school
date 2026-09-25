<?php
include 'config.php';

if (!isset($_SESSION['student_id']) || !isset($_SESSION['exam_id'])) {
    header("Location: index.php");
    exit();
}

$exam_id = $_SESSION['exam_id'];

$stmt = $conn->prepare("
    SELECT exams.*, subjects.subject_name
    FROM exams
    JOIN subjects ON exams.subject_id = subjects.id
    WHERE exams.id = ?
");
$stmt->bind_param("i", $exam_id);
$stmt->execute();
$res = $stmt->get_result();
$exam = $res->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Dashboard</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="dashboard-body">
    <div class="dashboard-card">
        <h1>Welcome, <?php echo htmlspecialchars($_SESSION['student_name']); ?></h1>
        <h2><?php echo htmlspecialchars($exam['exam_title']); ?></h2>

        <div class="instructions">
            <h3>Instructions</h3>
            <ul>
                <li>Subject: <?php echo htmlspecialchars($exam['subject_name']); ?></li>
                <li>Total Questions: <?php echo $exam['total_questions']; ?></li>
                <li>Time Allowed: <?php echo $exam['duration_minutes']; ?> Minutes</li>
                <li>Each question carries equal marks</li>
                <li>Do not refresh during exam</li>
                <li>Exam auto-submits when time ends</li>
            </ul>
        </div>

        <a href="exam.php" class="btn-primary">Begin Exam</a>
        <a href="logout.php" class="btn-danger">Logout</a>
    </div>
</body>
</html>