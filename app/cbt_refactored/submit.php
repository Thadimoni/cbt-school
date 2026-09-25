<?php
include 'config.php';

// Prevent browser from caching result/thank you page
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

// Ensure student is logged in and exam session exists
if (!isset($_SESSION['student_id']) || !isset($_SESSION['subject_id']) || !isset($_SESSION['exam_id'])) {
    header("Location: index.php");
    exit();
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit();
}

csrf_verify();

$student_id = (int) $_SESSION['student_id'];
$subject_id = (int) $_SESSION['subject_id'];
$exam_id    = (int) $_SESSION['exam_id'];

$answers = $_POST['answers'] ?? [];

// --- Server-side time enforcement ------------------------------------------
// The countdown shown to the student is purely visual (JS). Without this check,
// a student could pause/disable the JS timer via devtools and take unlimited
// time. exam_started was stamped into the session at login (server-side,
// not attacker-controlled), so we can independently verify elapsed time here.
$examStmt = $conn->prepare("SELECT duration_minutes FROM exams WHERE id = ?");
$examStmt->bind_param("i", $exam_id);
$examStmt->execute();
$examRow = $examStmt->get_result()->fetch_assoc();
$allowed_seconds = ((int) ($examRow['duration_minutes'] ?? 0)) * 60;

$exam_started = isset($_SESSION['exam_started']) ? (int) $_SESSION['exam_started'] : null;

$flagged_overtime = 0;
$server_time_remaining = 0;
if ($exam_started !== null) {
    $elapsed_seconds = max(0, time() - $exam_started);
    // Small grace period to absorb normal network/submission latency —
    // not enough to meaningfully extend thinking time.
    $grace_seconds = 20;

    $server_time_remaining = max(0, $allowed_seconds - $elapsed_seconds);
    if ($elapsed_seconds > ($allowed_seconds + $grace_seconds)) {
        $flagged_overtime = 1;
    }
} else {
    $flagged_overtime = 1;
}

// Never trust the browser's hidden time_remaining value. The authoritative
// value stored in the result comes from the server clock.
$time_remaining = $server_time_remaining;

// Get only the exact randomized questions used in the exam
$exam_question_ids = $_SESSION['exam_question_ids'] ?? [];

if (empty($exam_question_ids) || !is_array($exam_question_ids)) {
    die("Exam session expired or invalid. Please start the exam again.");
}

// Convert IDs to integers safely
$exam_question_ids = array_map('intval', $exam_question_ids);

// Build placeholders
$placeholders = implode(',', array_fill(0, count($exam_question_ids), '?'));

// Fetch only the questions shown in the exam
$sql = "SELECT * FROM questions WHERE id IN ($placeholders) ORDER BY FIELD(id, $placeholders)";
$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Failed to prepare question query.");
}

// FIELD(id, ...) needs same IDs twice
$params = array_merge($exam_question_ids, $exam_question_ids);
$bindTypes = str_repeat('i', count($params));

