<?php
include 'config.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    csrf_verify();

    $full_name = substr(trim($_POST['full_name'] ?? ''), 0, 100);
    $reg_no = substr(trim($_POST['reg_no'] ?? ''), 0, 50);
    $class_name = substr(trim($_POST['class_name'] ?? ''), 0, 50);
    $pin = trim($_POST['pin'] ?? '');
    $exam_id = intval($_POST['exam_id'] ?? 0);

    if (empty($full_name) || empty($reg_no) || empty($class_name) || empty($pin) || empty($exam_id)) {
        $_SESSION['error_message'] = "All fields are required.";
        header("Location: index.php");
        exit();
    }

    // Throttle by reg_no + IP, so PIN guessing against one student locks out
    // just that student's login attempts from this machine, not the whole lab.
    $throttle_scope = 'student_login:' . $reg_no;
    $lockout_remaining = is_locked_out($throttle_scope);

    if ($lockout_remaining > 0) {
        $_SESSION['error_message'] = "Too many failed attempts. Try again in " . ceil($lockout_remaining / 60) . " minute(s).";
        header("Location: index.php");
        exit();
    }

    // Fetch exam details
    $examStmt = $conn->prepare("SELECT * FROM exams WHERE id = ? AND is_active = 1");
    $examStmt->bind_param("i", $exam_id);
    $examStmt->execute();
    $examRes = $examStmt->get_result();

    if ($examRes->num_rows === 0) {
        $_SESSION['error_message'] = "Selected exam is not available.";
        header("Location: index.php");
        exit();
    }

    $exam = $examRes->fetch_assoc();
    $subject_id = $exam['subject_id'];

    // Look up the pre-registered student by reg_no — students are no longer
    // auto-created here. An admin must register them via admin/manage-students.php
    // first and hand them their PIN.
    $check = $conn->prepare("SELECT id, full_name, class_name, pin_hash FROM students WHERE reg_no = ?");
    $check->bind_param("s", $reg_no);
    $check->execute();
    $result = $check->get_result();

    if ($result->num_rows === 0) {
        record_failed_attempt($throttle_scope);
        record_failed_identifier_attempt('student_login', $reg_no);
        // Same generic message as every other failure below — a distinct
        // "no such student" message would let anyone probe which
        // registration numbers are actually registered.
        $_SESSION['error_message'] = "Invalid Registration Number, Class, or PIN.";
        header("Location: index.php");
        exit();
    }

    $student = $result->fetch_assoc();

    if (empty($student['pin_hash']) || !password_verify($pin, $student['pin_hash'])) {
        record_failed_attempt($throttle_scope);
        record_failed_identifier_attempt('student_login', $reg_no);
        $_SESSION['error_message'] = "Invalid Registration Number, Class, or PIN.";
        header("Location: index.php");
        exit();
    }

    // Extra identity check: name/class typed in must match what's on record.
    if (strcasecmp(trim($student['full_name']), $full_name) !== 0 ||
        strcasecmp(trim($student['class_name']), $class_name) !== 0) {
        record_failed_attempt($throttle_scope);
        record_failed_identifier_attempt('student_login', $reg_no);
        $_SESSION['error_message'] = "Invalid Registration Number, Class, or PIN.";
        header("Location: index.php");
        exit();
    }

    clear_attempts($throttle_scope);
    $student_id = $student['id'];

    // Practice mode check
    $settings = $conn->query("SELECT * FROM settings LIMIT 1")->fetch_assoc();
    $practice_mode = $settings['practice_mode'] ?? 0;

    // Prevent retake only if not practice mode
    if (!$practice_mode) {
        $checkResult = $conn->prepare("SELECT id FROM results WHERE student_id = ? AND exam_id = ?");
        $checkResult->bind_param("ii", $student_id, $exam_id);
        $checkResult->execute();
        $res = $checkResult->get_result();

        if ($res->num_rows > 0) {
            $_SESSION['error_message'] = "You have already taken this exam.";
            header("Location: index.php");
            exit();
        }
    }

    session_regenerate_id(true); // prevent session fixation
    $_SESSION['student_id'] = $student_id;
    $_SESSION['student_name'] = $full_name;
    $_SESSION['reg_no'] = $reg_no;
    $_SESSION['class_name'] = $class_name;
    $_SESSION['subject_id'] = $subject_id;
    $_SESSION['exam_id'] = $exam_id;
    $_SESSION['exam_started'] = time();
    // Unique token identifies this specific exam attempt and prevents duplicate
    // submissions while still allowing multiple attempts in practice mode.
    $_SESSION['exam_attempt_token'] = bin2hex(random_bytes(32));

    header("Location: dashboard.php");
    exit();
}
?>