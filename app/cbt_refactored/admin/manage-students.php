<?php
include '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

$message = "";
$revealed_pin = null;
$revealed_for = null;

/** Generate a random 6-digit numeric PIN as a string (keeps leading zeros). */
function generate_pin(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    // Add a new student
    if (isset($_POST['add_student'])) {
        $full_name = substr(trim($_POST['full_name'] ?? ''), 0, 100);
        $reg_no = substr(trim($_POST['reg_no'] ?? ''), 0, 50);
        $class_name = substr(trim($_POST['class_name'] ?? ''), 0, 50);

        if ($full_name === '' || $reg_no === '' || $class_name === '') {
            $message = "All fields are required.";
        } else {
            $check = $conn->prepare("SELECT id FROM students WHERE reg_no = ?");
            $check->bind_param("s", $reg_no);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $message = "A student with that Registration Number already exists.";
            } else {
                $pin = generate_pin();
                $pin_hash = password_hash($pin, PASSWORD_DEFAULT);

                $stmt = $conn->prepare("INSERT INTO students (full_name, reg_no, class_name, pin_hash) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("ssss", $full_name, $reg_no, $class_name, $pin_hash);

                if ($stmt->execute()) {
                    $revealed_pin = $pin;
                    $revealed_for = "$full_name ($reg_no)";
                    $message = "Student added. Write down the PIN below now — it will not be shown again.";
                } else {
                    $message = "Error: could not add student. Please try again.";
                }
            }
        }
    }

    // Reset PIN for an existing student
    if (isset($_POST['reset_pin'])) {
        $student_id = (int) $_POST['reset_pin'];

        $stmt = $conn->prepare("SELECT full_name, reg_no FROM students WHERE id = ?");
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();

        if ($student) {
            $pin = generate_pin();
            $pin_hash = password_hash($pin, PASSWORD_DEFAULT);

            $update = $conn->prepare("UPDATE students SET pin_hash = ? WHERE id = ?");
            $update->bind_param("si", $pin_hash, $student_id);

            if ($update->execute()) {
                $revealed_pin = $pin;
                $revealed_for = "{$student['full_name']} ({$student['reg_no']})";
                $message = "PIN reset. Write down the new PIN below now — it will not be shown again.";
            } else {
                $message = "Error: could not reset PIN. Please try again.";
            }
        }
    }

    // Delete a student
    if (isset($_POST['delete_student'])) {
        $student_id = (int) $_POST['delete_student'];
        $stmt = $conn->prepare("DELETE FROM students WHERE id = ?");
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $message = "Student removed.";
    }
}

$students = $conn->query("SELECT id, full_name, reg_no, class_name, pin_hash, created_at FROM students ORDER BY full_name ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Students - CBT Admin</title>
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .pin-reveal {
            background: #dcfce7;
            border: 1px solid #86efac;
            color: #166534;
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .pin-reveal .pin-value {
            font-size: 24px;
            font-weight: bold;
            letter-spacing: 3px;
            font-family: monospace;
        }
        .students-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .students-table th, .students-table td { padding: 10px 12px; text-align: left; border-bottom: 1px solid #e5e7eb; font-size: 14px; }
        .students-table thead { background: #1e3a8a; color: #fff; }
        .pin-status-set { color: #15803d; font-weight: bold; }
        .pin-status-unset { color: #dc2626; font-weight: bold; }
        .inline-form { display: inline; }
        form.add-form input { display: block; margin-bottom: 10px; width: 100%; max-width: 320px; }
    </style>
</head>
<body class="admin-body">

<div class="admin-layout">
    <aside class="admin-sidebar">
        <h2>CBT Admin</h2>
        <ul>
            <li><a href="dashboard.php">Dashboard</a></li>
            <li><a href="manage-students.php">Manage Students</a></li>
            <li><a href="upload-students.php">Bulk Upload Students</a></li>
            <li><a href="add-subject.php">Add Subject</a></li>
            <li><a href="add-question.php">Add Question</a></li>
            <li><a href="manage-questions.php">Manage Questions</a></li>
            <li><a href="view_results.php">View Results</a></li>
            <li><a href="logout.php">Logout</a></li>
        </ul>
    </aside>

    <main class="admin-main">
        <div class="admin-topbar">
            <h1>Manage Students</h1>
        </div>

        <?php if ($revealed_pin): ?>
            <div class="pin-reveal">
                <p><strong><?php echo htmlspecialchars($message); ?></strong></p>
                <p>Student: <?php echo htmlspecialchars($revealed_for); ?></p>
                <p>PIN: <span class="pin-value"><?php echo htmlspecialchars($revealed_pin); ?></span></p>
            </div>
        <?php elseif ($message): ?>
            <div class="success-box"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <div class="admin-card">
            <h2>Add Student</h2>
            <form method="POST" class="add-form">
                <?php csrf_field(); ?>
                <input type="text" name="full_name" placeholder="Full Name" required>
                <input type="text" name="reg_no" placeholder="Registration Number" required>
                <input type="text" name="class_name" placeholder="Class (e.g SS3)" required>
                <button type="submit" name="add_student" value="1" class="btn-primary">Add Student &amp; Generate PIN</button>
            </form>
        </div>

        <div class="admin-card">
            <h2>All Students</h2>
            <table class="students-table">
                <thead>
                    <tr>
                        <th>Full Name</th>
                        <th>Reg No</th>
                        <th>Class</th>
                        <th>PIN Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $students->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['reg_no']); ?></td>
                            <td><?php echo htmlspecialchars($row['class_name']); ?></td>
                            <td>
                                <?php if ($row['pin_hash']): ?>
                                    <span class="pin-status-set">Set</span>
                                <?php else: ?>
                                    <span class="pin-status-unset">Not set</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="POST" class="inline-form">
                                    <?php csrf_field(); ?>
                                    <input type="hidden" name="reset_pin" value="<?php echo (int) $row['id']; ?>">
                                    <button type="submit" class="btn-secondary small-btn">
                                        <?php echo $row['pin_hash'] ? 'Reset PIN' : 'Generate PIN'; ?>
                                    </button>
                                </form>
                                <form method="POST" class="inline-form" onsubmit="return confirm('Delete this student? This cannot be undone.');">
                                    <?php csrf_field(); ?>
                                    <input type="hidden" name="delete_student" value="<?php echo (int) $row['id']; ?>">
                                    <button type="submit" class="btn-danger small-btn">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>

</body>
</html>
