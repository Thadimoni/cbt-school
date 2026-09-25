<?php
include '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="cbt_results.csv"');

$output = fopen('php://output', 'w');
fputcsv($output, ['Student Name', 'Reg No', 'Class', 'Subject', 'Score', 'Total Questions', 'Attempt', 'Submitted At']);

$query = "
    SELECT students.full_name, students.reg_no, students.class_name,
           subjects.subject_name, results.score, results.total_questions, results.attempt_number, results.submitted_at
    FROM results
    JOIN students ON results.student_id = students.id
    JOIN subjects ON results.subject_id = subjects.id
    ORDER BY results.id DESC
";

$res = $conn->query($query);

while ($row = $res->fetch_assoc()) {
    fputcsv($output, [
        $row['full_name'],
        $row['reg_no'],
        $row['class_name'],
        $row['subject_name'],
        $row['score'],
        $row['total_questions'],
        $row['attempt_number'],
        $row['submitted_at']
    ]);
}

fclose($output);
exit();
?>