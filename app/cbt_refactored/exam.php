<?php
include 'config.php';
 
// Prevent browser from caching exam page
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");
 
// Redirect if session not set
if (!isset($_SESSION['student_id']) || !isset($_SESSION['subject_id']) || !isset($_SESSION['exam_id'])) {
    header("Location: index.php");
    exit();
}
 
$subject_id = (int) $_SESSION['subject_id'];
$exam_id    = (int) $_SESSION['exam_id'];
 
// Clear old randomized questions if subject/exam changed
if (
    !isset($_SESSION['last_subject_id']) || 
    !isset($_SESSION['last_exam_id']) || 
    $_SESSION['last_subject_id'] != $subject_id || 
    $_SESSION['last_exam_id'] != $exam_id
) {
    unset($_SESSION['exam_question_ids']);
    $_SESSION['last_subject_id'] = $subject_id;
    $_SESSION['last_exam_id'] = $exam_id;
}
 
// Fetch exam settings
$examStmt = $conn->prepare("SELECT * FROM exams WHERE id = ?");
if (!$examStmt) {
    die("Failed to prepare exam query.");
}
$examStmt->bind_param("i", $exam_id);
$examStmt->execute();
$examRes = $examStmt->get_result();
$exam = $examRes->fetch_assoc();
 
if (!$exam) {
    die("Exam not found.");
}
 
$duration_minutes = (int)$exam['duration_minutes'];
$total_questions_limit = (int)$exam['total_questions'];
 
// Fetch subject info
$subjectStmt = $conn->prepare("SELECT * FROM subjects WHERE id = ?");
if (!$subjectStmt) {
    die("Failed to prepare subject query.");
}
$subjectStmt->bind_param("i", $subject_id);
$subjectStmt->execute();
$subjectRes = $subjectStmt->get_result();
$subject = $subjectRes->fetch_assoc();
 
if (!$subject) {
    die("Subject not found.");
}
 
$questionList = [];
 
