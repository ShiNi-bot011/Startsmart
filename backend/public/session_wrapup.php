<?php
session_start();
include '../config/database.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$taskId = isset($_GET['task_id']) ? (int) $_GET['task_id'] : 0;
$sessionId = isset($_GET['session_id']) ? (int) $_GET['session_id'] : 0;
$duration = isset($_GET['duration']) ? (int) $_GET['duration'] : 25; // default 25 min

$message = '';
$error = '';
$sessionReady = true;
$showSummary = false;
$wrapUpSummary = null;

// Fetch task and subject details
$taskQuery = mysqli_query($conn, "SELECT t.*, s.subjectName, s.subjectId 
    FROM academic_tasks t 
    JOIN subjects s ON t.subjectId = s.subjectId 
    WHERE t.taskId = $taskId AND t.studentId = $studentId");
$task = mysqli_fetch_assoc($taskQuery);

if (!$task) {
    die('Task not found or access denied.');
}

// Check or create focus session record if not provided
if ($sessionId > 0) {
    $sessionQuery = mysqli_query($conn, "SELECT * FROM focus_sessions WHERE sessionId = $sessionId AND taskId = $taskId");
    $session = mysqli_fetch_assoc($sessionQuery);

    if (!$session) {
        $sessionReady = false;
        $error = 'This focus session could not be found for the selected task. Return to the task and start a new focus session.';
    }
} else {
    // Look for the latest focus session or create one
    $sessionQuery = mysqli_query($conn, "SELECT * FROM focus_sessions WHERE taskId = $taskId ORDER BY sessionId DESC LIMIT 1");
    $session = mysqli_fetch_assoc($sessionQuery);
    if (!$session) {
        $now = date('Y-m-d H:i:s');
        mysqli_query($conn, "INSERT INTO focus_sessions (taskId, startTime, endTime, duration) 
            VALUES ($taskId, '$now', '$now', $duration)");
        $sessionId = mysqli_insert_id($conn);
        $session = ['sessionId' => $sessionId, 'taskId' => $taskId, 'duration' => $duration];
        if (mysqli_query($conn, "INSERT INTO focus_sessions (taskId, startTime, endTime, duration) 
            VALUES ($taskId, '$now', '$now', $duration)")) {
            $sessionId = mysqli_insert_id($conn);
            $session = ['sessionId' => $sessionId, 'taskId' => $taskId, 'duration' => $duration];
        } else {
            $sessionReady = false;
            error_log('StartSmart wrap-up could not create focus session: ' . mysqli_error($conn));
            $error = 'Could not start a focus session for this task. Please return to the task and try again.';
        }
    } else {
        $sessionId = (int) $session['sessionId'];
        $duration = (int) $session['duration'] > 0 ? (int) $session['duration'] : $duration;
    }
}

// Handle Form Submission for Wrap-up
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_wrapup'])) {
if ($sessionReady && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_wrapup'])) {
    $reflection = trim($_POST['reflection'] ?? '');
    $stepStatus = $_POST['step_status'] ?? ''; // 'Done', 'Partly done', 'Parked'
    $sessionLength = (int) ($_POST['session_length'] ?? $duration);
    if ($sessionLength <= 0) $sessionLength = 25;

    // US013 Acceptance criteria: Wrap-up cannot be saved without choosing a step status
    if ($stepStatus === '' || !in_array($stepStatus, ['Done', 'Partly done', 'Parked'])) {
        $error = 'Please choose a step status (Done, Partly done, or Parked for later).';
    } else {
        // XP rule: Fixed rule (e.g. 20 XP for session completion + 10 XP if step is Done)
        // TC013_09: XP rule is fixed and independent of session length; stopped early still counts and never removes XP.
        $baseXp = 20;
        $bonusXp = ($stepStatus === 'Done') ? 10 : 0;
        $earnedXp = $baseXp + $bonusXp;

        $reflectionEsc = mysqli_real_escape_string($conn, $reflection);
        $stepStatusEsc = mysqli_real_escape_string($conn, $stepStatus);
        $fruitType = 'apple'; // default fruit

        // 1. Save or update session_wrapups
        // Exception flow E1: retryable if save fails
        $saveWrapupSql = "INSERT INTO session_wrapups (sessionId, reflection, stepStatus, xpEarned, sessionLengthMinutes, fruitType)
            VALUES ($sessionId, '$reflectionEsc', '$stepStatusEsc', $earnedXp, $sessionLength, '$fruitType')
            ON DUPLICATE KEY UPDATE 
                reflection = '$reflectionEsc', 
                stepStatus = '$stepStatusEsc', 
                xpEarned = $earnedXp, 
                sessionLengthMinutes = $sessionLength";

        $saved = false;
        try {
            $saved = mysqli_query($conn, $saveWrapupSql);
        } catch (mysqli_sql_exception $e) {
            // Fallback for base schema where extra columns might not yet be present
            $fallbackSql = "INSERT INTO session_wrapups (sessionId, reflection) 
                VALUES ($sessionId, '$reflectionEsc')
                ON DUPLICATE KEY UPDATE reflection = '$reflectionEsc'";
            $saved = mysqli_query($conn, $fallbackSql);
        $initialSaveError = null;
        try {
            $saved = mysqli_query($conn, $saveWrapupSql);
        } catch (mysqli_sql_exception $e) {
            $initialSaveError = $e;
            error_log('StartSmart wrap-up full save failed (' . $e->getCode() . '): ' . $e->getMessage());
        }

        if (!$saved && $initialSaveError instanceof mysqli_sql_exception && $initialSaveError->getCode() === 1054) {
            // Older databases may not yet have the US013 columns from migration 003.
            $fallbackSql = "INSERT INTO session_wrapups (sessionId, reflection)
                VALUES ($sessionId, '$reflectionEsc')
                ON DUPLICATE KEY UPDATE reflection = '$reflectionEsc'";
            try {
                $saved = mysqli_query($conn, $fallbackSql);
            } catch (mysqli_sql_exception $e) {
                error_log('StartSmart wrap-up compatibility save failed (' . $e->getCode() . '): ' . $e->getMessage());
                $error = 'The wrap-up database migration is missing, and this session could not be saved. In phpMyAdmin, select startsmart and run database/migrations/003_student_profile_wrapup_history.sql, then retry.';
            }
        }

        if ($saved) {
            $wrapUpId = mysqli_insert_id($conn);

            // 2. Update task progress / status
            if ($stepStatus === 'Done') {
                mysqli_query($conn, "UPDATE academic_tasks SET status = 'Completed', progress = 100 WHERE taskId = $taskId");
            } elseif ($stepStatus === 'Partly done') {
                mysqli_query($conn, "UPDATE academic_tasks SET status = 'In Progress', progress = GREATEST(progress, 50) WHERE taskId = $taskId");
            } else { // Parked
                mysqli_query($conn, "UPDATE academic_tasks SET status = 'Pending' WHERE taskId = $taskId");
            }

            // 3. Add fruit to subject tree (subject_fruits)
            $subjectId = (int) $task['subjectId'];
            try {
                $fruitSql = "INSERT INTO subject_fruits (studentId, subjectId, taskId, sessionId, wrapUpId, fruitType, sessionLengthMinutes, note)
                    VALUES ($studentId, $subjectId, $taskId, $sessionId, $wrapUpId, '$fruitType', $sessionLength, '$reflectionEsc')";
                mysqli_query($conn, $fruitSql);
            } catch (Exception $e) {
                // Table might not exist yet if migration not run, continue safely
            }

            // 4. Update student's total XP
            try {
                mysqli_query($conn, "UPDATE students SET totalXp = totalXp + $earnedXp WHERE studentId = $studentId");
            } catch (Exception $e) {
                // Ignore if totalXp column not yet added
            }

            // 5. Check if achievement unlocked (e.g. 'First fruit' for 1st session, 'Steady' for 3rd session)
            $unlockedAchievement = null;
            $allSessionsQuery = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM focus_sessions fs 
                JOIN academic_tasks t ON fs.taskId = t.taskId WHERE t.studentId = $studentId");
            $sessionCount = $allSessionsQuery ? (int) mysqli_fetch_assoc($allSessionsQuery)['cnt'] : 1;

            if ($sessionCount === 1) {
                $unlockedAchievement = [
                    'title' => '🍎 First Fruit',
                    'description' => 'You completed your very first study session and grew your first fruit!'
                ];
            } elseif ($sessionCount === 3) {
                $unlockedAchievement = [
                    'title' => '🌟 Steady Effort',
                    'description' => 'Unlocked on your 3rd finished session. Effort keeps compounding!'
                ];
            }

            $showSummary = true;
            $wrapUpSummary = [
                'stepStatus' => $stepStatus,
                'reflection' => $reflection,
                'xpEarned' => $earnedXp,
                'sessionLength' => $sessionLength,
                'fruitType' => $fruitType,
                'subjectName' => $task['subjectName'],
                'achievement' => $unlockedAchievement
            ];
        } else {
            $error = 'Saving wrap-up failed. Please review your answers and retry.';
            if ($initialSaveError instanceof mysqli_sql_exception && $initialSaveError->getCode() === 1054) {
                $error = 'The wrap-up database migration is missing, and the session could not be saved. In phpMyAdmin, select startsmart and run database/migrations/003_student_profile_wrapup_history.sql, then retry.';
            } elseif ($initialSaveError instanceof mysqli_sql_exception) {
                $error = 'The database rejected this wrap-up. Return to the task, start a new focus session, and retry. The server error log has details.';
            } else {
                $error = 'Could not save this wrap-up. Return to the task, start a new focus session, and retry.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Session Wrap-up - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
    <style>
        /* Reduced motion support */
        @media (prefers-reduced-motion: reduce) {
            .fruit-drop { animation: none !important; }
        }
        @keyframes fruitDropFade {
            0% { transform: translateY(-30px) scale(0.6); opacity: 0; }
            50% { transform: translateY(0) scale(1.15); opacity: 1; }
            100% { transform: translateY(0) scale(1); opacity: 1; }
        }
        .fruit-drop {
            display: inline-block;
            font-size: 3.5rem;
            animation: fruitDropFade 1s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
        }
        .summary-box {
            text-align: center;
            padding: 30px 20px;
        }
        .summary-quote {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--primary);
            margin: 16px 0 24px;
            padding: 12px 18px;
            background: #eff6ff;
            border-radius: 10px;
            border-left: 4px solid var(--primary);
            display: inline-block;
        }
        .status-pill-group {
            display: flex;
            gap: 12px;
            margin-top: 8px;
            margin-bottom: 20px;
        }
        .status-pill-group label {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 12px;
            background: #fff;
            border: 2px solid var(--border);
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.2s;
        }
        .status-pill-group input[type="radio"]:checked + span {
            color: var(--primary);
            font-weight: 700;
        }
        .status-pill-group label:has(input[type="radio"]:checked) {
            border-color: var(--primary);
            background: #eef2ff;
        }
        .achievement-badge {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            border: 1px solid #f59e0b;
            color: #92400e;
            padding: 14px 20px;
            border-radius: 12px;
            margin-top: 20px;
            text-align: left;
            display: flex;
            align-items: center;
            gap: 14px;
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
        <?php if ($showSummary && $wrapUpSummary): ?>
            <!-- US013 Flow of Events 5: System shows session summary -->
            <section class="card summary-box">
                <div class="fruit-drop" title="Fruit grown on your <?php echo htmlspecialchars($wrapUpSummary['subjectName']); ?> tree">🍎</div>
                <h2>Session Complete! 🎉</h2>
                
                <div class="summary-quote">
                    “Your trees grow with your effort. No wilted leaves, no broken streaks.”
                </div>

                <div class="stats-grid" style="max-width: 500px; margin: 0 auto 24px;">
                    <div class="stat-card">
                        <div class="stat-number">+<?php echo $wrapUpSummary['xpEarned']; ?> XP</div>
                        <div class="stat-label">Experience Points</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo $wrapUpSummary['sessionLength']; ?> min</div>
                        <div class="stat-label">Focus Time</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo htmlspecialchars($wrapUpSummary['stepStatus']); ?></div>
                        <div class="stat-label">Task Status</div>
                    </div>
                </div>

                <?php if ($wrapUpSummary['reflection'] !== ''): ?>
                    <p style="color:var(--muted); font-style:italic;">
                        Accomplished: “<?php echo htmlspecialchars($wrapUpSummary['reflection']); ?>”
                    </p>
                <?php endif; ?>

                <?php if ($wrapUpSummary['achievement']): ?>
                    <div class="achievement-badge">
                        <span style="font-size:2rem;">🏆</span>
                        <div>
                            <strong>Achievement Unlocked: <?php echo htmlspecialchars($wrapUpSummary['achievement']['title']); ?></strong>
                            <p style="margin:2px 0 0;font-size:0.9rem;"><?php echo htmlspecialchars($wrapUpSummary['achievement']['description']); ?></p>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="btn-row" style="justify-content:center; margin-top:24px;">
                    <a class="btn" href="task.php?id=<?php echo $taskId; ?>">Back to Task</a>
                    <a class="btn btn-ghost" href="task_history.php">View History</a>
                    <a class="btn btn-ghost" href="home.php">Dashboard</a>
                </div>
            </section>

        <?php else: ?>
            <!-- US013 Wrap-up Form -->
            <section class="hero">
                <h1>Session Wrap-up ⏱️</h1>
                <p>Task: <strong><?php echo htmlspecialchars($task['title']); ?></strong> (<?php echo htmlspecialchars($task['subjectName']); ?>)</p>
            </section>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <section class="card">
                <h3>What did you accomplish in this session?</h3>
                <p class="note">Every bit of focused effort counts. Record your reflection and update where this task stands.</p>

                <form action="session_wrapup.php?task_id=<?php echo $taskId; ?>&session_id=<?php echo $sessionId; ?>&duration=<?php echo $duration; ?>" method="POST">
                    
                    <label class="field">
                        <strong>What did you do?</strong> <small>(optional reflection note)</small>
                        <textarea name="reflection" rows="3" placeholder="e.g. Drafted section 2.1, identified 3 references, solved the syntax bug..."><?php echo htmlspecialchars($_POST['reflection'] ?? ''); ?></textarea>
                    </label>

                    <label class="field" style="margin-top:16px;">
                        <strong>Step Status</strong> <span style="color:var(--danger)">*</span>
                    </label>
                    <div class="status-pill-group">
                        <label>
                            <input type="radio" name="step_status" value="Done" <?php echo (isset($_POST['step_status']) && $_POST['step_status'] === 'Done') ? 'checked' : ''; ?> required>
                            <span>✅ Done</span>
                        </label>
                        <label>
                            <input type="radio" name="step_status" value="Partly done" <?php echo (isset($_POST['step_status']) && $_POST['step_status'] === 'Partly done') ? 'checked' : ''; ?>>
                            <span>⏳ Partly Done</span>
                        </label>
                        <label>
                            <input type="radio" name="step_status" value="Parked" <?php echo (isset($_POST['step_status']) && $_POST['step_status'] === 'Parked') ? 'checked' : ''; ?>>
                            <span>⏸️ Parked for later</span>
                        </label>
                    </div>

                    <label class="field">Session Length <small>(minutes)</small>
                        <input type="number" name="session_length" value="<?php echo htmlspecialchars($_POST['session_length'] ?? $duration); ?>" min="1" max="180">
                    </label>

                    <div class="btn-row" style="margin-top: 24px;">
                        <button type="submit" name="submit_wrapup" class="btn">Grow Fruit & Complete Wrap-up</button>
                        <a class="btn btn-ghost" href="task.php?id=<?php echo $taskId; ?>">Cancel</a>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
