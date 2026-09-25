<?php
include '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

$message = "";
$subjects = $conn->query("SELECT * FROM subjects ORDER BY subject_name ASC");

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    csrf_verify();

    $subject_id = intval($_POST['subject_id']);
    $question_text = trim($_POST['question_text'] ?? '');
    $option_a = trim($_POST['option_a'] ?? '');
    $option_b = trim($_POST['option_b'] ?? '');
    $option_c = trim($_POST['option_c'] ?? '');
    $option_d = trim($_POST['option_d'] ?? '');
    $correct_option = strtoupper(trim($_POST['correct_option'] ?? ''));

    if ($subject_id && $question_text && $option_a && $option_b && $option_c && $option_d
        && in_array($correct_option, ['A', 'B', 'C', 'D'], true)) {
        $stmt = $conn->prepare("INSERT INTO questions (subject_id, question_text, option_a, option_b, option_c, option_d, correct_option) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issssss", $subject_id, $question_text, $option_a, $option_b, $option_c, $option_d, $correct_option);

        if ($stmt->execute()) {
            $message = "Question added successfully!";
        } else {
            $message = "Error adding question.";
        }
    } else {
        $message = "Please fill all fields.";
    }

    $subjects = $conn->query("SELECT * FROM subjects ORDER BY subject_name ASC");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Question - CBT Admin</title>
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
            <h1>Add Question</h1>

            <?php if (!empty($message)): ?>
                <div class="alert-success"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <form method="POST">
                <?php csrf_field(); ?>
                <label>Select Subject</label>
                <select name="subject_id" required>
                    <option value="">-- Choose Subject --</option>
                    <?php while($sub = $subjects->fetch_assoc()): ?>
                        <option value="<?php echo $sub['id']; ?>"><?php echo htmlspecialchars($sub['subject_name']); ?></option>
                    <?php endwhile; ?>
                </select>

                <label>Question</label>
                <p style="margin-bottom: 15px; color:#555;">
                  You can add questions manually here or use the Bulk Upload Questions (CSV) feature for 100+ questions.
                </p>
                <textarea name="question_text" rows="4" placeholder="Enter question here..." required></textarea>

                <input type="text" name="option_a" placeholder="Option A" required>
                <input type="text" name="option_b" placeholder="Option B" required>
                <input type="text" name="option_c" placeholder="Option C" required>
                <input type="text" name="option_d" placeholder="Option D" required>

                <label>Correct Option</label>
                <select name="correct_option" required>
                    <option value="">-- Select Correct Option --</option>
                    <option value="A">A</option>
                    <option value="B">B</option>
                    <option value="C">C</option>
                    <option value="D">D</option>
                </select>

                <button type="submit" class="btn-primary">Save Question</button>
            </form>
        </div>
    </main>
</div>

</body>
</html>