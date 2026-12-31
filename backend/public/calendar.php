<?php
session_start();
include '../config/database.php';
include '../config/ci_parser.php';
include '../config/semester_lifecycle.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$currentSemester = sem_syncStudentSemester($conn, $studentId);
$message = '';
$error = '';

// Handle Course Information Import
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_ci'])) {
    $selectedSubjectId = (int) ($_POST['subject_id'] ?? 0);
    $semesterNumber = $currentSemester;
    $pastedText = trim($_POST['ci_text'] ?? '');
    $pdfBytes = null;

    if (isset($_FILES['ci_pdf']) && $_FILES['ci_pdf']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['ci_pdf']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'xlsx'], true)) {
            $error = 'Please upload a valid .pdf or .xlsx file (or paste the Course Information text below).';
        } elseif ($_FILES['ci_pdf']['size'] > 10 * 1024 * 1024) {
            $error = 'File must be under 10 MB.';
        } else {
            $rawBytes = file_get_contents($_FILES['ci_pdf']['tmp_name']);
            if ($ext === 'xlsx') {
                $xlsxText = ci_extractTextFromXlsx($rawBytes);
                if ($xlsxText === '') {
                    $error = 'Could not read text from the .xlsx file.';
                } else {
                    $pastedText = trim($xlsxText . "\n" . $pastedText);
                }
            } else {
                $pdfBytes = $rawBytes;
            }
        }
    }

    if ($error === '' && $pdfBytes === null && $pastedText === '') {
        $error = 'Upload a Course Information PDF or paste its text first.';
    }

    if ($error === '') {
        $extracted = ci_extractWithGemini($pdfBytes, $pastedText);
        if ($extracted === null && $pastedText !== '') {
            $extracted = ci_extractFromTextFallback($pastedText);
        }

        if ($extracted === null || empty($extracted['milestones'])) {
            $error = $pdfBytes !== null && $pastedText === ''
                ? 'Could not parse the PDF automatically (check Gemini API key in ai_obstacles_hints.php, or paste the Course Information text below).'
                : 'No Week / assessment milestones were found in that text. Make sure Week 1..Week 14 lines are included.';
        } else {
            $courseCode = substr(trim((string) ($extracted['courseCode'] ?? '')), 0, 20);
            $courseName = substr(trim((string) ($extracted['courseName'] ?? ($courseCode ?: 'Course'))), 0, 100);

            // Resolve target subject
            $subjectId = 0;
            if ($selectedSubjectId > 0) {
                $chk = mysqli_query($conn, "SELECT subjectId, subjectCode, subjectName FROM subjects WHERE subjectId = $selectedSubjectId AND studentId = $studentId");
                if ($row = mysqli_fetch_assoc($chk)) {
                    $subjectId = (int) $row['subjectId'];
                    if ($courseCode === '' && !empty($row['subjectCode'])) {
                        $courseCode = $row['subjectCode'];
                    }
                }
            }
            if ($subjectId === 0) {
                $codeEsc = mysqli_real_escape_string($conn, $courseCode);
                $nameEsc = mysqli_real_escape_string($conn, $courseName);
                $find = mysqli_query(
                    $conn,
                    "SELECT subjectId FROM subjects WHERE studentId = $studentId AND semesterNumber = $semesterNumber AND (subjectCode = '$codeEsc' OR subjectName = '$nameEsc') LIMIT 1"
                );
                if ($row = mysqli_fetch_assoc($find)) {
                    $subjectId = (int) $row['subjectId'];
                } else {
                    mysqli_query(
                        $conn,
                        "INSERT INTO subjects (studentId, subjectName, subjectCode, semesterNumber) VALUES ($studentId, '$nameEsc', '$codeEsc', $semesterNumber)"
                    );
                    $subjectId = mysqli_insert_id($conn);
                }
            }

            $savedCount = ci_saveMilestones($conn, $studentId, $subjectId, $courseCode, $extracted, $semesterNumber);
            $message = "Extracted and synced {$savedCount} milestone(s) from Course Information into your calendar!";
        }
    }
}

