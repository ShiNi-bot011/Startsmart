<?php
session_start();
include '../config/database.php';
include '../config/checklist.php';
include '../config/us008_us010_helpers.php';
include '../config/ai_obstacles_hints.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$taskId = (int) ($_GET['id'] ?? $_POST['task_id'] ?? 0);
$taskResult = mysqli_query(
    $conn,
    "SELECT t.*, s.subjectName, s.subjectCode
     FROM academic_tasks t
     JOIN subjects s ON t.subjectId = s.subjectId
     WHERE t.taskId = $taskId AND t.studentId = $studentId"
);
$task = mysqli_fetch_assoc($taskResult);

if (!$task) {
    die('Task not found.');
}

$subjectId = (int) $task['subjectId'];
$subjectLabel = trim(($task['subjectCode'] ? $task['subjectCode'] . ' - ' : '') . $task['subjectName']);
$notice = '';
$error = '';

// Fetch synced course files (guidelines, slides, tutorials, CI) for this subject
$courseFiles = [];
$cfRes = mysqli_query($conn, "SELECT * FROM course_files WHERE studentId = $studentId AND subjectId = $subjectId ORDER BY FIELD(fileRole, 'guideline', 'ci', 'tutorial', 'slide'), fileId DESC");
while ($cfRes && ($cf = mysqli_fetch_assoc($cfRes))) {
    $courseFiles[] = $cf;
}

// Handle POST actions: (1) AI Chat / Guideline Tips, (2) 1-Tap Add Step to Checklist
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_step_to_checklist'])) {
        $stepText = trim($_POST['step_text'] ?? '');
        if ($stepText !== '') {
            $cl = cl_getChecklist($conn, $taskId);
            if (!$cl) {
                mysqli_query($conn, "INSERT INTO checklists (taskId, isAccepted) VALUES ($taskId, 1)");
                $checklistId = mysqli_insert_id($conn);
                $nextOrder = 1;
            } else {
                $checklistId = (int) $cl['checklistId'];
                mysqli_query($conn, "UPDATE checklists SET isAccepted = 1 WHERE checklistId = $checklistId");
                $ordRes = mysqli_query($conn, "SELECT COALESCE(MAX(sortOrder), 0) + 1 AS nxt FROM checklist_items WHERE checklistId = $checklistId");
                $nextOrder = $ordRes ? (int) mysqli_fetch_assoc($ordRes)['nxt'] : 1;
            }
            $safeStep = mysqli_real_escape_string($conn, substr($stepText, 0, 255));
            mysqli_query($conn, "INSERT INTO checklist_items (checklistId, description, isCompleted, sortOrder) VALUES ($checklistId, '$safeStep', 0, $nextOrder)");
            try { us008_recalculateProgress($conn, $taskId); } catch (Throwable $e) {}
            $notice = 'Added step to your checklist!';
        }
    } elseif (isset($_POST['ask_task_ai']) || isset($_POST['analyze_pdfs'])) {
        $userMsg = isset($_POST['analyze_pdfs'])
            ? 'Read the attached requirement/guideline PDF and lecture slides, summarize what is required, and give me 3-5 concrete starter steps.'
            : trim($_POST['ai_prompt'] ?? '');

        if ($userMsg === '') {
            $error = 'Enter a question or tap "Analyze Guidelines & Slides".';
        } else {
            // Attach the top guideline/CI PDF (if present on disk) so Gemini reads the actual PDF
            $pdfBytes = null;
            $attachedNames = [];
            foreach ($courseFiles as $cf) {
                $attachedNames[] = "[{$cf['fileRole']}] {$cf['fileName']}";
                if ($pdfBytes === null && in_array($cf['fileRole'], ['guideline', 'ci'], true)) {
                    $abs = __DIR__ . '/../' . $cf['storagePath'];
                    if (is_file($abs) && filesize($abs) <= 4 * 1024 * 1024 && strtolower(pathinfo($abs, PATHINFO_EXTENSION)) === 'pdf') {
                        $pdfBytes = file_get_contents($abs);
                    }
                }
            }

            $sysPrompt = "You are StartSmart AI, a university study coach. "
                . "Give clear starting tips based on the course files/guidelines provided, and list 3-5 concrete actionable checklist steps formatted cleanly on separate lines starting with 'STEP: ' so the student can add each step with one tap.";
            $fullPrompt = "Course: {$subjectLabel}\nTask: {$task['title']}\nDetails: {$task['description']}\n"
                . (!empty($attachedNames) ? "Available Course Files: " . implode(', ', $attachedNames) . "\n" : '')
                . "Student Question: {$userMsg}";

            $reply = us005_us009_callLLM($sysPrompt, $fullPrompt, $pdfBytes);
            if ($reply === null) {
                $reply = "Starting Guidance for {$task['title']}:\n"
                    . "STEP: Open the guideline PDF and list the required sections/deliverables (2 min)\n"
                    . "STEP: Review the relevant lecture slide examples for this topic\n"
                    . "STEP: Create a skeleton outline or starter file before filling in details";
            }

            us009_logAiInteraction($conn, $taskId, $subjectLabel, $userMsg, $reply);
            $notice = 'AI guidance updated below. Tap "+ Add to Checklist" on any step to save it.';
        }
    }
}

