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

$latestObstacleRes = mysqli_query(
    $conn,
    "SELECT * FROM task_obstacles WHERE taskId = $taskId ORDER BY obstacleId DESC LIMIT 1"
);
$latestObstacle = $latestObstacleRes ? mysqli_fetch_assoc($latestObstacleRes) : null;

$promptSet = us005_getSubjectAwareObstaclePromptSet($task);
$allowedCategories = array_merge($promptSet['categories'], ['Custom / Other']);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category       = trim($_POST['category'] ?? '');
    $customCategory = trim($_POST['custom_category'] ?? '');
    $answer2        = trim($_POST['answer2'] ?? '');
    $answer3        = trim($_POST['answer3'] ?? '');
    $details        = trim($_POST['details'] ?? '');
    $confirmed      = 1;

    $uploaded = tc_parseUploadedContext($_FILES, $_POST);
    if ($uploaded['error'] !== '') {
        $error = $uploaded['error'];
    }

    if ($error === '') {
        if (isset($_POST['instant_obstacle'])) {
            $category = trim($_POST['instant_obstacle']);
        } elseif (isset($_POST['not_sure'])) {
            $category = 'Unclear where to start';
            $answer2 = 'I am unsure which file or section to touch first.';
            if ($details === '') {
                $details = 'Feeling overwhelmed and unsure where to begin.';
            }
        } elseif (isset($_POST['skip'])) {
            $category = $promptSet['categories'][0] ?? 'Unclear where to start';
        } else {
            if (!in_array($category, $allowedCategories, true)) {
                $error = 'Please choose an obstacle option from the list.';
            } elseif ($category === 'Custom / Other') {
                if ($customCategory === '') {
                    $error = 'Please enter your custom obstacle label.';
                } elseif (strlen($customCategory) > 100) {
                    $error = 'Custom obstacle must be 100 characters or fewer.';
                } else {
                    $category = $customCategory;
                }
            }
        }
    }

    if ($error === '') {
        $contextNotes = [];
        if ($details !== '') {
            $contextNotes[] = $details;
        }
        if ($uploaded['pdfName'] !== '') {
            $contextNotes[] = "[Attached Document: {$uploaded['pdfName']}]";
        }
        if ($uploaded['docText'] !== '') {
            $contextNotes[] = "[Document Extract]\n" . substr($uploaded['docText'], 0, 1200);
        }
        if ($uploaded['chatText'] !== '') {
            $contextNotes[] = "[Group Chat History]\n" . substr($uploaded['chatText'], 0, 1500);
        }
        $combinedDetails = implode("\n\n", $contextNotes);

        $safeCategory = mysqli_real_escape_string($conn, $category);
        $safeAnswer2  = mysqli_real_escape_string($conn, $answer2);
        $safeAnswer3  = mysqli_real_escape_string($conn, $answer3);
        $safeDetails  = mysqli_real_escape_string($conn, $combinedDetails);
        $subjectId    = (int) $task['subjectId'];

        $sql = "INSERT INTO task_obstacles
                (subjectId, taskId, obstacleType, description, answer1, answer2, answer3, isConfirmed)
                VALUES ($subjectId, $taskId, '$safeCategory', '$safeDetails', '$safeCategory', '$safeAnswer2', '$safeAnswer3', $confirmed)";

        if (mysqli_query($conn, $sql)) {
            $subjectLabel = trim(($task['subjectCode'] ? $task['subjectCode'] . ' - ' : '') . $task['subjectName']);
            us009_logAiInteraction(
                $conn,
                $taskId,
                $subjectLabel,
                "[Obstacle Identified] Blocker: {$category}" . ($combinedDetails !== '' ? "\n{$combinedDetails}" : ''),
                "Noted your blocker: \"{$category}\". Let's tackle it with a gentle starting hint."
            );

            if (isset($_POST['go_hint'])) {
                header("Location: request_hint.php?task_id=$taskId&auto=1");
            } else {
                header("Location: task.php?id=$taskId");
            }
            exit;
        } else {
            $error = 'Could not save your answer.';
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
    <title>Identify Obstacle - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
    <style>
        .quick-tap-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
            margin: 16px 0 24px;
        }
        .quick-tap-card {
            background: #fffefb;
            border: 1.5px solid var(--border);
            border-radius: 16px;
            padding: 16px;
            text-align: left;
            cursor: pointer;
            transition: background 0.2s, border-color 0.2s;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 80px;
            color: var(--text);
        }
        .quick-tap-card:hover {
            border-color: var(--forest);
            background: var(--sage-wash);
        }
        .quick-tap-card.selected {
            border-color: var(--forest);
            background: var(--sage-soft);
        }
        .quick-tap-card strong { font-size: 0.96rem; color: var(--forest); display: block; margin-bottom: 4px; }
        .quick-tap-card small { color: var(--muted); font-size: 0.78rem; font-weight: 400; }
        .instant-strip {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 20px;
            padding: 14px 18px;
            background: var(--sage-wash);
            border: 1px solid var(--sage-soft);
            border-radius: 16px;
            align-items: center;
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
            <h2>What's stopping you right now?</h2>
            <div class="callout">
                <strong>Subject:</strong> <?php echo htmlspecialchars($subjectDisplay); ?><br>
                <strong>Task:</strong> <?php echo htmlspecialchars($task['title']); ?>
                <span class="badge"><?php echo htmlspecialchars($task['taskType']); ?></span><br>
                <small class="note">Context: <?php echo htmlspecialchars($promptSet['contextLabel']); ?></small>
            </div>

            <div class="instant-strip">
                <span style="font-size:0.85rem; font-weight:600; color:var(--forest);">Quick 1-Tap:</span>
                <form action="obstacles.php?task_id=<?php echo $taskId; ?>" method="POST" style="display:inline;">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <button type="submit" name="not_sure" value="1" class="btn-ghost btn-small">I'm Not Sure Where to Begin</button>
                </form>
                <form action="obstacles.php?task_id=<?php echo $taskId; ?>" method="POST" style="display:inline;">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <button type="submit" name="instant_obstacle" value="Feeling Overwhelmed" class="btn-ghost btn-small">Too Overwhelmed</button>
                </form>
                <form action="obstacles.php?task_id=<?php echo $taskId; ?>" method="POST" style="display:inline;">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <button type="submit" name="skip" value="1" class="btn-ghost btn-small">Skip for now</button>
                </form>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <p class="note"><strong>Pick your main obstacle with one tap:</strong></p>

            <form action="obstacles.php?task_id=<?php echo $taskId; ?>" method="POST" enctype="multipart/form-data" id="obstacleForm">
                <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                <input type="hidden" name="category" id="selectedCategory" value="<?php echo htmlspecialchars($latestObstacle['obstacleType'] ?? $promptSet['categories'][0]); ?>">

                <div class="quick-tap-grid">
                    <?php
                    foreach ($promptSet['categories'] as $idx => $opt):
                        $isSelected = ($latestObstacle && $latestObstacle['obstacleType'] === $opt) || ($idx === 0 && !$latestObstacle);
                    ?>
                        <button type="button" class="quick-tap-card <?php echo $isSelected ? 'selected' : ''; ?>" onclick="selectObstacle('<?php echo htmlspecialchars(addslashes($opt)); ?>', this)">
                            <strong><?php echo htmlspecialchars($opt); ?></strong>
                            <small>Tap to select</small>
                        </button>
                    <?php endforeach; ?>
                </div>

                <!-- 4 Forms of Input (Optional Context for Group & Solo Homework) -->
                <details style="margin-top: 14px; border-top: 1px solid var(--border); padding-top: 16px;">
                    <summary style="cursor:pointer; font-weight:600; color:var(--forest); margin-bottom:12px;">
                        Add context (Manual typing, Voice dump, PDF / Excel, or Group Chat History)
                    </summary>

                    <!-- 1 & 2: Manual Typing + Voice Dump -->
                    <label class="field">1 &amp; 2. Notes or Voice Dump <small>(type or speak naturally)</small>
                        <textarea name="details" id="obstacleDetails" rows="3" placeholder="Describe what you already tried, or tap Start speaking..."><?php echo htmlspecialchars($latestObstacle['description'] ?? ''); ?></textarea>
                    </label>
                    <div class="btn-row" style="margin-bottom:18px;">
                        <button type="button" class="btn-ghost btn-small" id="obsVoiceStart">Start speaking</button>
                        <button type="button" class="btn-ghost btn-small" id="obsVoiceStop" disabled>Stop</button>
                        <span class="note" id="obsVoiceStatus"></span>
                    </div>

                    <div class="input-modes-grid">
                        <!-- 3: Drag & Drop PDF or Excel -->
                        <div>
                            <label class="field">3. Assignment / CI File <small>(.pdf, .xlsx, .csv)</small></label>
                            <div class="dropzone" id="obsDropZone">
                                <strong style="color:var(--forest); display:block;">Drag &amp; drop PDF or Excel here</strong>
                                <span class="note" id="obsDocLabel">or click to browse</span>
                                <input type="file" id="obsDocInput" name="context_doc" accept=".pdf,.xlsx,.csv,.txt" style="display:none;">
                            </div>
                        </div>

                        <!-- 4: Group Chat History -->
                        <div>
                            <label class="field">4. Group Chat History <small>(upload .txt or paste WhatsApp/Telegram)</small>
                                <input type="file" name="chat_history_file" accept=".txt" style="margin-bottom:8px;">
                                <textarea name="chat_history_text" rows="2" placeholder="Paste teammate discussion so AI understands who is doing what..."></textarea>
                            </label>
                        </div>
                    </div>

                    <label class="field">Custom obstacle label <small>(optional)</small>
                        <input type="text" name="custom_category" maxlength="100" placeholder="e.g. Waiting on teammate's API endpoint">
                    </label>
                </details>

                <div class="btn-row" style="margin-top: 24px;">
                    <button type="submit" class="btn">Confirm Obstacle &amp; View Task</button>
                    <button type="submit" name="go_hint" value="1" class="btn btn-ghost">Confirm &amp; Get AI Hint</button>
                    <a class="btn btn-ghost" href="task.php?id=<?php echo $taskId; ?>">Cancel</a>
                </div>
            </form>
        </section>
    </main>

    <script>
        function selectObstacle(cat, btn) {
            document.getElementById('selectedCategory').value = cat;
            document.querySelectorAll('.quick-tap-card').forEach(function (el) {
                el.classList.remove('selected');
            });
            btn.classList.add('selected');
        }

        (function () {
            // Drag & Drop PDF/Excel
            var zone = document.getElementById('obsDropZone');
            var input = document.getElementById('obsDocInput');
            var label = document.getElementById('obsDocLabel');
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

            // Voice Dump
            var startBtn = document.getElementById('obsVoiceStart');
            var stopBtn = document.getElementById('obsVoiceStop');
            var statusEl = document.getElementById('obsVoiceStatus');
            var box = document.getElementById('obstacleDetails');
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
