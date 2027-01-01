<?php
session_start();
include '../config/database.php';
include '../config/ai_obstacles_hints.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$taskId = (int) ($_GET['task_id'] ?? $_POST['task_id'] ?? 0);

// Fetch task joined with subject details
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

// Fetch latest obstacle from US005 so hints directly address the student's blocker
$obstacleResult = mysqli_query(
    $conn,
    "SELECT * FROM task_obstacles WHERE taskId = $taskId ORDER BY obstacleId DESC LIMIT 1"
);
$obstacle = $obstacleResult ? mysqli_fetch_assoc($obstacleResult) : null;

$error = '';
$generatedHint = null;
$lastContext = '';
$hintLevel = 1;

// Predefined 1-tap zero-typing prompt suggestions based on academic profile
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

// Auto-generate hint on first visit if user hasn't asked yet (zero-effort instant help)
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

    if (strlen($context) > 2000) {
        $error = 'Please keep your question under 2,000 characters.';
    } else {
        $lastContext = $context;
        $safeContext = mysqli_real_escape_string($conn, $context);
        $sql = "INSERT INTO task_hint_requests (studentId, taskId, requestContext)
                VALUES ($studentId, $taskId, '$safeContext')";

        if (mysqli_query($conn, $sql)) {
            $generatedHint = us009_generateContextAwareHint($task, $obstacle, $context, $hintLevel);

            $subjectLabel = trim(($task['subjectCode'] ? $task['subjectCode'] . ' - ' : '') . $task['subjectName']);
            us009_logAiInteraction(
                $conn,
                $taskId,
                $subjectLabel,
                "[Level {$hintLevel} Hint Request] " . ($context !== '' ? $context : 'General step guidance'),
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
    <style>
        .quick-tap-hints {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin: 16px 0 20px;
        }
        .quick-hint-btn {
            background: #fff;
            border: 1.5px solid #dbeafe;
            color: #1e40af;
            border-radius: 10px;
            padding: 12px 16px;
            text-align: left;
            font-size: 0.95rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.15s ease;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .quick-hint-btn:hover {
            background: #eff6ff;
            border-color: #3b82f6;
            transform: translateX(4px);
        }
        .hint-output-box {
            background: #f0fdf4;
            border: 1.5px solid #86efac;
            border-radius: 12px;
            padding: 20px;
            margin: 20px 0;
            box-shadow: 0 4px 14px rgba(22, 163, 74, 0.08);
        }
        .hint-badge {
            background: #dcfce7;
            color: #15803d;
            font-weight: 700;
            font-size: 0.8rem;
            padding: 4px 10px;
            border-radius: 999px;
            text-transform: uppercase;
        }
    </style>
</head>
<body>
    <header class="navbar">
        <a class="brand" href="home.php">🚀 StartSmart</a>
        <nav>
            <a href="home.php">Home</a>
            <a href="create_task.php">New Task</a>
            <a href="task_history.php">Task History</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <section class="card">
            <h2>💡 AI Task Coach &amp; Hint</h2>
            <div class="callout">
                <strong>Subject:</strong> <?php echo htmlspecialchars($subjectDisplay); ?><br>
                <strong>Task:</strong> <?php echo htmlspecialchars($task['title']); ?>
                <span class="badge"><?php echo htmlspecialchars($task['taskType']); ?></span><br>
                <strong>Identified Obstacle:</strong>
                <?php if ($obstacle): ?>
                    <span style="color:var(--primary); font-weight:600;"><?php echo htmlspecialchars($obstacle['obstacleType']); ?></span>
                    <small>(<a href="obstacles.php?task_id=<?php echo $taskId; ?>">change blocker</a>)</small>
                <?php else: ?>
                    <em>None selected yet</em> (<a href="obstacles.php?task_id=<?php echo $taskId; ?>">1-tap identify obstacle</a>)
                <?php endif; ?>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <!-- Display Generated Hint -->
            <?php if ($generatedHint !== null): ?>
                <div class="hint-output-box">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                        <span class="hint-badge">✨ Level <?php echo $hintLevel; ?> AI Step Guidance</span>
                        <small style="color:var(--muted);"><?php echo htmlspecialchars($generatedHint['source']); ?></small>
                    </div>
                    <div style="font-size:1.02rem; line-height:1.6; color:#1e1b4b;">
                        <?php echo nl2br(htmlspecialchars($generatedHint['text'])); ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Least Resistance: 1-Tap Quick Questions -->
            <p style="margin-top:20px; font-weight:700; color:var(--text);">
                ⚡ Zero Effort: Tap any question below to get an instant AI hint:
            </p>

            <div class="quick-tap-hints">
                <?php foreach ($quickPrompts as $qp): ?>
                    <form action="request_hint.php?task_id=<?php echo $taskId; ?>" method="POST">
                        <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                        <input type="hidden" name="context" value="<?php echo htmlspecialchars($qp); ?>">
                        <input type="hidden" name="hint_level" value="1">
                        <button type="submit" class="quick-hint-btn" style="width:100%;">
                            <span>👉 <?php echo htmlspecialchars($qp); ?></span>
                            <span style="color:#2563eb; font-weight:700;">Ask AI →</span>
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>

            <!-- Optional Custom Typing Field (collapsed / secondary) -->
            <details style="margin-top:16px; border-top:1px solid var(--border); padding-top:14px;">
                <summary style="cursor:pointer; color:var(--primary); font-weight:600; margin-bottom:12px;">
                    ✍️ Have a specific custom question? <small>(click to type)</small>
                </summary>
                <form action="request_hint.php?task_id=<?php echo $taskId; ?>" method="POST">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <input type="hidden" name="hint_level" value="<?php echo ($generatedHint !== null && $hintLevel === 1) ? 2 : 1; ?>">

                    <label class="field">Your specific question
                        <textarea name="context" rows="2" placeholder="e.g. Which table should I query first?"><?php echo htmlspecialchars($lastContext); ?></textarea>
                    </label>

                    <div class="btn-row">
                        <button type="submit">Ask Custom Question</button>
                    </div>
                </form>
            </details>

            <div class="btn-row" style="margin-top: 24px;">
                <?php if ($generatedHint !== null && $hintLevel === 1): ?>
                    <form action="request_hint.php?task_id=<?php echo $taskId; ?>" method="POST" style="display:inline;">
                        <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                        <input type="hidden" name="context" value="<?php echo htmlspecialchars($lastContext ?: 'Provide a deeper breakdown'); ?>">
                        <input type="hidden" name="hint_level" value="2">
                        <button type="submit" class="btn btn-ghost" style="border-color:var(--primary); color:var(--primary);">
                            🔍 Get Deeper Tactical Hint (Level 2)
                        </button>
                    </form>
                <?php endif; ?>
                <a class="btn" href="task.php?id=<?php echo $taskId; ?>">Back to Task</a>
                <a class="btn btn-ghost" href="session_wrapup.php?task_id=<?php echo $taskId; ?>">Start Focus Session ⏱️</a>
            </div>
        </section>
    </main>
</body>
</html>
