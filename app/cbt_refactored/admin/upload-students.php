<?php
include '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

$message = "";
$generated = []; // rows of ['full_name','reg_no','class_name','pin'] shown once after upload
$MAX_CSV_BYTES = 2 * 1024 * 1024; // 2MB

/** Generate a random 6-digit numeric PIN as a string (keeps leading zeros). */
function generate_pin(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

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
        $duplicates = 0;
        $failed = 0;

        $checkStmt = $conn->prepare("SELECT id FROM students WHERE reg_no = ?");
        $insertStmt = $conn->prepare("
            INSERT INTO students (full_name, reg_no, class_name, pin_hash)
            VALUES (?, ?, ?, ?)
        ");

        $conn->begin_transaction();

        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if (count($data) >= 3) {
                $full_name = substr(trim($data[0]), 0, 100);
                $reg_no = substr(trim($data[1]), 0, 50);
                $class_name = substr(trim($data[2]), 0, 50);

                if ($full_name !== '' && $reg_no !== '' && $class_name !== '') {
                    // Skip rows whose reg_no already exists — never overwrite
                    // an existing student's PIN via bulk upload.
                    $checkStmt->bind_param("s", $reg_no);
                    $checkStmt->execute();
                    if ($checkStmt->get_result()->num_rows > 0) {
                        $duplicates++;
                        continue;
                    }

                    $pin = generate_pin();
                    $pin_hash = password_hash($pin, PASSWORD_DEFAULT);

                    $insertStmt->bind_param("ssss", $full_name, $reg_no, $class_name, $pin_hash);

                    if ($insertStmt->execute()) {
                        $generated[] = [
                            'full_name' => $full_name,
                            'reg_no' => $reg_no,
                            'class_name' => $class_name,
                            'pin' => $pin,
                        ];
                        $count++;
                    } else {
                        // Row wasn't actually saved — do NOT list it in $generated,
                        // or the admin would print/hand out a PIN for a student
                        // who doesn't exist in the database.
                        $failed++;
                    }
                    continue;
                }
            }
            $skipped++;
        }

        $conn->commit();
        fclose($handle);

        $message = "$count student(s) registered successfully.";
        if ($duplicates > 0) {
            $message .= " $duplicates row(s) skipped (registration number already exists).";
        }
        if ($skipped > 0) {
            $message .= " $skipped row(s) skipped for missing data.";
        }
        if ($failed > 0) {
            $message .= " $failed row(s) failed to save due to a database error — not included below, please retry them.";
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
    <title>Bulk Upload Students</title>
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .credentials-table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        .credentials-table th, .credentials-table td {
            padding: 10px 12px; text-align: left; border-bottom: 1px solid #e5e7eb; font-size: 14px;
        }
        .credentials-table thead { background: #1e3a8a; color: #fff; }
        .credentials-table .pin-cell { font-family: monospace; font-weight: bold; letter-spacing: 2px; }
        .credentials-warning {
            background: #fef3c7; border: 1px solid #fbbf24; color: #92400e;
            padding: 12px 16px; border-radius: 8px; margin-top: 16px; font-size: 14px;
        }
        .csv-format-box {
            background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 8px;
            padding: 12px 16px; font-size: 13px; margin-bottom: 15px;
        }
    </style>
</head>
<body class="login-body">
    <div class="login-container" style="max-width: 900px;">
        <h1>Bulk Upload Students (CSV)</h1>

        <?php if ($message): ?>
            <div class="success-box"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <div class="csv-format-box">
            CSV format (with header row):<br>
            <strong>full_name, reg_no, class_name</strong><br>
            Example: <code>Adaeze Okonkwo, 2026/SS3/014, SS3</code><br>
            <em>PINs are generated automatically for each student — do not include a PIN column.</em>
        </div>

        <form method="POST" enctype="multipart/form-data">
            <?php csrf_field(); ?>
            <input type="file" name="csv_file" accept=".csv" required>
            <button type="submit" class="btn-primary">Upload CSV</button>
        </form>
        <p style="font-size: 12px; color:#777; margin-top:8px;">Max file size: 2MB.</p>

        <a href="manage-students.php" class="btn-secondary">Manage Students</a>
        <a href="dashboard.php" class="btn-danger">Back</a>

        <?php if (!empty($generated)): ?>
            <div class="credentials-warning">
                <strong>These PINs are shown only once and cannot be recovered later.</strong>
                Download or print this list now and distribute the slips before leaving this page.
                If a PIN is lost afterward, it can only be regenerated one-by-one from Manage Students
                (which invalidates the old PIN).
            </div>

            <button type="button" class="btn-primary" onclick="downloadCredentialsCSV()" style="margin-top:12px;">
                Download as CSV
            </button>
            <button type="button" class="btn-secondary" onclick="window.print()" style="margin-top:12px;">
                Print This List
            </button>

            <table class="credentials-table" id="credentialsTable">
                <thead>
                    <tr>
                        <th>Full Name</th>
                        <th>Reg No</th>
                        <th>Class</th>
                        <th>PIN</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($generated as $row): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['reg_no']); ?></td>
                            <td><?php echo htmlspecialchars($row['class_name']); ?></td>
                            <td class="pin-cell"><?php echo htmlspecialchars($row['pin']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <script>
                function downloadCredentialsCSV() {
                    const rows = [["Full Name", "Reg No", "Class", "PIN"]];
                    document.querySelectorAll("#credentialsTable tbody tr").forEach(tr => {
                        const cells = Array.from(tr.querySelectorAll("td")).map(td => {
                            // Escape quotes for CSV safety
                            return '"' + td.textContent.trim().replace(/"/g, '""') + '"';
                        });
                        rows.push(cells);
                    });

                    const csvContent = rows.map(r => r.join(",")).join("\r\n");
                    const blob = new Blob([csvContent], { type: "text/csv;charset=utf-8;" });
                    const url = URL.createObjectURL(blob);

                    const link = document.createElement("a");
                    link.href = url;
                    link.setAttribute("download", "student_pins_" + new Date().toISOString().slice(0,10) + ".csv");
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    URL.revokeObjectURL(url);
                }
            </script>
        <?php endif; ?>
    </div>
</body>
</html>