$stmt->bind_param($bindTypes, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$questions = [];
while ($row = $result->fetch_assoc()) {
    $questions[] = $row;
}

if (count($questions) === 0) {
    die("No exam questions found.");
}

$total_questions = count($questions);
$score = 0;

// Marking
foreach ($questions as $q) {
    $qid = (int) $q['id'];
    $correct_answer = strtoupper(trim($q['correct_option']));
    $student_answer = isset($answers[$qid]) ? strtoupper(trim($answers[$qid])) : '';

    if ($student_answer === $correct_answer) {
        $score++;
    }
}

// Percentage
$percentage = ($total_questions > 0) ? round(($score / $total_questions) * 100, 2) : 0;

// Attempt to save this specific exam attempt. The attempt token is unique,
// so a refresh/double-submit cannot create a duplicate row, while practice
// mode can still create a new row for each newly started attempt.
$attempt_token = $_SESSION['exam_attempt_token'] ?? '';
if (!preg_match('/^[a-f0-9]{64}$/', $attempt_token)) {
    die("Invalid exam attempt. Please start the exam again.");
}

// A token already present in the database means this exact submission was
// already saved (for example a double-click or browser retry). Treat it as
// idempotent.
$existingAttemptStmt = $conn->prepare("SELECT id FROM results WHERE attempt_token = ? LIMIT 1");
$existingAttemptStmt->bind_param("s", $attempt_token);
$existingAttemptStmt->execute();
$existingAttempt = $existingAttemptStmt->get_result()->fetch_assoc();

if (!$existingAttempt) {
    // Normal mode permits only one completed result for a student/exam. This
    // server-side check closes the race that would otherwise exist between
    // login.php's retake check and this final insert.
    $settingsRow = $conn->query("SELECT practice_mode FROM settings LIMIT 1")->fetch_assoc();
    $practice_mode = !empty($settingsRow['practice_mode']);

    if (!$practice_mode) {
        $priorAttemptStmt = $conn->prepare("SELECT id FROM results WHERE student_id = ? AND exam_id = ? LIMIT 1");
        $priorAttemptStmt->bind_param("ii", $student_id, $exam_id);
        $priorAttemptStmt->execute();
        if ($priorAttemptStmt->get_result()->num_rows > 0) {
            die("This exam has already been submitted.");
        }
    }
}

// Determine the sequential attempt number for this student/exam.
$attemptNumberStmt = $conn->prepare("SELECT COALESCE(MAX(attempt_number), 0) + 1 AS next_attempt FROM results WHERE student_id = ? AND exam_id = ?");
if (!$attemptNumberStmt) {
    die("Failed to prepare attempt query.");
}
$attemptNumberStmt->bind_param("ii", $student_id, $exam_id);
$attemptNumberStmt->execute();
$attempt_number = (int) ($attemptNumberStmt->get_result()->fetch_assoc()['next_attempt'] ?? 1);

$insertStmt = $conn->prepare("
    INSERT INTO results (student_id, subject_id, exam_id, score, total_questions, percentage, time_remaining, flagged_overtime, attempt_number, attempt_token, submitted_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
");

if (!$insertStmt) {
    die("Failed to prepare result insert query.");
}

$insertStmt->bind_param("iiiiidiiis", $student_id, $subject_id, $exam_id, $score, $total_questions, $percentage, $time_remaining, $flagged_overtime, $attempt_number, $attempt_token);
$insert_succeeded = $insertStmt->execute();

if (!$insert_succeeded) {
    if ($conn->errno !== 1062) {
        error_log('Result insert failed for student_id=' . $student_id . ', exam_id=' . $exam_id . ': ' . $conn->error);
        die("Unable to save your exam result. Please contact the administrator.");
    }
    // Duplicate attempt_token means this exact submission already succeeded.
}

// IMPORTANT: clear exam session so student cannot go back to exam
unset($_SESSION['exam_question_ids']);
unset($_SESSION['subject_id']);
unset($_SESSION['exam_id']);
unset($_SESSION['exam_started']);
unset($_SESSION['exam_attempt_token']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Submitted</title>
    <link rel="stylesheet" href="assets/style.css?v=4">
</head>
<body class="result-body">

<div class="result-container">
    <div class="result-card">
        <h1>Exam Submitted Successfully</h1>
        <p>Thank you. Your exam has been submitted successfully.</p>
        <p>Please wait for your administrator or teacher to release results.</p>

        <div class="result-actions">
            <a href="dashboard.php" class="btn-primary">Back to Dashboard</a>
            <a href="logout.php" class="btn-danger">Logout</a>
        </div>
    </div>
</div>

<script>
    // Prevent browser back to exam page
    history.pushState(null, null, location.href);
    window.onpopstate = function () {
        window.location.href = "dashboard.php";
    };
</script>

</body>
</html>