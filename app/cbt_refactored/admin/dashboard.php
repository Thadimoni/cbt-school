<?php
include '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| Dashboard Statistics
|--------------------------------------------------------------------------
*/

$subjectCount = $conn->query(
    "SELECT COUNT(*) as total FROM subjects"
)->fetch_assoc()['total'];

$questionCount = $conn->query(
    "SELECT COUNT(*) as total FROM questions"
)->fetch_assoc()['total'];

$studentCount = $conn->query(
    "SELECT COUNT(*) as total FROM students"
)->fetch_assoc()['total'];

$resultCount = $conn->query(
    "SELECT COUNT(*) as total FROM results"
)->fetch_assoc()['total'];


/*
|--------------------------------------------------------------------------
| Detect Local Network IPv4 Address
|--------------------------------------------------------------------------
|
| We try to find the computer's private LAN address instead of returning
| 127.0.0.1, because students need to connect from other computers.
|
*/

function isPrivateIpv4(string $ip): bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return false;
    }

    $parts = explode('.', $ip);

    $first  = (int) $parts[0];
    $second = (int) $parts[1];

    /*
    |----------------------------------------------------------------------
    | 10.0.0.0/8
    |----------------------------------------------------------------------
    */
    if ($first === 10) {
        return true;
    }

    /*
    |----------------------------------------------------------------------
    | 172.16.0.0/12
    |----------------------------------------------------------------------
    */
    if ($first === 172 && $second >= 16 && $second <= 31) {
        return true;
    }

    /*
    |----------------------------------------------------------------------
    | 192.168.0.0/16
    |----------------------------------------------------------------------
    */
    if ($first === 192 && $second === 168) {
        return true;
    }

    return false;
}