// Reuse same randomized questions if already stored in session
if (isset($_SESSION['exam_question_ids']) && is_array($_SESSION['exam_question_ids']) && count($_SESSION['exam_question_ids']) > 0) {
    $exam_question_ids = array_map('intval', $_SESSION['exam_question_ids']);
 
    $placeholders = implode(',', array_fill(0, count($exam_question_ids), '?'));
    $sql = "SELECT * FROM questions WHERE id IN ($placeholders) ORDER BY FIELD(id, $placeholders)";
    $stmt = $conn->prepare($sql);
 
    if (!$stmt) {
        die("Failed to prepare existing questions query.");
    }
 
    $params = array_merge($exam_question_ids, $exam_question_ids);
    $bindTypes = str_repeat('i', count($params));
 
    $stmt->bind_param($bindTypes, ...$params);
    $stmt->execute();
    $questions = $stmt->get_result();
 
    while ($row = $questions->fetch_assoc()) {
        $questionList[] = $row;
    }
} else {
    // First time loading exam: randomize once only
    $stmt = $conn->prepare("
        SELECT * FROM questions 
        WHERE subject_id = ? 
        ORDER BY RAND() 
        LIMIT ?
    ");
 
    if (!$stmt) {
        die("Failed to prepare randomized questions query.");
    }
 
    $stmt->bind_param("ii", $subject_id, $total_questions_limit);
    $stmt->execute();
    $questions = $stmt->get_result();
 
    while ($row = $questions->fetch_assoc()) {
        $questionList[] = $row;
    }
 
    $_SESSION['exam_question_ids'] = array_column($questionList, 'id');
}
 
$totalQuestions = count($questionList);
 
if ($totalQuestions === 0) {
    die("No questions available for this subject.");
}
 
// If this is the very first time the student is opening the exam this
// session, stamp the start time now. login.php already sets this, but we
// guard here too in case exam_started is ever missing for an older session.
if (!isset($_SESSION['exam_started'])) {
    $_SESSION['exam_started'] = time();
}

$total_allowed_seconds = $duration_minutes * 60;
$elapsed_seconds = time() - (int) $_SESSION['exam_started'];

// Remaining time is what's actually left based on the real clock, not a
// fresh countdown — so refreshing, navigating back, or reopening the exam
// page never gives the student extra time.
$remainingTime = max(0, $total_allowed_seconds - $elapsed_seconds);

if ($remainingTime <= 0) {
    // If the student returns after the server-side deadline, finalize the
    // attempt instead of silently discarding it. Answers cannot be recovered
    // after a closed browser because they only live in the submitted form, so
    // this records a zero/blank attempt and flags it as overtime.
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head><meta charset="UTF-8"><title>Submitting Exam</title></head>
    <body>
        <p>Your exam time has expired. Submitting your attempt...</p>
        <form id="expiredSubmitForm" action="submit.php" method="POST">
            <?php csrf_field(); ?>
            <input type="hidden" name="time_remaining" value="0">
            <input type="hidden" name="expired" value="1">
        </form>
        <script>document.getElementById('expiredSubmitForm').submit();</script>
    </body>
    </html>
    <?php
    exit();
}
// in seconds
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CBT Exam - <?php echo htmlspecialchars($subject['subject_name']); ?></title>
    <link rel="stylesheet" href="assets/style.css?v=6">
</head>
<body class="exam-body">
 
<div class="exam-wrapper">
    <!-- Sidebar -->
    <aside class="exam-sidebar">
        <div class="brand-box">
            <h2>School CBT</h2>
            <p>JAMB-Style Interface</p>
        </div>
 
        <div class="student-info">
            <p><strong>Name:</strong> <?php echo htmlspecialchars($_SESSION['student_name']); ?></p>
            <p><strong>Reg No:</strong> <?php echo htmlspecialchars($_SESSION['reg_no']); ?></p>
            <p><strong>Class:</strong> <?php echo htmlspecialchars($_SESSION['class_name']); ?></p>
            <p><strong>Subject:</strong> <?php echo htmlspecialchars($subject['subject_name']); ?></p>
        </div>
 
        <div class="timer-box">
            <h3>Time Left</h3>
            <div id="timer" class="timer-display" data-exam-time="<?php echo $remainingTime; ?>"><?php echo gmdate("i:s", $remainingTime); ?></div>
        </div>
 
        <div class="palette-box">
            <h3>Question Palette</h3>
            <div class="palette-grid" id="paletteGrid">
                <?php for ($i = 0; $i < $totalQuestions; $i++): ?>
                    <button type="button" class="palette-btn <?php echo $i === 0 ? 'active' : ''; ?>" data-index="<?php echo $i; ?>">
                        <?php echo $i + 1; ?>
                    </button>
                <?php endfor; ?>
            </div>
        </div>
    </aside>
 
    <!-- Main Exam Area -->
    <main class="exam-main">
        <form id="examForm" action="submit.php" method="POST" autocomplete="off">
            <?php csrf_field(); ?>
            <input type="hidden" id="time_remaining" name="time_remaining" value="<?php echo $remainingTime; ?>">
 
            <?php foreach ($questionList as $index => $q): ?>
                <div class="question-card question-slide <?php echo $index === 0 ? 'active' : ''; ?>" 
                     data-question="<?php echo $index; ?>"
                     style="<?php echo $index === 0 ? '' : 'display:none;'; ?>">
 
                    <div class="question-header">
                        <h3>Question <?php echo $index + 1; ?> of <?php echo $totalQuestions; ?></h3>
                    </div>
 
                    <div class="question-text">
                        <?php echo nl2br(htmlspecialchars($q['question_text'])); ?>
                    </div>
 
                    <div class="options-list">
                        <label class="option-item">
                            <input type="radio" name="answers[<?php echo $q['id']; ?>]" value="A">
                            <span class="option-label">A.</span>
                            <span class="option-text"><?php echo htmlspecialchars($q['option_a']); ?></span>
                        </label>
 
                        <label class="option-item">
                            <input type="radio" name="answers[<?php echo $q['id']; ?>]" value="B">
                            <span class="option-label">B.</span>
                            <span class="option-text"><?php echo htmlspecialchars($q['option_b']); ?></span>
                        </label>
 
                        <label class="option-item">
                            <input type="radio" name="answers[<?php echo $q['id']; ?>]" value="C">
                            <span class="option-label">C.</span>
                            <span class="option-text"><?php echo htmlspecialchars($q['option_c']); ?></span>
                        </label>
 
                        <label class="option-item">
                            <input type="radio" name="answers[<?php echo $q['id']; ?>]" value="D">
                            <span class="option-label">D.</span>
                            <span class="option-text"><?php echo htmlspecialchars($q['option_d']); ?></span>
                        </label>
                    </div>
                </div>
            <?php endforeach; ?>
 
            <div class="exam-controls">
                <button type="button" id="prevBtn" class="btn-secondary">Previous</button>
                <button type="button" id="nextBtn" class="btn-primary">Next</button>
                <button type="button" id="submitBtn" class="btn-success">Submit Exam</button>
            </div>
        </form>
    </main>
</div>
 
<script src="assets/script.js?v=7"></script>
 
</body>
</html>
 
