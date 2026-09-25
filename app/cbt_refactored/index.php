<?php 
include 'config.php'; 

$settings = $conn->query("SELECT * FROM settings LIMIT 1")->fetch_assoc();
$school_name = $settings['school_name'] ?? 'School CBT System';
$practice_mode = $settings['practice_mode'] ?? 0;

// Get active exams
$examQuery = "
    SELECT exams.*, subjects.subject_name 
    FROM exams
    JOIN subjects ON exams.subject_id = subjects.id
    WHERE exams.is_active = 1
    ORDER BY exams.created_at DESC
";
$exams = $conn->query($examQuery);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($school_name); ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-body">

<div class="login-container">
    <h1><?php echo htmlspecialchars($school_name); ?></h1>
    <p>JAMB-Style Computer Based Test</p>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="error-box">
            <?php 
                echo htmlspecialchars($_SESSION['error_message']); 
                unset($_SESSION['error_message']);
            ?>
        </div>
    <?php endif; ?>

    <form action="login.php" method="POST" autocomplete="off">
        <?php csrf_field(); ?>
        <input type="text" name="full_name" placeholder="Enter Full Name" required>
        <input type="text" name="reg_no" placeholder="Enter Registration Number" required>
        <input type="text" name="class_name" placeholder="Enter Class (e.g SS3)" required>
        <input type="password" name="pin" placeholder="Enter Your 6-Digit PIN" inputmode="numeric" pattern="[0-9]*" maxlength="6" required autocomplete="off">

        <label>Select Exam</label>
        <select name="exam_id" required>
            <option value="">-- Choose Active Exam --</option>
            <?php while($row = $exams->fetch_assoc()): ?>
                <option value="<?php echo $row['id']; ?>">
                    <?php echo htmlspecialchars($row['exam_title'] . " - " . $row['subject_name']); ?>
                </option>
            <?php endwhile; ?>
        </select>

        <button type="submit" class="btn-primary">
            <?php echo $practice_mode ? 'Start Practice' : 'Start Exam'; ?>
        </button>
    </form>
</div>

</body>
</html>