function getLanIp(): ?string
{
    /*
    |--------------------------------------------------------------------------
    | Method 1: Use a UDP socket to determine the local interface
    |--------------------------------------------------------------------------
    |
    | This does not send application data. It allows Windows/PHP to tell us
    | which local network interface it would use for an outbound connection.
    |
    */

    if (function_exists('socket_create')) {
        $socket = @socket_create(
            AF_INET,
            SOCK_DGRAM,
            SOL_UDP
        );

        if ($socket !== false) {
            @socket_connect(
                $socket,
                '1.1.1.1',
                80
            );

            $localIp = null;
            $localPort = null;

            @socket_getsockname(
                $socket,
                $localIp,
                $localPort
            );

            @socket_close($socket);

            if (
                is_string($localIp) &&
                isPrivateIpv4($localIp)
            ) {
                return $localIp;
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Method 2: Resolve the computer hostname
    |--------------------------------------------------------------------------
    */

    $hostname = gethostname();

    if ($hostname) {
        $addresses = @gethostbynamel($hostname);

        if (is_array($addresses)) {
            foreach ($addresses as $address) {
                if (isPrivateIpv4($address)) {
                    return $address;
                }
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Method 3: Apache server address fallback
    |--------------------------------------------------------------------------
    */

    if (
        isset($_SERVER['SERVER_ADDR']) &&
        isPrivateIpv4($_SERVER['SERVER_ADDR'])
    ) {
        return $_SERVER['SERVER_ADDR'];
    }

    return null;
}


/*
|--------------------------------------------------------------------------
| Build Student Access URL
|--------------------------------------------------------------------------
*/

$lanIp = getLanIp();

$appRoot = dirname(
    dirname($_SERVER['SCRIPT_NAME'])
);

$appRoot = '/' . trim(
    str_replace('\\', '/', $appRoot),
    '/'
);

$studentUrl = null;

if ($lanIp) {
    $studentUrl =
        'http://' .
        $lanIp .
        $appRoot .
        '/';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Admin Dashboard - CBT System</title>

    <link
        rel="stylesheet"
        href="../assets/style.css"
    >

    <style>
        /*
        |--------------------------------------------------------------------------
        | Network Access Card
        |--------------------------------------------------------------------------
        */

        .network-access-card {
            margin-top: 24px;
            background:
                linear-gradient(
                    135deg,
                    #151525 0%,
                    #20203a 100%
                );
            color: #ffffff;
            border-radius: 18px;
            padding: 26px;
            box-shadow:
                0 14px 35px rgba(0, 0, 0, 0.12);
            position: relative;
            overflow: hidden;
        }

        .network-access-card::after {
            content: "";
            position: absolute;
            width: 170px;
            height: 170px;
            border-radius: 50%;
            background: rgba(45, 212, 191, 0.08);
            right: -55px;
            top: -55px;
        }

        .network-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
            position: relative;
            z-index: 1;
        }

        .network-title {
            margin: 0;
            font-size: 22px;
            font-weight: 700;
        }

        .network-subtitle {
            margin: 7px 0 0;
            color: #b9b9cb;
            font-size: 14px;
            line-height: 1.6;
            max-width: 700px;
        }

        .server-status {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 13px;
            border-radius: 999px;
            background: rgba(34, 197, 94, 0.12);
            border: 1px solid rgba(34, 197, 94, 0.28);
            color: #86efac;
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
        }

        .status-dot {
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #22c55e;
            box-shadow:
                0 0 0 4px rgba(34, 197, 94, 0.12);
        }

        .network-url-box {
            margin-top: 22px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.10);
            border-radius: 14px;
            padding: 17px;
            position: relative;
            z-index: 1;
        }

        .network-url-label {
            display: block;
            margin-bottom: 9px;
            color: #a8a8bb;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }

        .network-url-row {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .network-url {
            flex: 1;
            min-width: 240px;
            padding: 13px 14px;
            background: #0e0e18;
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 10px;
            color: #5eead4;
            font-family: Consolas, monospace;
            font-size: 14px;
            word-break: break-all;
        }

        .copy-network-url {
            border: none;
            border-radius: 10px;
            padding: 13px 17px;
            background: #14b8a6;
            color: #ffffff;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .copy-network-url:hover {
            background: #0d9488;
            transform: translateY(-1px);
        }

        .copy-network-url:active {
            transform: translateY(0);
        }

        .network-help {
            margin: 14px 0 0;
            color: #b9b9cb;
            font-size: 13px;
            line-height: 1.6;
        }

        .network-help strong {
            color: #ffffff;
        }

        .network-warning {
            margin-top: 14px;
            padding: 12px 14px;
            border-radius: 10px;
            background: rgba(251, 191, 36, 0.10);
            border: 1px solid rgba(251, 191, 36, 0.22);
            color: #fde68a;
            font-size: 13px;
            line-height: 1.5;
        }

        @media (max-width: 768px) {
            .network-access-card {
                padding: 20px;
            }

            .network-title {
                font-size: 19px;
            }

            .copy-network-url {
                width: 100%;
            }
        }
    </style>
</head>

<body class="admin-body">

<div class="admin-layout">

    <aside class="admin-sidebar">

        <h2>CBT Admin</h2>

        <ul>
            <li>
                <a href="dashboard.php">
                    Dashboard
                </a>
            </li>

            <li>
                <a href="manage-students.php">
                    Manage Students
                </a>
            </li>

            <li>
                <a href="upload-students.php">
                    Bulk Upload Students
                </a>
            </li>

            <li>
                <a href="add-subject.php">
                    Add Subject
                </a>
            </li>

            <li>
                <a href="add-question.php">
                    Add Question
                </a>
            </li>

            <li>
                <a href="manage-questions.php">
                    Manage Questions
                </a>
            </li>

            <li>
                <a href="view_results.php">
                    View Results
                </a>
            </li>

            <li>
                <a href="logout.php">
                    Logout
                </a>
            </li>
        </ul>

    </aside>


    <main class="admin-main">

        <div class="admin-topbar">

            <h1>
                Welcome,
                <?php
                echo htmlspecialchars(
                    $_SESSION['admin_username']
                );
                ?>
            </h1>

        </div>


        <!--
        |--------------------------------------------------------------------------
        | Statistics
        |--------------------------------------------------------------------------
        -->

        <div class="stats-grid">

            <div class="stat-card">
                <h3>
                    <?php echo $subjectCount; ?>
                </h3>
                <p>Subjects</p>
            </div>

            <div class="stat-card">
                <h3>
                    <?php echo $questionCount; ?>
                </h3>
                <p>Questions</p>
            </div>

            <div class="stat-card">
                <h3>
                    <?php echo $studentCount; ?>
                </h3>
                <p>Students</p>
            </div>

            <div class="stat-card">
                <h3>
                    <?php echo $resultCount; ?>
                </h3>
                <p>Results</p>
            </div>

        </div>


        <!--
        |--------------------------------------------------------------------------
        | Student Network Access
        |--------------------------------------------------------------------------
        -->

        <div class="network-access-card">

            <div class="network-header">

                <div>
                    <h2 class="network-title">
                        Student Network Access
                    </h2>

                    <p class="network-subtitle">
                        Students can connect from other laptops
                        on the same school Wi-Fi or local network
                        using the address below.
                    </p>
                </div>


                <div class="server-status">
                    <span class="status-dot"></span>
                    CBT Server Online
                </div>

            </div>


            <?php if ($studentUrl): ?>

                <div class="network-url-box">

                    <span class="network-url-label">
                        Student Access URL
                    </span>

                    <div class="network-url-row">

                        <div
                            class="network-url"
                            id="studentNetworkUrl"
                        >
                            <?php
                            echo htmlspecialchars(
                                $studentUrl
                            );
                            ?>
                        </div>

                        <button
                            type="button"
                            class="copy-network-url"
                            id="copyStudentUrl"
                        >
                            Copy Student URL
                        </button>

                    </div>

                    <p class="network-help">
                        Connect all student laptops to the
                        <strong>same Wi-Fi/LAN</strong>, then open
                        this address in Chrome, Edge, or another browser.
                    </p>

                </div>

            <?php else: ?>

                <div class="network-url-box">

                    <span class="network-url-label">
                        Student Access URL
                    </span>

                    <div class="network-warning">
                        The server's LAN address could not be detected
                        automatically. Check that this computer is
                        connected to the school's local network.
                    </div>

                </div>

            <?php endif; ?>

        </div>


        <!--
        |--------------------------------------------------------------------------
        | Quick Actions
        |--------------------------------------------------------------------------
        -->

        <div class="admin-card">

            <h2>Quick Actions</h2>

            <div class="quick-actions">

                <a
                    href="manage-students.php"
                    class="btn-primary small-btn"
                >
                    Manage Students
                </a>

                <a
                    href="upload-students.php"
                    class="btn-success small-btn"
                >
                    Bulk Upload Students
                </a>

                <a
                    href="add-subject.php"
                    class="btn-primary small-btn"
                >
                    Add Subject
                </a>

                <a
                    href="add-question.php"
                    class="btn-success small-btn"
                >
                    Add Question
                </a>

                <a
                    href="manage-questions.php"
                    class="btn-secondary small-btn"
                >
                    Manage Questions
                </a>

                <a
                    href="view_results.php"
                    class="btn-danger small-btn"
                >
                    View Results
                </a>

                <a
                    href="create-exam.php"
                    class="btn-primary"
                >
                    Create Exam Session
                </a>

                <a
                    href="manage-exams.php"
                    class="btn-primary"
                >
                    Manage Exams
                </a>

                <a
                    href="upload-questions.php"
                    class="btn-primary"
                >
                    Bulk Upload Questions (CSV)
                </a>

                <a
                    href="export-results.php"
                    class="btn-primary"
                >
                    Export Results CSV
                </a>

                <a
                    href="settings.php"
                    class="btn-primary"
                >
                    School Settings
                </a>

            </div>

        </div>

    </main>

</div>


<script>
    const copyButton =
        document.getElementById('copyStudentUrl');

    const studentUrlElement =
        document.getElementById('studentNetworkUrl');


    function setButtonText(text, delay = 1800) {

        if (!copyButton) {
            return;
        }

        const original =
            copyButton.textContent;

        copyButton.textContent =
            text;

        setTimeout(
            function () {
                copyButton.textContent =
                    original;
            },
            delay
        );
    }


    function selectStudentUrl() {

        if (!studentUrlElement) {
            return;
        }

        studentUrlElement.focus();
        studentUrlElement.select();

        if (
            typeof studentUrlElement.setSelectionRange
            === 'function'
        ) {
            studentUrlElement.setSelectionRange(
                0,
                studentUrlElement.value.length
            );
        }
    }


    function tryLegacyCopy() {

        if (!studentUrlElement) {
            return false;
        }

        selectStudentUrl();

        try {
            return document.execCommand('copy');
        } catch (error) {
            return false;
        }
    }


    async function copyStudentUrl() {

        if (
            !copyButton ||
            !studentUrlElement
        ) {
            return;
        }

        const url =
            studentUrlElement.value.trim();

        if (!url) {
            return;
        }


        /*
        |--------------------------------------------------------------------------
        | First attempt: Clipboard API
        |--------------------------------------------------------------------------
        */

        try {

            if (navigator.clipboard) {

                await navigator.clipboard.writeText(
                    url
                );

                setButtonText('Copied!');

                return;
            }

        } catch (error) {
            // Continue to legacy fallback.
        }


        /*
        |--------------------------------------------------------------------------
        | Second attempt: legacy copy
        |--------------------------------------------------------------------------
        */

        const copied =
            tryLegacyCopy();

        if (copied) {

            setButtonText('Copied!');

            return;
        }


        /*
        |--------------------------------------------------------------------------
        | Browser blocked clipboard access
        |--------------------------------------------------------------------------
        */

        selectStudentUrl();

        setButtonText(
            'Press Ctrl+C',
            2500
        );
    }


    if (copyButton) {

        copyButton.addEventListener(
            'click',
            copyStudentUrl
        );
    }


    if (studentUrlElement) {

        studentUrlElement.addEventListener(
            'click',
            function () {
                selectStudentUrl();
            }
        );
    }
</script>

<script>
(function () {
    function installCopyFix() {
        const input = document.getElementById("studentNetworkUrl");
        if (!input) return;

        const buttons = Array.from(document.querySelectorAll("button"));
        const originalButton = buttons.find(function (button) {
            return /copy student url/i.test(button.textContent || "");
        });

        if (!originalButton || originalButton.dataset.copyFixInstalled === "1") {
            return;
        }

        // Replace the existing button completely so old click handlers are removed.
        const button = originalButton.cloneNode(true);
        button.dataset.copyFixInstalled = "1";
        originalButton.replaceWith(button);

        button.addEventListener("click", function (event) {
            event.preventDefault();
            event.stopPropagation();

            const url = input.value || "";
            let copied = false;

            try {
                const helper = document.createElement("textarea");

                helper.value = url;
                helper.setAttribute("readonly", "");
                helper.style.position = "fixed";
                helper.style.left = "-9999px";
                helper.style.top = "0";
                helper.style.opacity = "0";

                document.body.appendChild(helper);

                helper.focus();
                helper.select();
                helper.setSelectionRange(0, helper.value.length);

                copied = document.execCommand("copy");

                document.body.removeChild(helper);
            } catch (error) {
                copied = false;
            }

            if (copied) {
                const oldText = button.textContent;
                button.textContent = "Copied!";

                setTimeout(function () {
                    button.textContent = oldText;
                }, 1800);
            } else {
                input.focus();
                input.select();
                input.setSelectionRange(0, input.value.length);

                const oldText = button.textContent;
                button.textContent = "Press Ctrl+C";

                setTimeout(function () {
                    button.textContent = oldText;
                }, 2500);
            }
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", installCopyFix);
    } else {
        installCopyFix();
    }
})();
</script>
</body>
</html>