// Determine requested month (defaults to 2026-12 during Sem 1 or current month)
$requestedMonth = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $requestedMonth)) {
    $requestedMonth = date('Y-m');
}
$monthStart = new DateTime($requestedMonth . '-01');
$prevMonth = (clone $monthStart)->modify('-1 month')->format('Y-m');
$nextMonth = (clone $monthStart)->modify('+1 month')->format('Y-m');
$monthEndStr = $monthStart->format('Y-m-t');
$monthStartStr = $monthStart->format('Y-m-01');

// Fetch tasks for this month + unscheduled tasks
$monthTasks = [];
$tRes = mysqli_query(
    $conn,
    "SELECT t.*, s.subjectCode, s.subjectName
     FROM academic_tasks t
     JOIN subjects s ON t.subjectId = s.subjectId
     WHERE t.studentId = $studentId AND t.dueDate BETWEEN '$monthStartStr' AND '$monthEndStr'
     ORDER BY t.dueDate, t.taskId"
);
if ($tRes) {
    while ($row = mysqli_fetch_assoc($tRes)) {
        $monthTasks[$row['dueDate']][] = $row;
    }
}

$unscheduledRes = mysqli_query(
    $conn,
    "SELECT t.*, s.subjectCode, s.subjectName
     FROM academic_tasks t
     JOIN subjects s ON t.subjectId = s.subjectId
     WHERE t.studentId = $studentId AND t.dueDate IS NULL
     ORDER BY t.taskId DESC LIMIT 20"
);

$subjectsRes = mysqli_query(
    $conn,
    "SELECT s.subjectId, s.subjectCode, s.subjectName, s.semesterNumber,
            (SELECT COUNT(*) FROM academic_tasks t WHERE t.subjectId = s.subjectId AND t.externalEventUid LIKE 'ci-%') AS ciCount
     FROM subjects s
     WHERE s.studentId = $studentId
     ORDER BY s.semesterNumber, s.sortOrder, s.subjectId"
);
$subjectsList = [];
$missingCiLabels = [];
while ($s = mysqli_fetch_assoc($subjectsRes)) {
    $subjectsList[] = $s;
    if ((int) $s['ciCount'] === 0) {
        $missingCiLabels[] = trim(($s['subjectCode'] ? $s['subjectCode'] . ' - ' : '') . $s['subjectName']);
    }
}

