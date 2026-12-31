<?php
session_start();
include '../config/database.php';
include '../config/semester_lifecycle.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$message = '';
$error = '';
$selectedSemester = sem_syncStudentSemester($conn, $studentId);
$activeTerm = sem_getCurrentAcademicTerm($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_subject'])) {
        $subjectName = trim($_POST['subject_name'] ?? '');
        $subjectCode = mysqli_real_escape_string($conn, trim($_POST['subject_code'] ?? ''));
        $semesterNumber = $selectedSemester;
        if ($subjectName === '') {
            $error = 'Subject name cannot be empty.';
        } else {
            $subjectName = mysqli_real_escape_string($conn, $subjectName);
            $sql = "INSERT INTO subjects (studentId, subjectName, subjectCode, semesterNumber)
                    VALUES ('$studentId', '$subjectName', '$subjectCode', $semesterNumber)";
        }

        if ($error === '' && mysqli_query($conn, $sql)) {
            $message = 'Subject added.';
        } elseif ($error === '') {
            $error = 'Subject already exists or could not be saved.';
        }
    }

    if (isset($_POST['rename_subject'])) {
        $subjectId = (int) ($_POST['subject_id'] ?? 0);
        $subjectName = trim($_POST['subject_name'] ?? '');
        $subjectCode = mysqli_real_escape_string($conn, trim($_POST['subject_code'] ?? ''));
        if ($subjectName === '') {
            $error = 'Subject name cannot be empty.';
        } else {
            $subjectName = mysqli_real_escape_string($conn, $subjectName);
            $sql = "UPDATE subjects
                    SET subjectName = '$subjectName', subjectCode = '$subjectCode'
                    WHERE subjectId = $subjectId AND studentId = $studentId";
        }

        if ($error === '' && mysqli_query($conn, $sql)) {
            $message = 'Subject updated.';
        } elseif ($error === '') {
            $error = 'Subject already exists or could not be updated.';
        }
    }

    if (isset($_POST['move_subject'])) {
        $subjectId = (int) ($_POST['subject_id'] ?? 0);
        $direction = $_POST['direction'] ?? '';
        $subjects = mysqli_query(
            $conn,
            "SELECT subjectId FROM subjects
             WHERE studentId = $studentId AND semesterNumber = $selectedSemester
             ORDER BY sortOrder, subjectId"
        );
        $subjectIds = [];

        if ($subjects) {
            while ($subject = mysqli_fetch_assoc($subjects)) {
                $subjectIds[] = $subject['subjectId'];
            }
        }

        $position = array_search($subjectId, $subjectIds);
        $nextPosition = $direction === 'up' ? $position - 1 : $position + 1;

        if ($direction !== 'up' && $direction !== 'down') {
            $error = 'Choose a valid subject order.';
        } elseif (!$subjects) {
            $error = 'Could not load subjects for reordering.';
        } elseif ($position !== false && isset($subjectIds[$nextPosition])) {
            $firstId = $subjectIds[$position];
            $secondId = $subjectIds[$nextPosition];
            $subjectIds[$position] = $secondId;
            $subjectIds[$nextPosition] = $firstId;

            if (!mysqli_begin_transaction($conn)) {
                $error = 'Could not start updating subject order.';
            } else {
                foreach ($subjectIds as $order => $id) {
                    if (!mysqli_query(
                        $conn,
                        "UPDATE subjects SET sortOrder = $order
                         WHERE subjectId = $id AND studentId = $studentId AND semesterNumber = $selectedSemester"
                    )) {
                        mysqli_rollback($conn);
                        $error = 'Could not update subject order.';
                        break;
                    }
                }
                if ($error === '') {
                    if (mysqli_commit($conn)) {
                        $message = 'Subject order updated.';
                    } else {
                        mysqli_rollback($conn);
                        $error = 'Could not save subject order.';
                    }
                }
            }
        }
    }
}

