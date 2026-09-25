<?php
include '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

// Delete question (POST + CSRF token required — GET requests must never mutate data)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    csrf_verify();
    $id = intval($_POST['delete']);
    $stmt = $conn->prepare("DELETE FROM questions WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header("Location: manage-questions.php");
    exit();
}

$query = "
    SELECT questions.*, subjects.subject_name 
    FROM questions 
    INNER JOIN subjects ON questions.subject_id = subjects.id
    ORDER BY questions.id DESC
";
$questions = $conn->query($query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Questions - CBT Admin</title>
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
            <h1>Manage Questions</h1>

            <table class="admin-table">
                <tr>
                    <th>ID</th>
                    <th>Subject</th>
                    <th>Question</th>
                    <th>Correct</th>
                    <th>Action</th>
                </tr>

                <?php while($row = $questions->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo $row['id']; ?></td>
                        <td><?php echo htmlspecialchars($row['subject_name']); ?></td>
                        <td><?php echo htmlspecialchars($row['question_text']); ?></td>
                        <td><?php echo $row['correct_option']; ?></td>
                        <td>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this question?');">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="delete" value="<?php echo (int) $row['id']; ?>">
                                <button type="submit" class="table-delete">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>
        </div>
    </main>
</div>

</body>
</html>