<?php
session_start();
include '../config/database.php';
include '../config/semester_lifecycle.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$currentSemester = sem_syncStudentSemester($conn, $studentId);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subjectId = (int) $_POST['subject_id'];
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $taskType = $_POST['task_type'];
    $dueDate = $_POST['due_date'];

    $subjectCheck = mysqli_query(
        $conn,
        "SELECT subjectId FROM subjects WHERE subjectId = $subjectId AND studentId = $studentId"
    );

    if (mysqli_num_rows($subjectCheck) === 0) {
        $error = 'Choose one of your subjects.';
    } elseif ($title === '') {
        $error = 'Task title cannot be empty.';
    } elseif (!in_array($taskType, ['General', 'Exam Prep', 'Major Project'])) {
        $error = 'Choose a valid task type.';
    } elseif ($taskType === 'Exam Prep' && $dueDate === '') {
        $error = 'Exam Prep needs an exam date.';
    } elseif ($dueDate !== '' && (
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate) ||
        !checkdate((int) substr($dueDate, 5, 2), (int) substr($dueDate, 8, 2), (int) substr($dueDate, 0, 4))
    )) {
        $error = 'Enter a valid due date.';
    } elseif ($dueDate !== '' && strtotime($dueDate) < strtotime('today')) {
        $error = 'Due date cannot be earlier than today.';
    } elseif ($taskType === 'Exam Prep' && strtotime($dueDate) <= strtotime('today')) {
        $error = 'Exam date must be in the future.';
    } else {
        $title = mysqli_real_escape_string($conn, $title);
        $description = mysqli_real_escape_string($conn, $description);
        $taskType = mysqli_real_escape_string($conn, $taskType);
        $dueDateSql = $dueDate === '' ? 'NULL' : "'" . mysqli_real_escape_string($conn, $dueDate) . "'";

        $sql = "INSERT INTO academic_tasks (studentId, subjectId, title, description, taskType, dueDate)
                VALUES ($studentId, $subjectId, '$title', '$description', '$taskType', $dueDateSql)";

        if (mysqli_query($conn, $sql)) {
            $taskId = mysqli_insert_id($conn);
            header("Location: obstacles.php?task_id=$taskId");
            exit;
        } else {
            $error = 'Could not save task.';
        }
    }
}

$subjects = mysqli_query(
    $conn,
    "SELECT * FROM subjects WHERE studentId = $studentId AND semesterNumber = $currentSemester AND isArchived = 0 ORDER BY sortOrder, subjectId"
);
$subjectList = [];
while ($row = mysqli_fetch_assoc($subjects)) {
    $subjectList[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create Task - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
    <style>
        .chip-container {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 8px 0 16px;
        }
        .chip-btn {
            background: #fff;
            border: 1px solid var(--border);
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 0.88rem;
            color: var(--text);
            cursor: pointer;
            transition: all 0.15s;
        }
        .chip-btn:hover {
            border-color: var(--primary);
            background: #eef2ff;
            color: var(--primary);
        }
    </style>
</head>
<body>
    <header class="navbar">
        <a class="brand" href="home.php">🚀 StartSmart</a>
        <nav>
            <a href="home.php">Home</a>
            <a href="calendar.php">Calendar</a>
            <a href="create_task.php" class="active">New Task</a>
            <a href="task_history.php">Task History</a>
            <a href="extension_sync.php">Extension Sync</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <section class="card">
            <h2>📝 Add Academic Task</h2>
            <p class="note">Designed for lowest resistance: pick quick suggestions or type your own title.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form action="create_task.php" method="POST" id="taskForm">
                <label class="field">Subject
                    <select name="subject_id" id="subjectSelect" required>
                        <option value="">Choose a subject</option>
                        <?php foreach ($subjectList as $subject): ?>
                            <option value="<?php echo $subject['subjectId']; ?>">
                                Year <?php echo intdiv((int) $subject['semesterNumber'] - 1, 2) + 1; ?>,
                                Semester <?php echo (((int) $subject['semesterNumber'] - 1) % 2) + 1; ?> —
                                <?php echo htmlspecialchars($subject['subjectName']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <!-- 1-Tap Quick Task Suggestions to eliminate typing resistance -->
                <div style="margin-top: 10px;">
                    <span style="font-size:0.85rem; font-weight:600; color:var(--muted);">⚡ 1-Tap quick suggestions:</span>
                    <div class="chip-container">
                        <button type="button" class="chip-btn" onclick="fillTitle('Draft Lab Report 1')">📄 Lab Report</button>
                        <button type="button" class="chip-btn" onclick="fillTitle('Chapter 1 & 2 Revision')">📖 Lecture Revision</button>
                        <button type="button" class="chip-btn" onclick="fillTitle('Database SQL Assignment')">💾 SQL Assignment</button>
                        <button type="button" class="chip-btn" onclick="fillTitle('Sprint Planning & Slides')">📊 Milestone Slides</button>
                        <button type="button" class="chip-btn" onclick="fillTitle('Solve Past Year Quiz')">📝 Practice Quiz</button>
                    </div>
                </div>

                <label class="field">Task description / title
                    <input type="text" name="title" id="titleInput" maxlength="150" placeholder="e.g. Write the SRS test cases" required>
                </label>

                <div class="form-row-2">
                    <label class="field">Task type
                        <select name="task_type" id="taskTypeSelect" required onchange="handleTypeChange()">
                            <option value="General" selected>General</option>
                            <option value="Exam Prep">Exam Prep</option>
                            <option value="Major Project">Major Project</option>
                        </select>
                    </label>

                    <label class="field">Due date <small>(optional for General)</small>
                        <input type="date" name="due_date" id="dueDateInput" min="<?php echo date('Y-m-d'); ?>">
                    </label>
                </div>

                <!-- Collapsible optional details -->
                <details style="margin: 14px 0 20px;">
                    <summary style="cursor:pointer; color:var(--primary); font-size:0.9rem; font-weight:600;">
                        ➕ Add more details? <small>(optional)</small>
                    </summary>
                    <label class="field" style="margin-top:10px;">Additional details
                        <textarea name="description" rows="2" placeholder="Brief notes or requirements..."></textarea>
                    </label>
                </details>

                <div class="btn-row">
                    <button type="submit" class="btn">Save &amp; Identify Obstacle →</button>
                    <a class="btn btn-ghost" href="home.php">Cancel</a>
                </div>
            </form>
        </section>
    </main>

    <script>
        function fillTitle(text) {
            document.getElementById('titleInput').value = text;
            var subSelect = document.getElementById('subjectSelect');
            if (subSelect.selectedIndex === 0 && subSelect.options.length > 1) {
                subSelect.selectedIndex = 1;
            }
        }
        function handleTypeChange() {
            var type = document.getElementById('taskTypeSelect').value;
            var dueInput = document.getElementById('dueDateInput');
            if (type === 'Exam Prep') {
                dueInput.required = true;
            } else {
                dueInput.required = false;
            }
        }
    </script>
</body>
</html>