<?php
include '../config.php';

// Protect page
if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

// Handle delete request (POST + CSRF token required — GET requests must never mutate data)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    csrf_verify();
    $delete_id = (int) $_POST['delete'];

    $deleteStmt = $conn->prepare("DELETE FROM results WHERE id = ?");
    $deleted = false;
    if ($deleteStmt) {
        $deleteStmt->bind_param("i", $delete_id);
        $deleted = $deleteStmt->execute();
    }

    header("Location: view_results.php?" . ($deleted ? "deleted=1" : "delete_failed=1"));
    exit();
}

// Fetch all results with student + subject details
$query = "
    SELECT 
        results.id,
        results.student_id,
        results.subject_id,
        results.exam_id,
        results.score,
        results.total_questions,
        results.percentage,
        results.time_remaining,
        results.flagged_overtime,
        results.attempt_number,
        results.submitted_at,
        students.full_name,
        students.reg_no,
        students.class_name,
        subjects.subject_name
    FROM results
    INNER JOIN students ON results.student_id = students.id
    INNER JOIN subjects ON results.subject_id = subjects.id
    ORDER BY results.id DESC
";

$result = $conn->query($query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Results</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            color: #333;
        }

        .container {
            width: 95%;
            max-width: 1400px;
            margin: 30px auto;
        }

        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
        }

        .top-bar h1 {
            font-size: 28px;
            color: #1e3a8a;
        }

        .top-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-block;
            padding: 10px 16px;
            text-decoration: none;
            border-radius: 8px;
            color: #fff;
            font-size: 14px;
            font-weight: bold;
            transition: 0.3s ease;
        }

        .btn-dashboard {
            background: #2563eb;
        }

        .btn-dashboard:hover {
            background: #1d4ed8;
        }

        .btn-logout {
            background: #dc2626;
        }

        .btn-logout:hover {
            background: #b91c1c;
        }

        .alert {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #86efac;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .card {
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.08);
            overflow: hidden;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1100px;
        }

        thead {
            background: #1e3a8a;
            color: #fff;
        }

        th, td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
            font-size: 14px;
            vertical-align: top;
        }

        /* Keep table body text readable on the white background */
        tbody td {
            color: #1f2937;
        }

        /* Submitted date/time should remain clearly visible */
        tbody td:nth-child(10) {
            color: #374151;
            font-weight: 500;
        }

        tbody tr:hover {
            background: #f8fafc;
        }

        .score-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 999px;
            background: #dbeafe;
            color: #1d4ed8;
            font-weight: bold;
            font-size: 13px;
        }

        .percent-good {
            color: #15803d;
            font-weight: bold;
        }

        .percent-mid {
            color: #ca8a04;
            font-weight: bold;
        }

        .percent-low {
            color: #dc2626;
            font-weight: bold;
        }

        .delete-btn {
            display: inline-block;
            padding: 8px 12px;
            background: #dc2626;
            color: #ffffff;
            text-decoration: none;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
            transition: 0.3s ease;
        }

        .delete-btn:hover {
            background: #b91c1c;
        }

        .empty-state {
            padding: 40px 20px;
            text-align: center;
            color: #6b7280;
            font-size: 16px;
        }

        .small-text {
            font-size: 12px;
            color: #6b7280;
            margin-top: 4px;
        }

        @media (max-width: 768px) {
            .top-bar h1 {
                font-size: 22px;
            }

            th, td {
                font-size: 13px;
                padding: 10px;
            }

            .btn {
                font-size: 13px;
                padding: 9px 14px;
            }
        }
    </style>
</head>
<body>

<div class="container">

    <div class="top-bar">
        <h1>Student Exam Results</h1>
        <div class="top-actions">
            <a href="dashboard.php" class="btn btn-dashboard">← Back to Dashboard</a>
            <a href="logout.php" class="btn btn-logout">Logout</a>
        </div>
    </div>

    <?php if (isset($_GET['deleted'])): ?>
        <div class="alert">Result deleted successfully.</div>
    <?php elseif (isset($_GET['delete_failed'])): ?>
        <div class="alert" style="background:#fee2e2;color:#991b1b;border-color:#fca5a5;">Could not delete that result. Please try again.</div>
    <?php endif; ?>

    <div class="card">
        <?php if ($result && $result->num_rows > 0): ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Student Details</th>
                            <th>Subject</th>
                            <th>Exam ID</th>
                            <th>Attempt</th>
                            <th>Score</th>
                            <th>Percentage</th>
                            <th>Time Remaining</th>
                            <th>Flag</th>
                            <th>Submitted At</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $sn = 1; ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <?php
                                $percentage = (float) $row['percentage'];

                                if ($percentage >= 70) {
                                    $percentClass = 'percent-good';
                                } elseif ($percentage >= 50) {
                                    $percentClass = 'percent-mid';
                                } else {
                                    $percentClass = 'percent-low';
                                }

                                $minutes = floor((int)$row['time_remaining'] / 60);
                                $seconds = (int)$row['time_remaining'] % 60;
                            ?>
                            <tr>
                                <td><?php echo $sn++; ?></td>

                                <td>
                                    <strong><?php echo htmlspecialchars($row['full_name']); ?></strong>
                                    <div class="small-text">Reg No: <?php echo htmlspecialchars($row['reg_no']); ?></div>
                                    <div class="small-text">Class: <?php echo htmlspecialchars($row['class_name']); ?></div>
                                </td>

                                <td><?php echo htmlspecialchars($row['subject_name']); ?></td>

                                <td><?php echo (int)$row['exam_id']; ?></td>

                                <td>
                                    <span class="score-badge">
                                        Attempt <?php echo (int)$row['attempt_number']; ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="score-badge">
                                        <?php echo (int)$row['score']; ?> / <?php echo (int)$row['total_questions']; ?>
                                    </span>
                                </td>

                                <td class="<?php echo $percentClass; ?>">
                                    <?php echo number_format($percentage, 2); ?>%
                                </td>

                                <td>
                                    <?php echo $minutes; ?>m <?php echo str_pad($seconds, 2, '0', STR_PAD_LEFT); ?>s
                                </td>

                                <td>
                                    <?php if ((int) $row['flagged_overtime'] === 1): ?>
                                        <span class="percent-low" title="Submitted after the allotted exam time expired">⚠ Overtime</span>
                                    <?php else: ?>
                                        <span class="percent-good">On time</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row['submitted_at']); ?>
                                </td>

                                <td>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this result?');">
                                        <?php csrf_field(); ?>
                                        <input type="hidden" name="delete" value="<?php echo (int) $row['id']; ?>">
                                        <button type="submit" class="delete-btn">
                                            Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                No exam results found yet.
            </div>
        <?php endif; ?>
    </div>

</div>

</body>
</html>