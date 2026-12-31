<?php
session_start();
include '../config/database.php';
include '../config/semester_lifecycle.php';
include '../config/ai_obstacles_hints.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$adminId = (int) $_SESSION['studentId'];
$roleStmt = mysqli_prepare($conn, 'SELECT role FROM students WHERE studentId = ? LIMIT 1');
mysqli_stmt_bind_param($roleStmt, 'i', $adminId);
mysqli_stmt_execute($roleStmt);
$roleRow = mysqli_fetch_assoc(mysqli_stmt_get_result($roleStmt));
mysqli_stmt_close($roleStmt);

if (!$roleRow || $roleRow['role'] !== 'admin') {
    http_response_code(403);
    $_SESSION['role'] = $roleRow['role'] ?? 'student';
    header('Location: home.php');
    exit;
}

$message = '';
$error = '';

/**
 * Extracts yearly Semester I & II start/end dates from an uploaded UTM Academic Calendar PDF via Gemini.
 */
function admin_extractSemesterCalendarPdf(string $pdfBytes): ?array
{
    $apiKey = defined('US005_US009_AI_API_KEY') ? trim(US005_US009_AI_API_KEY) : '';
    if ($apiKey === '' || !function_exists('curl_init')) {
        return null;
    }
    $model = defined('US005_US009_AI_MODEL') && US005_US009_AI_MODEL ? US005_US009_AI_MODEL : 'gemini-flash-lite-latest';
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey);

    $prompt = "Extract the Semester I and Semester II start and end dates from this university Academic Calendar PDF.\n"
        . "Return ONLY valid JSON array:\n"
        . '[{"sessionLabel":"2026/2027","termNumber":1,"startDate":"2026-10-12","endDate":"2027-03-21"},{"sessionLabel":"2026/2027","termNumber":2,"startDate":"2027-03-22","endDate":"2027-10-03"}]. '
        . "Use YYYY-MM-DD for dates and termNumber 1 for Semester I, 2 for Semester II.";

    $payload = [
        'contents' => [[
            'role' => 'user',
            'parts' => [
                ['text' => $prompt],
                ['inline_data' => ['mime_type' => 'application/pdf', 'data' => base64_encode($pdfBytes)]],
            ],
        ]],
        'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 800],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false || $code < 200 || $code >= 300) {
        return null;
    }
    $data = json_decode($raw, true);
    $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if (preg_match('/\[[\s\S]*\]/', $text, $m)) {
        $rows = json_decode($m[0], true);
        return is_array($rows) ? $rows : null;
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_term'])) {
        $sessionLabel = trim($_POST['session_label'] ?? '');
        $termNumber = (int) ($_POST['term_number'] ?? 1);
        $startDate = trim($_POST['start_date'] ?? '');
        $endDate = trim($_POST['end_date'] ?? '');

        if ($sessionLabel === '' || !in_array($termNumber, [1, 2], true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $error = 'Please fill in a valid session label, semester number (1 or 2), start date, and end date.';
        } elseif ($endDate <= $startDate) {
            $error = 'End date must be after start date.';
        } else {
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO academic_semesters (sessionLabel, termNumber, startDate, endDate) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE startDate = VALUES(startDate), endDate = VALUES(endDate)'
            );
            mysqli_stmt_bind_param($stmt, 'siss', $sessionLabel, $termNumber, $startDate, $endDate);
            if (mysqli_stmt_execute($stmt)) {
                $message = "Saved {$sessionLabel} Semester {$termNumber} ({$startDate} to {$endDate}).";
            } else {
                $error = 'Could not save semester term.';
            }
            mysqli_stmt_close($stmt);
        }
    } elseif (isset($_POST['upload_calendar_pdf'])) {
        if (!isset($_FILES['calendar_pdf']) || $_FILES['calendar_pdf']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Please choose an Academic Calendar .pdf file to upload.';
        } else {
            $bytes = file_get_contents($_FILES['calendar_pdf']['tmp_name']);
            $terms = admin_extractSemesterCalendarPdf($bytes);
            if (!$terms) {
                $error = 'Could not parse semester dates from the PDF automatically. You can enter them manually below.';
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO academic_semesters (sessionLabel, termNumber, startDate, endDate) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE startDate = VALUES(startDate), endDate = VALUES(endDate)'
                );
                $count = 0;
                foreach ($terms as $t) {
                    $lbl = trim((string) ($t['sessionLabel'] ?? ''));
                    $num = (int) ($t['termNumber'] ?? 0);
                    $sd = trim((string) ($t['startDate'] ?? ''));
                    $ed = trim((string) ($t['endDate'] ?? ''));
                    if ($lbl !== '' && in_array($num, [1, 2], true) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sd) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ed)) {
                        mysqli_stmt_bind_param($stmt, 'siss', $lbl, $num, $sd, $ed);
                        mysqli_stmt_execute($stmt);
                        $count++;
                    }
                }
                mysqli_stmt_close($stmt);
                $message = "Imported {$count} semester term(s) from the Academic Calendar PDF.";
            }
        }
    } elseif (isset($_POST['run_rollover'])) {
        $stuRes = mysqli_query($conn, "SELECT studentId FROM students WHERE role = 'student'");
        $updated = 0;
        while ($stuRes && ($r = mysqli_fetch_assoc($stuRes))) {
            sem_syncStudentSemester($conn, (int) $r['studentId']);
            $updated++;
        }
        $message = "Checked semester rollover & archived past semesters for {$updated} student account(s).";
    }
}

