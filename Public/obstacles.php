<?php
session_start();
include '../config/database.php';
include '../config/ai_obstacles_hints.php';
include '../config/us005_obstacle_options_ai.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$taskId = (int) ($_GET['task_id'] ?? $_POST['task_id'] ?? 0);

// Join academic_tasks with subjects so obstacle prompts adapt to the subject & task type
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

// Fetch latest saved obstacle (if student is updating an existing blocker over time)
$latestObstacleRes = mysqli_query(
    $conn,
    "SELECT * FROM task_obstacles WHERE taskId = $taskId ORDER BY obstacleId DESC LIMIT 1"
);
$latestObstacle = $latestObstacleRes ? mysqli_fetch_assoc($latestObstacleRes) : null;

$promptSet = us005_getAiObstaclePromptSet($task);
$allowedCategories = array_merge($promptSet['categories'], ['Custom / Other']);
$allowedSecondary = $promptSet['secondaryOptions'];

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category        = trim($_POST['category'] ?? '');
    $customCategory  = trim($_POST['custom_category'] ?? '');
    $answer2         = trim($_POST['answer2'] ?? '');
    $answer3         = trim($_POST['answer3'] ?? '');
    $details         = trim($_POST['details'] ?? '');
    $confirmed       = 1;

    // Zero-friction instant actions
    if (isset($_POST['instant_obstacle'])) {
        $category = trim($_POST['instant_obstacle']);
        $answer2 = '';
        $answer3 = '';
        $details = '';
    } elseif (isset($_POST['not_sure'])) {
        // Alternative flow A1: "not sure" -> picks the default starter blocker
        $category = 'Unclear where to start';
        $answer2 = 'I am unsure which file or section to touch first.';
        $details = 'Feeling overwhelmed and unsure where to begin.';
    } elseif (isset($_POST['skip'])) {
        // Alternative flow A2: Skip -> 1-tap zero-effort
        $category  = $promptSet['categories'][0] ?? 'Unclear where to start';
        $answer2   = '';
        $answer3   = '';
        $details   = '';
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

    if ($error === '') {
        $safeCategory = mysqli_real_escape_string($conn, $category);
        $safeAnswer2  = mysqli_real_escape_string($conn, $answer2);
        $safeAnswer3  = mysqli_real_escape_string($conn, $answer3);
        $safeDetails  = mysqli_real_escape_string($conn, $details);
        $subjectId    = (int) $task['subjectId'];

        $sql = "INSERT INTO task_obstacles
                (subjectId, taskId, obstacleType, description, answer1, answer2, answer3, isConfirmed)
                VALUES ($subjectId, $taskId, '$safeCategory', '$safeDetails', '$safeCategory', '$safeAnswer2', '$safeAnswer3', $confirmed)";

        if (mysqli_query($conn, $sql)) {
            // Also log to AI conversation for US016 history
            $subjectLabel = trim(($task['subjectCode'] ? $task['subjectCode'] . ' - ' : '') . $task['subjectName']);
            us009_logAiInteraction(
                $conn,
                $taskId,
                $subjectLabel,
                "[Obstacle Identified] Blocker: {$category}" . ($details !== '' ? " - Details: {$details}" : ''),
                "Noted your blocker: \"{$category}\". Let's tackle it with a gentle starting hint."
            );

            // Redirect smoothly to task or directly to instant hint
            if (isset($_POST['go_hint'])) {
                header("Location: request_hint.php?task_id=$taskId");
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
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        .quick-tap-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 12px;
            margin: 16px 0 24px;
        }
        .quick-tap-card {
            background: #fff;
            border: 2px solid var(--border);
            border-radius: 12px;
            padding: 16px;
            text-align: left;
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 85px;
        }
        .quick-tap-card:hover {
            border-color: var(--primary);
            background: #f5f3ff;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(91, 79, 233, 0.12);
        }
        .quick-tap-card strong {
            font-size: 1rem;
            color: var(--text);
            display: block;
            margin-bottom: 4px;
        }
        .quick-tap-card small {
            color: var(--muted);
            font-size: 0.8rem;
        }
        .instant-strip {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 20px;
            padding: 12px 16px;
            background: #eff6ff;
            border-radius: 12px;
            align-items: center;
        }
        .pill-button {
            background: #fff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
            font-weight: 600;
            padding: 8px 14px;
            border-radius: 999px;
            font-size: 0.88rem;
            cursor: pointer;
            transition: all 0.15s;
        }
        .pill-button:hover {
            background: #2563eb;
            color: #fff;
            border-color: #2563eb;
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
            <h2>🧩 What's stopping you right now?</h2>
            <div class="callout">
                <strong>Subject:</strong> <?php echo htmlspecialchars($subjectDisplay); ?><br>
                <strong>Task:</strong> <?php echo htmlspecialchars($task['title']); ?>
                <span class="badge"><?php echo htmlspecialchars($task['taskType']); ?></span><br>
                <small>Context: <?php echo htmlspecialchars($promptSet['contextLabel']); ?></small>
            </div>

            <!-- Least Resistance: Instant 1-Tap Options -->
            <div class="instant-strip">
                <span style="font-size:0.9rem; font-weight:700; color:#1e40af;">⚡ Quick 1-Tap:</span>
                <form action="obstacles.php?task_id=<?php echo $taskId; ?>" method="POST" style="display:inline;">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <button type="submit" name="not_sure" value="1" class="pill-button">🤷 "I'm Not Sure Where to Begin"</button>
                </form>
                <form action="obstacles.php?task_id=<?php echo $taskId; ?>" method="POST" style="display:inline;">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <button type="submit" name="instant_obstacle" value="Feeling Overwhelmed" class="pill-button">🌊 "Too Overwhelmed"</button>
                </form>
                <form action="obstacles.php?task_id=<?php echo $taskId; ?>" method="POST" style="display:inline;">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <button type="submit" name="skip" value="1" class="pill-button" style="background:#f3f4f6; color:#4b5563; border-color:#d1d5db;">⏩ Skip for now</button>
                </form>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <p style="color:var(--muted); margin-bottom:8px;"><strong>Or pick your main obstacle with one tap:</strong></p>

            <form action="obstacles.php?task_id=<?php echo $taskId; ?>" method="POST" id="obstacleForm">
                <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                <input type="hidden" name="category" id="selectedCategory" value="<?php echo htmlspecialchars($latestObstacle['obstacleType'] ?? $promptSet['categories'][0]); ?>">

                <div class="quick-tap-grid">
                    <?php 
                    $emojis = ['🐛', '📚', '🧩', '⏳', '🤯', '📝'];
                    foreach ($promptSet['categories'] as $idx => $opt): 
                        $emo = $emojis[$idx % count($emojis)];
                        $isSelected = ($latestObstacle && $latestObstacle['obstacleType'] === $opt) || ($idx === 0 && !$latestObstacle);
                    ?>
                        <button type="button" class="quick-tap-card" onclick="selectObstacle('<?php echo htmlspecialchars(addslashes($opt)); ?>', this)" style="<?php echo $isSelected ? 'border-color:var(--primary); background:#f5f3ff;' : ''; ?>">
                            <strong><?php echo $emo; ?> <?php echo htmlspecialchars($opt); ?></strong>
                            <small>Tap to choose this obstacle</small>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div class="accordion" style="margin-top: 14px; border-top: 1px solid var(--border); padding-top: 16px;">
                    <details>
                        <summary style="cursor:pointer; font-weight:600; color:var(--primary); margin-bottom:12px;">
                            ➕ Need to add details or custom obstacle? <small>(optional — click to expand)</small>
                        </summary>
                        <label class="field">Custom obstacle label <small>(if not in list above)</small>
                            <input type="text" name="custom_category" id="customInput" maxlength="100" placeholder="e.g. Git merge conflict or clashing lab report">
                        </label>
                        <label class="field">Quick notes <small>(optional)</small>
                            <textarea name="details" rows="2" placeholder="Optional details..."><?php echo htmlspecialchars($latestObstacle['description'] ?? ''); ?></textarea>
                        </label>
                    </details>
                </div>

                <div class="btn-row" style="margin-top: 24px;">
                    <button type="submit" class="btn">Confirm Obstacle &amp; View Task</button>
                    <button type="submit" name="go_hint" value="1" class="btn btn-ghost" style="border-color:var(--primary); color:var(--primary);">Confirm &amp; Get AI Hint 💡</button>
                    <a class="btn btn-ghost" href="task.php?id=<?php echo $taskId; ?>">Cancel</a>
                </div>
            </form>
        </section>
    </main>

    <script>
        function selectObstacle(cat, btn) {
            document.getElementById('selectedCategory').value = cat;
            document.querySelectorAll('.quick-tap-card').forEach(function(el) {
                el.style.borderColor = 'var(--border)';
                el.style.background = '#fff';
            });
            btn.style.borderColor = 'var(--primary)';
            btn.style.background = '#f5f3ff';
        }
    </script>
</body>
</html>