$subjects = mysqli_query(
    $conn,
    "SELECT * FROM subjects
     WHERE studentId = $studentId AND semesterNumber = $selectedSemester AND isArchived = 0
     ORDER BY sortOrder, subjectId"
);
$tasks = mysqli_query(
    $conn,
    "SELECT academic_tasks.*, subjects.subjectName, subjects.subjectCode
     FROM academic_tasks
     JOIN subjects ON academic_tasks.subjectId = subjects.subjectId
     WHERE academic_tasks.studentId = $studentId AND subjects.semesterNumber = $selectedSemester AND subjects.isArchived = 0
     ORDER BY (academic_tasks.dueDate IS NULL), academic_tasks.dueDate ASC, academic_tasks.taskId DESC"
);
$missingCiRes = mysqli_query(
    $conn,
    "SELECT s.subjectCode, s.subjectName
     FROM subjects s
     WHERE s.studentId = $studentId AND s.semesterNumber = $selectedSemester AND s.isArchived = 0
       AND NOT EXISTS (SELECT 1 FROM academic_tasks t WHERE t.subjectId = s.subjectId AND t.externalEventUid LIKE 'ci-%')"
);
$missingCiList = [];
while ($missingCiRes && ($mr = mysqli_fetch_assoc($missingCiRes))) {
    $missingCiList[] = trim(($mr['subjectCode'] ? $mr['subjectCode'] . ' - ' : '') . $mr['subjectName']);
}
$semesterYear = intdiv($selectedSemester - 1, 2) + 1;
$semesterInYear = (($selectedSemester - 1) % 2) + 1;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Home - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
</head>
<body>
    <header class="navbar">
        <a class="brand" href="home.php">🚀 StartSmart</a>
        <nav>
            <a href="home.php" class="active">Home</a>
            <a href="calendar.php">Calendar</a>
            <a href="progress.php">My Forest</a>
            <a href="create_task.php">New Task</a>
            <a href="task_history.php">Task History</a>
            <a href="extension_sync.php">Extension Sync</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <section class="hero">
            <h1>Welcome, <?php echo htmlspecialchars($_SESSION['studentName']); ?>!</h1>
            <p>Focused on Year <?php echo $semesterYear; ?>, Semester <?php echo $semesterInYear; ?>. Pick a task, see its guidelines, and grow your forest.</p>
        </section>

        <?php if (!empty($missingCiList)): ?>
            <section class="card" style="background: var(--wood-soft); border-color: #e2d2b9;">
                <div class="section-head">
                    <h3>Setup Action Items</h3>
                    <a class="btn btn-small" href="calendar.php">Upload Missing CI</a>
                </div>
                <p style="margin:0 0 8px;"><strong>Missing Course Information:</strong> <?php echo htmlspecialchars(implode(', ', $missingCiList)); ?> — upload their CI PDF/XLSX in Calendar so all tests and marks % appear.</p>
                <p class="note" style="margin:0;"><strong>Groupmate Tip:</strong> For group assignments, upload your team's WhatsApp/Telegram chat export inside any task's <em>AI Hint</em> or <em>Obstacle</em> panel.</p>
            </section>
        <?php endif; ?>

        <section class="card voice-dump-card">
            <h2>🎙️ Voice dump</h2>
            <p class="note">Say what is on your mind. Review the transcript and task details before saving.</p>
            <form action="create_task.php" method="POST" id="voiceDumpForm">
                <label class="field" for="voiceDumpText">Your task or assignment notes</label>
                <textarea id="voiceDumpText" name="voice_dump_text" rows="4" required
                          placeholder="Tap Start speaking and describe the assignment..."></textarea>
                <p class="note" id="voiceDumpStatus" role="status" aria-live="polite">
                    Speech recognition availability depends on your browser.
                </p>
                <p class="note">Your browser's speech service processes speech; this app does not upload an audio recording. The transcript is only saved with your task after you review and submit it.</p>
                <div class="btn-row">
                    <button type="button" class="btn btn-ghost" id="startVoiceDump">🎙️ Start speaking</button>
                    <button type="button" class="btn btn-ghost" id="stopVoiceDump" disabled>Stop</button>
                    <button type="submit" class="btn">Continue to task details →</button>
                </div>
            </form>
        </section>

        <?php if ($message !== ''): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <section class="card">
            <div class="section-head">
                <h2>Current Semester Subjects</h2>
                <span class="badge">Year <?php echo $semesterYear; ?> · Semester <?php echo $semesterInYear; ?><?php if ($activeTerm): ?> (<?php echo htmlspecialchars($activeTerm['sessionLabel']); ?>)<?php endif; ?></span>
            </div>
            <p class="note" style="margin-bottom:14px;">Focused on your active semester only. Past semesters are automatically archived in <a href="task_history.php">Task History</a>.</p>

            <form action="home.php" method="POST" class="add-form">
                <input type="text" name="subject_name" placeholder="Subject name" required>
                <input type="text" name="subject_code" placeholder="Code (e.g. SECV3104)">
                <button type="submit" name="add_subject">+ Add Subject</button>
            </form>

            <div style="margin-top:12px;">
                <?php if (mysqli_num_rows($subjects) === 0): ?>
                    <p class="empty">No subjects in this semester yet. Add one or import your UTM calendar.</p>
                <?php endif; ?>
                <?php while ($subject = mysqli_fetch_assoc($subjects)): ?>
                    <div class="subject-row">
                        <form action="home.php" method="POST" class="edit-form">
                            <input type="hidden" name="subject_id" value="<?php echo $subject['subjectId']; ?>">
                            <input type="text" name="subject_name" value="<?php echo htmlspecialchars($subject['subjectName']); ?>" required>
                            <input type="text" name="subject_code" value="<?php echo htmlspecialchars($subject['subjectCode']); ?>">
                            <button type="submit" name="rename_subject" class="btn-small">Save</button>
                        </form>

                        <form action="home.php?semester=<?php echo $selectedSemester; ?>" method="POST">
                            <input type="hidden" name="subject_id" value="<?php echo $subject['subjectId']; ?>">
                            <input type="hidden" name="direction" value="up">
                            <button type="submit" name="move_subject" class="btn-icon" title="Move up">↑</button>
                        </form>

                        <form action="home.php?semester=<?php echo $selectedSemester; ?>" method="POST">
                            <input type="hidden" name="subject_id" value="<?php echo $subject['subjectId']; ?>">
                            <input type="hidden" name="direction" value="down">
                            <button type="submit" name="move_subject" class="btn-icon" title="Move down">↓</button>
                        </form>

                        <form action="delete_subject.php" method="POST"
                              onsubmit="return confirm('Delete this subject and its tasks?');">
                            <input type="hidden" name="id" value="<?php echo $subject['subjectId']; ?>">
                            <input type="hidden" name="semester" value="<?php echo $selectedSemester; ?>">
                            <button type="submit" class="btn-small btn-danger">Delete</button>
                        </form>
                    </div>
                <?php endwhile; ?>
            </div>
        </section>

        <section class="card">
            <div class="section-head">
                <h2>✅ Academic Tasks</h2>
                <a class="btn btn-small" href="create_task.php">+ Create Task</a>
            </div>

            <?php if (mysqli_num_rows($tasks) === 0): ?>
                <p class="empty">No tasks yet. Create your first one to get started!</p>
            <?php endif; ?>

            <?php while ($task = mysqli_fetch_assoc($tasks)): ?>
                <?php
                    $typeSlug = strtolower(str_replace(' ', '-', $task['taskType']));
                    $urgencyClass = 'urgency-later';
                    $dueLabel = 'No due date';
                    if ($task['dueDate']) {
                        $daysLeft = (int) floor((strtotime($task['dueDate']) - strtotime('today')) / 86400);
                        $dueLabel = $task['dueDate'];
                        if ($daysLeft < 0) {
                            $urgencyClass = 'urgency-critical';
                            $dueLabel .= ' (Overdue)';
                        } elseif ($daysLeft <= 2) {
                            $urgencyClass = 'urgency-critical';
                            $dueLabel .= $daysLeft === 0 ? ' (Today)' : " ({$daysLeft}d left)";
                        } elseif ($daysLeft <= 7) {
                            $urgencyClass = 'urgency-soon';
                            $dueLabel .= " ({$daysLeft}d left)";
                        }
                    }
                    $pct = max(0, min(100, (int) ($task['progress'] ?? 0)));
                    $healthClass = $pct >= 80 ? 'health-high' : ($pct >= 40 ? 'health-mid' : 'health-low');
                ?>
                <a class="task-item type-<?php echo $typeSlug; ?> <?php echo $urgencyClass; ?>" href="task.php?id=<?php echo $task['taskId']; ?>">
                    <div style="flex:1; min-width:0;">
                        <div class="task-title"><?php echo htmlspecialchars($task['title']); ?></div>
                        <div class="task-meta">
                            <?php echo htmlspecialchars($task['subjectName']); ?> ·
                            <span class="badge badge-<?php echo $typeSlug; ?>"><?php echo htmlspecialchars($task['taskType']); ?></span>
                        </div>
                        <div class="health-track" title="Completion Health: <?php echo $pct; ?>%">
                            <div class="health-fill <?php echo $healthClass; ?>" style="width: <?php echo $pct; ?>%;"></div>
                        </div>
                    </div>
                    <div class="task-due <?php echo $urgencyClass; ?>">
                        <?php echo htmlspecialchars($dueLabel); ?> · <?php echo $pct; ?>%
                    </div>
                </a>
            <?php endwhile; ?>
        </section>
    </main>
    <script>
        (function () {
            var input = document.getElementById('voiceDumpText');
            var status = document.getElementById('voiceDumpStatus');
            var startButton = document.getElementById('startVoiceDump');
            var stopButton = document.getElementById('stopVoiceDump');
            var Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;

            if (!Recognition) {
                status.textContent = 'Voice recognition is not available in this browser. You can still type or paste notes here.';
                startButton.disabled = true;
                return;
            }

            var recognition = new Recognition();
            var recognitionStarting = false;
            recognition.continuous = true;
            recognition.interimResults = true;

            recognition.onstart = function () {
                recognitionStarting = false;
                status.textContent = 'Listening… Speak naturally. Your transcript will appear here.';
                startButton.disabled = true;
                stopButton.disabled = false;
            };

            recognition.onresult = function (event) {
                var interim = '';
                for (var i = event.resultIndex; i < event.results.length; i++) {
                    var text = event.results[i][0].transcript.trim();
                    if (event.results[i].isFinal && text) {
                        input.value = (input.value.trim() ? input.value.trim() + ' ' : '') + text;
                    } else {
                        interim += text;
                    }
                }
                if (interim) {
                    status.textContent = 'Listening… ' + interim;
                }
            };

            recognition.onerror = function (event) {
                recognitionStarting = false;
                var messages = {
                    'not-allowed': 'Microphone access was denied. Allow microphone access in your browser to use voice input.',
                    'service-not-allowed': 'The browser speech service is unavailable. You can type or paste notes instead.',
                    'no-speech': 'No speech was detected. Try again when you are ready.',
                    'network': 'The browser speech service could not be reached. Check your connection and try again.'
                };
                status.textContent = messages[event.error] || 'Voice recognition stopped. You can retry or edit the transcript.';
            };

            recognition.onend = function () {
                recognitionStarting = false;
                startButton.disabled = false;
                stopButton.disabled = true;
                if (status.textContent.indexOf('Listening…') === 0) {
                    status.textContent = input.value.trim()
                        ? 'Voice input stopped. Review or edit your transcript before continuing.'
                        : 'Voice input stopped. Start again or type your notes.';
                }
            };

            startButton.addEventListener('click', function () {
                if (recognitionStarting) {
                    return;
                }
                recognitionStarting = true;
                startButton.disabled = true;
                status.textContent = 'Starting voice recognition…';
                try {
                    recognition.start();
                } catch (error) {
                    recognitionStarting = false;
                    startButton.disabled = false;
                    status.textContent = 'Could not start voice recognition: ' + error.message;
                }
            });

            stopButton.addEventListener('click', function () {
                recognition.stop();
            });
        }());
    </script>
</body>
</html>