$holidays = utm_public_holidays_2026_2027();
$firstWeekday = (int) $monthStart->format('N'); // 1=Mon .. 7=Sun
$daysInMonth = (int) $monthStart->format('t');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Academic Calendar - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
    <style>
        .cal-toolbar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 18px; }
        .cal-quick-months { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 16px; }
        .cal-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 8px; }
        .cal-dow { font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.12em; color: var(--muted); text-align: center; padding-bottom: 6px; }
        .cal-cell {
            min-height: 112px;
            background: #fffefb;
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 8px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .cal-cell.empty { background: transparent; border-color: transparent; }
        .cal-cell.today { border-color: var(--forest); box-shadow: inset 0 0 0 1px var(--forest); }
        .cal-day-num { font-size: 0.8rem; font-weight: 600; color: var(--forest); display: flex; justify-content: space-between; align-items: center; }
        .cal-week-tag { font-size: 0.65rem; background: var(--sage-soft); color: var(--forest); padding: 2px 6px; border-radius: 999px; font-weight: 500; }
        .cal-holiday { font-size: 0.68rem; background: var(--wood-soft); color: #6a4f33; padding: 2px 6px; border-radius: 6px; }
        .cal-event {
            display: block;
            font-size: 0.72rem;
            line-height: 1.25;
            padding: 4px 6px;
            border-radius: 8px;
            background: var(--sage-wash);
            color: var(--text);
            border-left: 3px solid var(--forest);
            text-decoration: none;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .cal-event:hover { background: var(--sage-soft); text-decoration: none; }
        .cal-event.type-exam-prep { border-left-color: var(--clay); background: #f9eee8; }
        .cal-event.type-major-project { border-left-color: var(--wood); background: var(--wood-soft); }
        @media (max-width: 760px) {
            .cal-grid { grid-template-columns: 1fr; }
            .cal-dow, .cal-cell.empty { display: none; }
            .cal-cell { min-height: auto; }
        }
    </style>
</head>
<body>
    <header class="navbar">
        <a class="brand" href="home.php">StartSmart</a>
        <nav>
            <a href="home.php">Home</a>
            <a href="calendar.php" class="active">Calendar</a>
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
            <h1>Academic Calendar</h1>
            <p>UTM 2026/2027 weeks, public holidays, Moodle deadlines, and Course Information milestones in one view.</p>
        </section>

        <?php if ($message !== ''): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
        <?php if (!empty($missingCiLabels)): ?>
            <div class="alert alert-info">
                <strong>Course Information not yet imported for:</strong>
                <?php echo htmlspecialchars(implode(', ', $missingCiLabels)); ?>.
                Please drag &amp; drop or upload their CI file (`.pdf` or `.xlsx`) below so all test, assignment, and marks dates appear on your calendar.
            </div>
        <?php endif; ?>

        <section class="card">
            <div class="cal-toolbar">
                <h2 style="margin:0;"><?php echo $monthStart->format('F Y'); ?></h2>
                <div class="btn-row">
                    <a class="btn btn-ghost btn-small" href="calendar.php?month=<?php echo $prevMonth; ?>">← Prev</a>
                    <a class="btn btn-ghost btn-small" href="calendar.php?month=<?php echo date('Y-m'); ?>">Today</a>
                    <a class="btn btn-ghost btn-small" href="calendar.php?month=<?php echo $nextMonth; ?>">Next →</a>
                </div>
            </div>

            <div class="cal-quick-months">
                <?php foreach (['2026-10' => 'Oct 2026', '2026-11' => 'Nov 2026', '2026-12' => 'Dec 2026', '2027-01' => 'Jan 2027', '2027-02' => 'Feb 2027'] as $ym => $lbl): ?>
                    <a class="subject-tab <?php echo $requestedMonth === $ym ? 'active' : ''; ?>" href="calendar.php?month=<?php echo $ym; ?>"><?php echo $lbl; ?></a>
                <?php endforeach; ?>
            </div>

            <div class="cal-grid">
                <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dow): ?>
                    <div class="cal-dow"><?php echo $dow; ?></div>
                <?php endforeach; ?>

                <?php for ($blank = 1; $blank < $firstWeekday; $blank++): ?>
                    <div class="cal-cell empty"></div>
                <?php endfor; ?>

                <?php for ($day = 1; $day <= $daysInMonth; $day++):
                    $ymd = sprintf('%s-%02d', $requestedMonth, $day);
                    $isToday = ($ymd === date('Y-m-d'));
                    $dayOfWeek = (int) (new DateTime($ymd))->format('N');
                    $utmWeek = ($dayOfWeek === 1 || $day === 1) ? utm_week_for_date($ymd) : null;
                    $holidayName = $holidays[$ymd] ?? null;
                    $events = $monthTasks[$ymd] ?? [];
                ?>
                    <div class="cal-cell <?php echo $isToday ? 'today' : ''; ?>">
                        <div class="cal-day-num">
                            <span><?php echo $day; ?></span>
                        </div>
                        <?php if ($utmWeek): ?>
                            <div class="cal-week-tag"><?php echo htmlspecialchars($utmWeek['label']); ?></div>
                        <?php endif; ?>
                        <?php if ($holidayName): ?>
                            <div class="cal-holiday"><?php echo htmlspecialchars($holidayName); ?></div>
                        <?php endif; ?>
                        <?php foreach ($events as $ev):
                            $slug = strtolower(str_replace(' ', '-', $ev['taskType']));
                        ?>
                            <a class="cal-event type-<?php echo $slug; ?>" href="task.php?id=<?php echo (int) $ev['taskId']; ?>" title="<?php echo htmlspecialchars($ev['title']); ?>">
                                <?php echo htmlspecialchars($ev['title']); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endfor; ?>
            </div>
        </section>

        <!-- Course Information (CI) Importer -->
        <section class="card">
            <h2>Import Course Information (CI) Milestones</h2>
            <p class="note">Upload your Course Information PDF (e.g. from UTM e-Learning) or paste its text. StartSmart automatically maps <strong>Week 1–14</strong> milestones (Quizzes, A1/A2/A3 Kick-Off &amp; Submissions, Mid-Term, Project Demo) onto the UTM 2026/2027 Academic Calendar.</p>

            <form action="calendar.php?month=<?php echo htmlspecialchars($requestedMonth); ?>" method="POST" enctype="multipart/form-data">
                <label class="field">Target Subject <small>(or auto-detect from CI — saves to your active semester)</small>
                    <select name="subject_id">
                        <option value="0">Auto-detect course code from document</option>
                        <?php foreach ($subjectsList as $sub): ?>
                            <option value="<?php echo (int) $sub['subjectId']; ?>">
                                <?php echo htmlspecialchars(trim(($sub['subjectCode'] ? $sub['subjectCode'] . ' - ' : '') . $sub['subjectName'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <div id="ciDropZone" style="border:2px dashed var(--sage); background:var(--sage-wash); border-radius:16px; padding:20px; text-align:center; margin-bottom:16px; cursor:pointer;">
                    <div style="font-weight:600; color:var(--forest); margin-bottom:4px;">Drag &amp; drop your Course Information (.pdf or .xlsx) here</div>
                    <div id="ciFileLabel" class="note">or click to browse from your Downloads/StartSmart folder</div>
                    <input type="file" id="ciFileInput" name="ci_pdf" accept=".pdf,.xlsx,application/pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" style="display:none;">
                </div>

                <label class="field">Or paste Course Information text <small>(works offline too)</small>
                    <textarea name="ci_text" rows="5" placeholder="Paste Week 1..Week 14 schedule, Mid Term Test dates, Quiz & Assignment milestones..."></textarea>
                </label>

                <button type="submit" name="import_ci" class="btn">Extract Milestones &amp; Add to Calendar</button>
            </form>
        </section>
        <script>
            (function () {
                var zone = document.getElementById('ciDropZone');
                var input = document.getElementById('ciFileInput');
                var label = document.getElementById('ciFileLabel');
                if (!zone || !input) return;
                zone.addEventListener('click', function () { input.click(); });
                input.addEventListener('change', function () {
                    if (input.files && input.files[0]) label.textContent = 'Selected: ' + input.files[0].name;
                });
                zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.style.borderColor = 'var(--forest)'; });
                zone.addEventListener('dragleave', function () { zone.style.borderColor = 'var(--sage)'; });
                zone.addEventListener('drop', function (e) {
                    e.preventDefault();
                    zone.style.borderColor = 'var(--sage)';
                    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                        input.files = e.dataTransfer.files;
                        label.textContent = 'Selected: ' + e.dataTransfer.files[0].name;
                    }
                });
            }());
        </script>

        <?php if ($unscheduledRes && mysqli_num_rows($unscheduledRes) > 0): ?>
            <section class="card">
                <h3>Tasks Without a Due Date</h3>
                <p class="note">Synced items that had no deadline date yet. Open any task to assign a date.</p>
                <?php while ($ut = mysqli_fetch_assoc($unscheduledRes)): ?>
                    <a class="task-item" href="task.php?id=<?php echo (int) $ut['taskId']; ?>">
                        <div>
                            <div class="task-title"><?php echo htmlspecialchars($ut['title']); ?></div>
                            <div class="task-meta"><?php echo htmlspecialchars($ut['subjectName']); ?></div>
                        </div>
                        <span class="badge">No due date</span>
                    </a>
                <?php endwhile; ?>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
