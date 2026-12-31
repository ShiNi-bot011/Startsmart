<?php
session_start();
include '../config/database.php';
include '../config/ai_obstacles_hints.php';
include '../config/task_context_helper.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$taskId = (int) ($_GET['task_id'] ?? $_POST['task_id'] ?? 0);

$taskResult = mysqli_query(
    $conn,
    "SELECT t.*, s.subjectName, s.subjectCode
     FROM academic_tasks t
     INNER JOIN subjects s ON t.subjectId = s.subjectId
     WHERE t.taskId = $taskId AND t.studentId = $studentId"
);
$task = mysqli_fetch_assoc($taskResult);

if (!$task) {
    die('Task not found.');
}

$obstacleResult = mysqli_query(
    $conn,
    "SELECT * FROM task_obstacles WHERE taskId = $taskId ORDER BY obstacleId DESC LIMIT 1"
);
$obstacle = $obstacleResult ? mysqli_fetch_assoc($obstacleResult) : null;

$error = '';
$generatedHint = null;
$lastContext = '';
$hintLevel = 1;

$ctx = us005_us009_detectAcademicContext($task);
$quickPrompts = [
    "What is the single easiest 5-minute action I should take right now?",
    "How do I break this down into 3 tiny steps?",
    "I'm feeling stuck and overwhelmed. Where should I start?",
];
if ($ctx['profile'] === 'coding_tech') {
    $quickPrompts = [
        "What is the single easiest 5-minute action I should code first?",
        "How do I isolate and debug this step without getting overwhelmed?",
        "Which file or function should I start editing first?",
    ];
} elseif ($ctx['profile'] === 'exam_quiz') {
    $quickPrompts = [
        "What are the top 3 high-yield concepts I should review first?",
        "How should I test myself in the next 15 minutes?",
        "I have limited time—how do I prioritize this revision?",
    ];
} elseif ($ctx['profile'] === 'writing_report') {
    $quickPrompts = [
        "What section outline should I write first to get momentum?",
        "Give me a simple 3-part structure for this section.",
        "How do I get past writer's block for this part?",
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['auto']) && $_GET['auto'] === '1') {
    $generatedHint = us009_generateContextAwareHint($task, $obstacle, "Give me the fastest 2-minute starter hint to get unstuck.", 1);
    $subjectLabel = trim(($task['subjectCode'] ? $task['subjectCode'] . ' - ' : '') . $task['subjectName']);
    us009_logAiInteraction(
        $conn,
        $taskId,
        $subjectLabel,
        "[Instant Auto-Hint] Starter Action",
        $generatedHint['text']
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $context = trim($_POST['context'] ?? '');
    $hintLevel = (int) ($_POST['hint_level'] ?? 1);
    if ($hintLevel < 1 || $hintLevel > 2) {
        $hintLevel = 1;
    }

    $uploaded = tc_parseUploadedContext($_FILES, $_POST);
    if ($uploaded['error'] !== '') {
        $error = $uploaded['error'];
    } elseif (strlen($context) > 3000) {
        $error = 'Please keep your question under 3,000 characters.';
    } else {
        $lastContext = $context;
        $recordContext = $context;
        if ($uploaded['pdfName'] !== '') {
            $recordContext .= " [File: {$uploaded['pdfName']}]";
        }
        if ($uploaded['chatText'] !== '') {
            $recordContext .= " [Group Chat Included]";
        }
        $safeContext = mysqli_real_escape_string($conn, trim($recordContext));
        $sql = "INSERT INTO task_hint_requests (studentId, taskId, requestContext)
                VALUES ($studentId, $taskId, '$safeContext')";

        if (mysqli_query($conn, $sql)) {
            $generatedHint = us009_generateContextAwareHint(
                $task,
                $obstacle,
                $context,
                $hintLevel,
                $uploaded['pdfBytes'],
                $uploaded['docText'],
                $uploaded['chatText']
            );

            $subjectLabel = trim(($task['subjectCode'] ? $task['subjectCode'] . ' - ' : '') . $task['subjectName']);
            us009_logAiInteraction(
                $conn,
                $taskId,
                $subjectLabel,
                "[Level {$hintLevel} Hint Request] " . ($recordContext !== '' ? $recordContext : 'General step guidance'),
                $generatedHint['text']
            );
        } else {
            $error = 'Could not record your hint request.';
        }
    }
}

$subjectDisplay = trim(($task['subjectCode'] ? $task['subjectCode'] . ' - ' : '') . $task['subjectName']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Request Hint - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
    <style>
        .quick-tap-hints { display: flex; flex-direction: column; gap: 10px; margin: 16px 0 20px; }
        .quick-hint-btn {
            background: #fffefb;
            border: 1.5px solid var(--border);
            color: var(--forest);
            border-radius: 14px;
            padding: 12px 18px;
            text-align: left;
            font-size: 0.94rem;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.2s, border-color 0.2s;
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
        }
        .quick-hint-btn:hover { background: var(--sage-wash); border-color: var(--forest); }
        .hint-output-box {
            background: var(--sage-wash);
            border: 1px solid var(--sage);
            border-radius: 18px;
            padding: 22px;
            margin: 20px 0;
        }
        .hint-badge {
            background: var(--forest);
            color: var(--bone);
            font-weight: 600;
            font-size: 0.72rem;
            letter-spacing: 0.08em;
            padding: 4px 12px;
            border-radius: 999px;
            text-transform: uppercase;
        }
        .dropzone {
            border: 2px dashed var(--sage);
            background: var(--sage-wash);
            border-radius: 16px;
            padding: 18px;
            text-align: center;
            cursor: pointer;
            margin-bottom: 14px;
            transition: border-color 0.2s, background 0.2s;
        }
        .dropzone.dragover { border-color: var(--forest); background: var(--sage-soft); }
        .input-modes-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 12px; }
        @media (max-width: 720px) { .input-modes-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <header class="navbar">
        <a class="brand" href="home.php">StartSmart</a>
        <nav>
            <a href="home.php">Home</a>
            <a href="calendar.php">Calendar</a>
            <a href="create_task.php">New Task</a>
            <a href="task_history.php">Task History</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <section class="card">
            <h2>AI Task Coach &amp; Hint</h2>
            <div class="callout">
                <strong>Subject:</strong> <?php echo htmlspecialchars($subjectDisplay); ?><br>
                <strong>Task:</strong> <?php echo htmlspecialchars($task['title']); ?>
                <span class="badge"><?php echo htmlspecialchars($task['taskType']); ?></span><br>
                <strong>Identified Obstacle:</strong>
                <?php if ($obstacle): ?>
                    <span style="color:var(--forest); font-weight:600;"><?php echo htmlspecialchars($obstacle['obstacleType']); ?></span>
                    <small>(<a href="obstacles.php?task_id=<?php echo $taskId; ?>">change blocker</a>)</small>
                <?php else: ?>
                    <em>None selected yet</em> (<a href="obstacles.php?task_id=<?php echo $taskId; ?>">1-tap identify obstacle</a>)
                <?php endif; ?>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if ($generatedHint !== null): ?>
                <div class="hint-output-box">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                        <span class="hint-badge">Level <?php echo $hintLevel; ?> AI Step Guidance</span>
                        <small class="note"><?php echo htmlspecialchars($generatedHint['source']); ?></small>
                    </div>
                    <div style="font-size:1rem; line-height:1.65; color:var(--text);">
                        <?php echo nl2br(htmlspecialchars($generatedHint['text'])); ?>
                    </div>
                </div>
            <?php endif; ?>

            <p style="margin-top:20px; font-weight:600; color:var(--forest);">
                Zero Effort: Tap any question below for an instant hint:
            </p>

            <div class="quick-tap-hints">
                <?php foreach ($quickPrompts as $qp): ?>
                    <form action="request_hint.php?task_id=<?php echo $taskId; ?>" method="POST">
                        <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                        <input type="hidden" name="context" value="<?php echo htmlspecialchars($qp); ?>">
                        <input type="hidden" name="hint_level" value="1">
                        <button type="submit" class="quick-hint-btn">
                            <span><?php echo htmlspecialchars($qp); ?></span>
                            <span style="font-weight:700;">Ask AI →</span>
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>

            <!-- 4 Forms of Input for Complex / Group Homework -->
            <details open style="margin-top:18px; border-top:1px solid var(--border); padding-top:16px;">
                <summary style="cursor:pointer; color:var(--forest); font-weight:600; margin-bottom:12px;">
                    4-Way Context Input (Manual Typing, Voice Dump, PDF / Excel, Group Chat History)
                </summary>
                <form action="request_hint.php?task_id=<?php echo $taskId; ?>" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <input type="hidden" name="hint_level" value="<?php echo ($generatedHint !== null && $hintLevel === 1) ? 2 : 1; ?>">

                    <label class="field">1 &amp; 2. Question / Voice Dump <small>(type or speak what your team is stuck on)</small>
                        <textarea name="context" id="hintContextBox" rows="3" placeholder="e.g. Our group needs to split the CI deliverables, or explain how to start Task 2..."><?php echo htmlspecialchars($lastContext); ?></textarea>
                    </label>
                    <div class="btn-row" style="margin-bottom:18px;">
                        <button type="button" class="btn-ghost btn-small" id="hintVoiceStart">Start speaking</button>
                        <button type="button" class="btn-ghost btn-small" id="hintVoiceStop" disabled>Stop</button>
                        <span class="note" id="hintVoiceStatus"></span>
                    </div>

                    <div class="input-modes-grid">
                        <div>
                            <label class="field">3. Assignment / CI File <small>(.pdf, .xlsx, .csv)</small></label>
                            <div class="dropzone" id="hintDropZone">
                                <strong style="color:var(--forest); display:block;">Drag &amp; drop PDF or Excel here</strong>
                                <span class="note" id="hintDocLabel">or click to browse</span>
                                <input type="file" id="hintDocInput" name="context_doc" accept=".pdf,.xlsx,.csv,.txt" style="display:none;">
                            </div>
                        </div>

                        <div>
                            <label class="field">4. Group Chat History <small>(upload .txt or paste WhatsApp/Telegram)</small>
                                <input type="file" name="chat_history_file" accept=".txt" style="margin-bottom:8px;">
                                <textarea name="chat_history_text" rows="2" placeholder="Paste your group chat messages so AI coordinates with what teammates already said..."></textarea>
                            </label>
                        </div>
                    </div>

                    <div class="btn-row">
                        <button type="submit" class="btn">Get Context-Aware AI Hint</button>
                    </div>
                </form>
            </details>

            <div class="btn-row" style="margin-top: 24px;">
                <?php if ($generatedHint !== null && $hintLevel === 1): ?>
                    <form action="request_hint.php?task_id=<?php echo $taskId; ?>" method="POST" style="display:inline;">
                        <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                        <input type="hidden" name="context" value="<?php echo htmlspecialchars($lastContext ?: 'Provide a deeper breakdown'); ?>">
                        <input type="hidden" name="hint_level" value="2">
                        <button type="submit" class="btn btn-ghost">Get Deeper Tactical Hint (Level 2)</button>
                    </form>
                <?php endif; ?>
                <a class="btn" href="task.php?id=<?php echo $taskId; ?>">Back to Task</a>
                <a class="btn btn-ghost" href="session_wrapup.php?task_id=<?php echo $taskId; ?>">Start Focus Session</a>
            </div>
        </section>
    </main>

    <script>
        (function () {
            var zone = document.getElementById('hintDropZone');
            var input = document.getElementById('hintDocInput');
            var label = document.getElementById('hintDocLabel');
            if (zone && input) {
                zone.addEventListener('click', function () { input.click(); });
                input.addEventListener('change', function () {
                    if (input.files && input.files[0]) label.textContent = 'Selected: ' + input.files[0].name;
                });
                zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('dragover'); });
                zone.addEventListener('dragleave', function () { zone.classList.remove('dragover'); });
                zone.addEventListener('drop', function (e) {
                    e.preventDefault();
                    zone.classList.remove('dragover');
                    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                        input.files = e.dataTransfer.files;
                        label.textContent = 'Selected: ' + e.dataTransfer.files[0].name;
                    }
                });
            }

            var startBtn = document.getElementById('hintVoiceStart');
            var stopBtn = document.getElementById('hintVoiceStop');
            var statusEl = document.getElementById('hintVoiceStatus');
            var box = document.getElementById('hintContextBox');
            var Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
            if (!Recognition) {
                startBtn.disabled = true;
                statusEl.textContent = 'Voice input unavailable in this browser.';
                return;
            }
            var rec = new Recognition();
            rec.continuous = true;
            rec.interimResults = true;
            rec.onstart = function () { startBtn.disabled = true; stopBtn.disabled = false; statusEl.textContent = 'Listening…'; };
            rec.onresult = function (e) {
                for (var i = e.resultIndex; i < e.results.length; i++) {
                    if (e.results[i].isFinal) {
                        var t = e.results[i][0].transcript.trim();
                        if (t) box.value = (box.value.trim() ? box.value.trim() + ' ' : '') + t;
                    }
                }
            };
            rec.onend = function () { startBtn.disabled = false; stopBtn.disabled = true; statusEl.textContent = 'Stopped.'; };
            startBtn.addEventListener('click', function () { rec.start(); });
            stopBtn.addEventListener('click', function () { rec.stop(); });
        }());
    </script>
</body>
</html>
