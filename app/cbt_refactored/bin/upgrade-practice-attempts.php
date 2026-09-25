<?php
/**
 * One-time upgrade for existing cbt_refactored installations.
 * Run from the project root:
 *
 * php bin/upgrade-practice-attempts.php
 */

require_once __DIR__ . '/../config.php';

/*
|--------------------------------------------------------------------------
| 1. Add per-attempt columns
|--------------------------------------------------------------------------
*/

$queries = [
    "ALTER TABLE results ADD COLUMN attempt_number INT NOT NULL DEFAULT 1 AFTER flagged_overtime",
    "ALTER TABLE results ADD COLUMN attempt_token CHAR(64) NULL AFTER attempt_number",
];

foreach ($queries as $sql) {
    if (!$conn->query($sql)) {
        if (stripos($conn->error, 'Duplicate column name') === false) {
            die('UPGRADE FAILED: ' . $conn->error . PHP_EOL);
        }
    }
}

/*
|--------------------------------------------------------------------------
| 2. Give existing results unique attempt tokens
|--------------------------------------------------------------------------
*/

$result = $conn->query(
    "SELECT id
     FROM results
     WHERE attempt_token IS NULL
        OR attempt_token = ''"
);

if (!$result) {
    die('UPGRADE FAILED: ' . $conn->error . PHP_EOL);
}

while ($row = $result->fetch_assoc()) {

    do {
        $token = bin2hex(random_bytes(32));

        $check = $conn->prepare(
            "SELECT id
             FROM results
             WHERE attempt_token = ?
             LIMIT 1"
        );

        $check->bind_param('s', $token);
        $check->execute();

        $exists = $check->get_result()->num_rows > 0;

        $check->close();

    } while ($exists);

    $update = $conn->prepare(
        "UPDATE results
         SET attempt_token = ?
         WHERE id = ?"
    );

    $update->bind_param(
        'si',
        $token,
        $row['id']
    );

    if (!$update->execute()) {
        $update->close();

        die(
            'UPGRADE FAILED: Unable to assign attempt token.'
            . PHP_EOL
        );
    }

    $update->close();
}

/*
|--------------------------------------------------------------------------
| 3. Inspect existing indexes
|--------------------------------------------------------------------------
*/

$indexes = $conn->query("SHOW INDEX FROM results");

if (!$indexes) {
    die('UPGRADE FAILED: ' . $conn->error . PHP_EOL);
}

$hasOldUnique = false;
$hasTokenUnique = false;
$hasAttemptUnique = false;
$hasStudentIndex = false;

while ($idx = $indexes->fetch_assoc()) {

    if ($idx['Key_name'] === 'unique_attempt') {
        $hasOldUnique = true;
    }

    if ($idx['Key_name'] === 'unique_attempt_token') {
        $hasTokenUnique = true;
    }

    if ($idx['Key_name'] === 'unique_student_exam_attempt') {
        $hasAttemptUnique = true;
    }

    if ($idx['Key_name'] === 'idx_results_student_id') {
        $hasStudentIndex = true;
    }
}

/*
|--------------------------------------------------------------------------
| 4. Create a normal student_id index
|
| The old unique_attempt index currently supports the student_id
| foreign key. We must create a replacement index before dropping it.
|--------------------------------------------------------------------------
*/

if (!$hasStudentIndex) {

    if (!$conn->query(
        "ALTER TABLE results
         ADD INDEX idx_results_student_id (student_id)"
    )) {
        die(
            'UPGRADE FAILED: Unable to create student_id index: '
            . $conn->error
            . PHP_EOL
        );
    }
}

/*
|--------------------------------------------------------------------------
| 5. Remove the old one-attempt-per-student/exam constraint
|--------------------------------------------------------------------------
*/

if ($hasOldUnique) {

    if (!$conn->query(
        "ALTER TABLE results
         DROP INDEX unique_attempt"
    )) {
        die(
            'UPGRADE FAILED: Cannot remove old unique_attempt index: '
            . $conn->error
            . PHP_EOL
        );
    }
}

/*
|--------------------------------------------------------------------------
| 6. Make attempt_token mandatory
|--------------------------------------------------------------------------
*/

if (!$conn->query(
    "ALTER TABLE results
     MODIFY attempt_token CHAR(64) NOT NULL"
)) {
    die(
        'UPGRADE FAILED: ' . $conn->error . PHP_EOL
    );
}

/*
|--------------------------------------------------------------------------
| 7. Make every attempt token unique
|--------------------------------------------------------------------------
*/

if (!$hasTokenUnique) {

    if (!$conn->query(
        "ALTER TABLE results
         ADD UNIQUE KEY unique_attempt_token (attempt_token)"
    )) {
        die(
            'UPGRADE FAILED: ' . $conn->error . PHP_EOL
        );
    }
}

/*
|--------------------------------------------------------------------------
| 8. Make attempt numbers unique per student/exam
|--------------------------------------------------------------------------
*/

if (!$hasAttemptUnique) {

    if (!$conn->query(
        "ALTER TABLE results
         ADD UNIQUE KEY unique_student_exam_attempt
         (student_id, exam_id, attempt_number)"
    )) {
        die(
            'UPGRADE FAILED: ' . $conn->error . PHP_EOL
        );
    }
}

echo "PRACTICE MODE UPGRADE SUCCESSFUL" . PHP_EOL;