$stats = ['students' => 0, 'admins' => 0, 'subjects' => 0, 'tasks' => 0];
$res = mysqli_query($conn, "SELECT
    SUM(role = 'student') AS students,
    SUM(role = 'admin') AS admins,
    (SELECT COUNT(*) FROM subjects WHERE isArchived = 0) AS subjects,
    (SELECT COUNT(*) FROM academic_tasks) AS tasks
    FROM students");
if ($res && ($row = mysqli_fetch_assoc($res))) {
    $stats = array_map('intval', $row);
}

$terms = mysqli_query($conn, "SELECT * FROM academic_semesters ORDER BY startDate ASC");
$users = mysqli_query($conn, "SELECT s.studentId, s.name, s.email, s.role, s.currentSemester, s.createdAt,
        (SELECT COUNT(*) FROM subjects sb WHERE sb.studentId = s.studentId AND sb.isArchived = 0) AS subjectCount,
        (SELECT COUNT(*) FROM academic_tasks t WHERE t.studentId = s.studentId) AS taskCount
    FROM students s
    ORDER BY s.createdAt DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
</head>
<body>
    <header class="navbar">
        <a class="brand" href="admin.php">StartSmart Admin</a>
        <nav>
            <a href="admin.php" class="active">Dashboard</a>
            <a href="home.php">Student View</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <section class="hero">
            <h1>Admin Dashboard</h1>
            <p>Manage yearly academic semester calendars, automatic semester rollover, and student accounts.</p>
        </section>

        <?php if ($message !== ''): ?><div class="alert alert-success"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="alert alert-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>

        <div class="admin-stats">
            <div class="admin-stat"><div class="num"><?php echo $stats['students']; ?></div><div class="lbl">Students</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['admins']; ?></div><div class="lbl">Admins</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['subjects']; ?></div><div class="lbl">Active Subjects</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['tasks']; ?></div><div class="lbl">Tasks</div></div>
        </div>

        <!-- Semester Calendar Management -->
        <section class="card">
            <div class="section-head">
                <h2>Academic Semester Calendar</h2>
                <form action="admin.php" method="POST" style="margin:0;">
                    <button type="submit" name="run_rollover" class="btn-ghost btn-small">Sync All Student Semesters Now</button>
                </form>
            </div>
            <p class="note">Once today's date passes a semester's end date, students automatically advance to their next semester and past semesters are archived.</p>

            <div class="table-wrap" style="margin-bottom:20px;">
                <table class="admin-table">
                    <thead>
                        <tr><th>Academic Session</th><th>Semester</th><th>Start Date</th><th>End Date</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($terms): while ($t = mysqli_fetch_assoc($terms)): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($t['sessionLabel']); ?></strong></td>
                                <td>Semester <?php echo (int) $t['termNumber']; ?></td>
                                <td><?php echo htmlspecialchars($t['startDate']); ?></td>
                                <td><?php echo htmlspecialchars($t['endDate']); ?></td>
                            </tr>
                        <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="form-row-2">
                <form action="admin.php" method="POST" enctype="multipart/form-data">
                    <h3 style="margin-bottom:10px;">Upload Yearly Calendar PDF</h3>
                    <label class="field">Academic Calendar (.pdf)
                        <input type="file" name="calendar_pdf" accept=".pdf,application/pdf" required>
                    </label>
                    <button type="submit" name="upload_calendar_pdf" class="btn btn-small">Extract Dates from PDF</button>
                </form>

                <form action="admin.php" method="POST">
                    <h3 style="margin-bottom:10px;">Add / Update Semester Dates</h3>
                    <div class="form-row-2">
                        <label class="field">Session
                            <input type="text" name="session_label" placeholder="e.g. 2027/2028" required>
                        </label>
                        <label class="field">Semester
                            <select name="term_number">
                                <option value="1">Semester 1</option>
                                <option value="2">Semester 2</option>
                            </select>
                        </label>
                    </div>
                    <div class="form-row-2">
                        <label class="field">Start Date
                            <input type="date" name="start_date" required>
                        </label>
                        <label class="field">End Date
                            <input type="date" name="end_date" required>
                        </label>
                    </div>
                    <button type="submit" name="save_term" class="btn btn-small">Save Semester Term</button>
                </form>
            </div>
        </section>

        <section class="card">
            <h2>All Accounts</h2>
            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Current Semester</th><th>Active Subjects</th><th>Tasks</th><th>Joined</th></tr>
                    </thead>
                    <tbody>
                    <?php if ($users): while ($u = mysqli_fetch_assoc($users)): ?>
                        <tr>
                            <td><?php echo (int) $u['studentId']; ?></td>
                            <td><?php echo htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><span class="badge badge-<?php echo $u['role'] === 'admin' ? 'admin' : 'student'; ?>"><?php echo htmlspecialchars($u['role'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                            <td><?php echo $u['role'] === 'student' ? htmlspecialchars(sem_formatLabel((int) ($u['currentSemester'] ?? 5))) : '—'; ?></td>
                            <td><?php echo (int) $u['subjectCount']; ?></td>
                            <td><?php echo (int) $u['taskCount']; ?></td>
                            <td><?php echo htmlspecialchars(substr($u['createdAt'], 0, 10), ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