$obstacleResult = mysqli_query($conn, "SELECT * FROM task_obstacles WHERE taskId = $taskId ORDER BY obstacleId DESC LIMIT 1");
$obstacle = $obstacleResult ? mysqli_fetch_assoc($obstacleResult) : null;

$clSummary = null;
$clItems = [];
try {
    $clRow = cl_getChecklist($conn, $taskId);
    if ($clRow) {
        $clItems = cl_getItems($conn, (int) $clRow['checklistId']);
        $clSummary = cl_progress($clItems);
        $clSummary['accepted'] = (int) $clRow['isAccepted'] === 1;
    }
} catch (Throwable $e) {
    $clSummary = null;
}

// Fetch saved AI conversation messages for this task
$chatMessages = [];
$msgRes = mysqli_query(
    $conn,
    "SELECT m.sender, m.content, m.sentAt
     FROM ai_messages m
     JOIN ai_conversations c ON m.conversationId = c.conversationId
     WHERE c.taskId = $taskId
     ORDER BY m.messageId ASC"
);
while ($msgRes && ($mr = mysqli_fetch_assoc($msgRes))) {
    $chatMessages[] = $mr;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($task['title']); ?> - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
</head>
<body>
    <header class="navbar">
        <a class="brand" href="home.php">StartSmart</a>
        <nav>
            <a href="home.php">Home</a>
            <a href="calendar.php">Calendar</a>
            <a href="progress.php">My Forest</a>
            <a href="create_task.php">New Task</a>
            <a href="task_history.php">Task History</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <?php $typeSlug = strtolower(str_replace(' ', '-', $task['taskType'])); ?>
        <section class="hero">
            <h1><?php echo htmlspecialchars($task['title']); ?></h1>
            <p><?php echo htmlspecialchars($subjectLabel); ?></p>
        </section>

        <?php if ($notice !== ''): ?><div class="alert alert-success"><?php echo htmlspecialchars($notice); ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <section class="card">
            <div class="detail-grid">
                <div>
                    <div class="label">Category</div>
                    <div class="value"><span class="badge badge-<?php echo $typeSlug; ?>"><?php echo htmlspecialchars($task['taskType']); ?></span></div>
                </div>
                <div>
                    <div class="label">Due Date</div>
                    <div class="value"><?php echo htmlspecialchars($task['dueDate'] ?: 'Not set'); ?></div>
                </div>
                <div>
                    <div class="label">Completion Health</div>
                    <div class="value"><?php echo (int) ($task['progress'] ?? 0); ?>%</div>
                </div>
            </div>
            <?php if (trim((string) $task['description']) !== ''): ?>
                <hr style="border:none;border-top:1px solid var(--border);margin:16px 0;">
                <div class="label" style="font-size:0.7rem;text-transform:uppercase;color:var(--muted);letter-spacing:0.12em;">Details</div>
                <p><?php echo nl2br(htmlspecialchars($task['description'])); ?></p>
            <?php endif; ?>
        </section>

        <!-- Matched Course PDFs & Slides + AI Discussion Chat -->
        <section class="card">
            <div class="section-head">
                <h3>Course Guidelines, Slides &amp; AI Discussion</h3>
                <form action="task.php?id=<?php echo $taskId; ?>" method="POST" style="margin:0;">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <button type="submit" name="analyze_pdfs" class="btn btn-small">Analyze Guidelines &amp; Slides</button>
                </form>
            </div>

            <?php if (!empty($courseFiles)): ?>
                <div class="callout">
                    <strong>Synced Course Materials (<?php echo count($courseFiles); ?>):</strong>
                    <div style="display:flex; flex-wrap:wrap; gap:6px; margin-top:8px;">
                        <?php foreach ($courseFiles as $cf): ?>
                            <span class="badge">[<?php echo htmlspecialchars(strtoupper($cf['fileRole'])); ?>] <?php echo htmlspecialchars($cf['fileName']); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <p class="note">No synced PDFs for this course yet. Run the Chrome extension on elearning.utm.my or attach a file in <a href="request_hint.php?task_id=<?php echo $taskId; ?>">AI Hint</a>.</p>
            <?php endif; ?>

            <?php if (!empty($chatMessages)): ?>
                <div class="conversation-stream" style="margin-bottom:16px;">
                    <?php foreach ($chatMessages as $msg): ?>
                        <?php $isStudent = ($msg['sender'] === 'student' || $msg['sender'] === 'user'); ?>
                        <div class="chat-bubble <?php echo $isStudent ? 'user' : 'ai'; ?>">
                            <div class="sender-name"><?php echo $isStudent ? 'You' : 'StartSmart AI'; ?></div>
                            <?php
                            $lines = preg_split('/\r?\n/', $msg['content']);
                            foreach ($lines as $line):
                                $trimLine = trim($line);
                                if ($trimLine === '') continue;
                                if (!$isStudent && preg_match('/^(?:STEP:\s*|\d+[\.\)]\s*|\-\s+|\•\s+)(.+)$/i', $trimLine, $sm)):
                                    $cleanStep = trim($sm[1]);
                            ?>
                                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; padding:6px 0; border-bottom:1px dashed var(--border);">
                                        <span><?php echo htmlspecialchars($cleanStep); ?></span>
                                        <form action="task.php?id=<?php echo $taskId; ?>" method="POST" style="margin:0; flex-shrink:0;">
                                            <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                                            <input type="hidden" name="step_text" value="<?php echo htmlspecialchars($cleanStep); ?>">
                                            <button type="submit" name="add_step_to_checklist" class="btn-ghost btn-small">+ Add to Checklist</button>
                                        </form>
                                    </div>
                            <?php else: ?>
                                    <p style="margin:4px 0;"><?php echo htmlspecialchars($trimLine); ?></p>
                            <?php endif; endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form action="task.php?id=<?php echo $taskId; ?>" method="POST">
                <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                <label class="field">Discuss how to tackle this task with AI
                    <textarea name="ai_prompt" rows="2" placeholder="Ask about the guideline PDF, how to divide work with teammates, or which slide applies..."></textarea>
                </label>
                <div class="btn-row">
                    <button type="submit" name="ask_task_ai" class="btn btn-small">Ask AI Coach</button>
                    <a class="btn btn-ghost btn-small" href="request_hint.php?task_id=<?php echo $taskId; ?>">4-Way Hint &amp; Chat Upload</a>
                </div>
            </form>
        </section>

        <!-- Checklist & Focus Timer -->
        <section class="card">
            <div class="section-head">
                <h3>Checklist &amp; Focus Timer</h3>
                <a class="btn btn-small" href="checklist.php?task_id=<?php echo $taskId; ?>"><?php echo ($clSummary && $clSummary['total'] > 0) ? 'Manage Checklist' : 'Generate Checklist'; ?></a>
            </div>
            <?php if ($clSummary && $clSummary['total'] > 0): ?>
                <p class="note"><?php echo $clSummary['done']; ?> of <?php echo $clSummary['total']; ?> steps done (<?php echo $clSummary['percent']; ?>%)</p>
                <ol class="cl-view">
                    <?php foreach ($clItems as $ci): ?>
                        <li class="<?php echo $ci['isCompleted'] ? 'cl-done' : ''; ?>">
                            <span class="cl-text"><?php echo htmlspecialchars($ci['description']); ?></span>
                            <?php if ($ci['isCompleted']): ?><span class="cl-check">Done</span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php else: ?>
                <p class="note">Use "Analyze Guidelines &amp; Slides" above to extract steps, or generate a checklist.</p>
            <?php endif; ?>

            <hr style="border:none;border-top:1px solid var(--border);margin:18px 0;">
            <div class="section-head">
                <h3>Focus Timer (Grow Fruit on Subject &amp; Whole Tree)</h3>
                <span id="timerDisplay" style="font-family:var(--serif); font-size:2rem; font-weight:600; color:var(--forest);">02:00</span>
            </div>
            <div class="btn-row">
                <button type="button" class="btn-ghost btn-small" onclick="startTaskTimer(2)">2m Starter</button>
                <button type="button" class="btn-ghost btn-small" onclick="startTaskTimer(15)">15m Focus</button>
                <button type="button" class="btn-ghost btn-small" onclick="startTaskTimer(25)">25m Focus</button>
                <button type="button" class="btn-ghost btn-small" onclick="startTaskTimer(40)">40m Deep</button>
                <a id="wrapUpLink" class="btn btn-small" href="session_wrapup.php?task_id=<?php echo $taskId; ?>&duration=25">Complete &amp; Grow Fruit</a>
            </div>
        </section>

        <section class="card">
            <div class="section-head">
                <h3>Task Obstacle</h3>
                <a class="btn btn-ghost btn-small" href="obstacles.php?task_id=<?php echo $taskId; ?>"><?php echo $obstacle ? 'Update Obstacle' : 'Identify Obstacles'; ?></a>
            </div>
            <?php if ($obstacle): ?>
                <div class="callout" style="margin-bottom:0;">
                    <strong><?php echo htmlspecialchars($obstacle['obstacleType']); ?></strong>
                    <?php if (trim((string) $obstacle['description']) !== ''): ?>
                        <p style="margin-bottom:0;"><?php echo nl2br(htmlspecialchars($obstacle['description'])); ?></p>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p class="note" style="margin-bottom:0;">No obstacle recorded yet.</p>
            <?php endif; ?>
        </section>
    </main>

    <script>
        var timerInterval = null;
        var chosenMinutes = 25;
        function startTaskTimer(mins) {
            chosenMinutes = mins;
            var secs = mins * 60;
            var disp = document.getElementById('timerDisplay');
            var wrapLink = document.getElementById('wrapUpLink');
            wrapLink.href = 'session_wrapup.php?task_id=<?php echo $taskId; ?>&duration=' + mins;
            if (timerInterval) clearInterval(timerInterval);
            function render() {
                var m = String(Math.floor(secs / 60)).padStart(2, '0');
                var s = String(secs % 60).padStart(2, '0');
                disp.textContent = m + ':' + s;
            }
            render();
            timerInterval = setInterval(function () {
                secs--;
                if (secs <= 0) {
                    clearInterval(timerInterval);
                    disp.textContent = '00:00';
                    window.location.href = wrapLink.href;
                    return;
                }
                render();
            }, 1000);
        }
    </script>
</body>
</html>
