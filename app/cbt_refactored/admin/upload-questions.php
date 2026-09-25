<?php
include '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

$message = "";
$MAX_CSV_BYTES = 2 * 1024 * 1024; // 2MB

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['csv_file'])) {
    csrf_verify();

    $upload = $_FILES['csv_file'];

    if ($upload['error'] !== UPLOAD_ERR_OK) {
        $message = "Upload failed (error code {$upload['error']}).";
    } elseif ($upload['size'] > $MAX_CSV_BYTES) {
        $message = "File is too large. Maximum size is 2MB.";
    } elseif (strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION)) !== 'csv') {
        $message = "Only .csv files are accepted.";
    } elseif (($handle = fopen($upload['tmp_name'], "r")) !== FALSE) {
        fgetcsv($handle); // skip header
        $count = 0;
        $skipped = 0;
        $failed = 0;

        $stmt = $conn->prepare("
            INSERT INTO questions (subject_id, question_text, option_a, option_b, option_c, option_d, correct_option)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $conn->begin_transaction();

        while (($data = fgetcsv($handle, 2000, ",")) !== FALSE) {
            if (count($data) >= 7) {
                $subject_id = intval($data[0]);
                $question_text = trim($data[1]);
                $option_a = trim($data[2]);
                $option_b = trim($data[3]);
                $option_c = trim($data[4]);
                $option_d = trim($data[5]);
                $correct_option = strtoupper(trim($data[6]));

                if ($subject_id > 0 && $question_text !== '' && $option_a !== '' && $option_b !== ''
                    && $option_c !== '' && $option_d !== '' && in_array($correct_option, ['A', 'B', 'C', 'D'], true)) {
                    $stmt->bind_param("issssss", $subject_id, $question_text, $option_a, $option_b, $option_c, $option_d, $correct_option);
                    // e.g. subject_id doesn't actually match a real subject —
                    // the foreign key rejects the insert, execute() returns
                    // false, and this row must NOT be counted as uploaded.
                    if ($stmt->execute()) {
                        $count++;
                    } else {
                        $failed++;
                    }
                    continue;
                }
            }
            $skipped++;
        }

        $conn->commit();
        fclose($handle);

        $message = "$count questions uploaded successfully.";
        if ($skipped > 0) {
            $message .= " $skipped row(s) were skipped for missing/invalid data.";
        }
        if ($failed > 0) {
            $message .= " $failed row(s) failed to save (check the subject_id matches an existing subject).";
        }
    } else {
        $message = "Failed to open CSV file.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Upload Questions</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body class="login-body">
    <div class="login-container">
        <h1>Bulk Upload Questions (CSV)</h1>

        <?php if($message): ?>
            <div class="success-box"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <p style="margin-bottom: 15px; font-size: 14px;">
            CSV format:<br>
            <strong>subject_id, question_text, option_a, option_b, option_c, option_d, correct_option</strong>
        </p>

        <form method="POST" enctype="multipart/form-data">
            <?php csrf_field(); ?>
            <input type="file" name="csv_file" accept=".csv" required>
            <button type="submit" class="btn-primary">Upload CSV</button>
        </form>
        <p style="font-size: 12px; color:#777; margin-top:8px;">Max file size: 2MB.</p>

        <a href="dashboard.php" class="btn-danger">Back</a>
    </div>
</body>
</html>