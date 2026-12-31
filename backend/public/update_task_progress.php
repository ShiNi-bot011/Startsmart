<?php
// US008: Update Task Progress (tick / untick the steps of an accepted checklist and see the progress)
session_start();
include '../config/database.php';
include '../config/checklist.php';
include '../config/us008_us010_helpers.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$taskId    = (int) ($_GET['task_id'] ?? $_POST['task_id'] ?? 0);

try {
    $task = $taskId > 0 ? cl_findTask($conn, $taskId, $studentId) : null;
} catch (Throwable $e) {
    die(htmlspecialchars(cl_dbProblemMessage($e), ENT_QUOTES, 'UTF-8'));
}
if (!$task) {
    http_response_code(404);
    die('Task not found. <a href="home.php">Back to home</a>');
}

$error      = '';
$success    = isset($_GET['msg']) ? (string) $_GET['msg'] : '';
$checklist  = null;
$items      = [];
$isAccepted = false;

try {
    $checklist  = cl_getChecklist($conn, $taskId);
    $items      = $checklist ? cl_getItems($conn, (int) $checklist['checklistId']) : [];
    $isAccepted = $checklist && (int) $checklist['isAccepted'] === 1;
} catch (Throwable $e) {
    $error = cl_dbProblemMessage($e);
}

// Tick / untick a step
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle'])) {
    $itemId = (int) ($_POST['item_id'] ?? 0);
    $done   = ((int) ($_POST['done'] ?? 0)) === 1;

    $known = false;
    foreach ($items as $it) {
        if ((int) $it['itemId'] === $itemId) {
            $known = true;
        }
    }

    if (!cl_csrfValid($_POST['csrf'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } elseif (!$isAccepted) {
        $error = 'Accept your checklist before ticking steps.';
    } elseif (!$known) {
        $error = 'That step was not found.';
    } else {
        try {
            mysqli_begin_transaction($conn);
            us008_setStepDone($conn, $taskId, $itemId, $done);
            us008_recalculateProgress($conn, $taskId);
            mysqli_commit($conn);
            header('Location: update_task_progress.php?task_id=' . $taskId);
            exit;
        } catch (Throwable $e) {
            // E1: saving failed, keep the previous status and show an error
            mysqli_rollback($conn);
            $error = 'Could not save your change. Your previous progress is kept. Please try again.';
        }
    }
}

$progress = cl_progress($items);

// Keep the progress saved on the task in line with the steps (the checklist may have been edited in US007)
if ($isAccepted && $_SERVER['REQUEST_METHOD'] !== 'POST' && (int) $task['progress'] !== (int) $progress['percent']) {
    try {
        us008_recalculateProgress($conn, $taskId);
    } catch (Throwable $e) {
        // the page still shows the correct value, calculated from the steps
    }
}

$csrf = cl_csrfToken();
$subjectName = (string) ($task['subjectName'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Update Task Progress - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
    <style>
        .progress-track { background: #e5e7eb; border-radius: 999px; height: 14px; overflow: hidden; margin: 8px 0 4px; }
        .progress-fill { background: var(--success); height: 100%; transition: width 0.3s; }
        .step-row { display: flex; align-items: center; gap: 12px; padding: 12px 0; border-bottom: 1px solid var(--border); }
        .step-row:last-child { border-bottom: none; }
        .step-text { flex: 1; }
        .step-done .step-text { text-decoration: line-through; color: var(--muted); }
        .tick-btn { background: #fff; border: 2px solid var(--border); color: var(--text); box-shadow: none; width: 38px; padding: 6px 0; }
        .tick-btn:hover { border-color: var(--primary); background: #f5f3ff; box-shadow: none; }
        .step-done .tick-btn { background: #ecfdf5; border-color: var(--success); color: var(--success); }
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
            <h2>✅ Update Task Progress</h2>
            <div class="callout">
                <strong>Subject:</strong> <?php echo htmlspecialchars($subjectName, ENT_QUOTES, 'UTF-8'); ?><br>
                <strong>Task:</strong> <?php echo htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8'); ?>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php elseif ($success !== ''): ?>
                <div class="alert alert-success" role="status"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if (count($items) === 0): ?>
                <p class="note">This task has no checklist yet. Create and accept a checklist first, then you can tick off the steps here.</p>
                <div class="btn-row">
                    <a class="btn" href="checklist.php?task_id=<?php echo $taskId; ?>">Create checklist</a>
                    <a class="btn btn-ghost" href="task.php?id=<?php echo $taskId; ?>">Back to task</a>
                </div>
            <?php elseif (!$isAccepted): ?>
                <p class="note">Your checklist is still a draft. Edit it and accept it first, then you can tick off the steps here.</p>
                <div class="btn-row">
                    <a class="btn" href="edit_checklist.php?task_id=<?php echo $taskId; ?>">Edit &amp; accept</a>
                    <a class="btn btn-ghost" href="task.php?id=<?php echo $taskId; ?>">Back to task</a>
                </div>
            <?php else: ?>
                <strong>Progress: <?php echo (int) $progress['percent']; ?>%</strong>
                <span class="note">(<?php echo (int) $progress['done']; ?> of <?php echo (int) $progress['total']; ?> steps done)</span>
                <div class="progress-track"><div class="progress-fill" style="width: <?php echo (int) $progress['percent']; ?>%;"></div></div>

                <div style="margin-top:12px;">
                    <?php foreach ($items as $it):
                        $isDone = ((int) $it['isCompleted'] === 1); ?>
                        <div class="step-row <?php echo $isDone ? 'step-done' : ''; ?>">
                            <form method="POST" action="update_task_progress.php?task_id=<?php echo $taskId; ?>" style="margin:0;">
                                <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                                <input type="hidden" name="item_id" value="<?php echo (int) $it['itemId']; ?>">
                                <input type="hidden" name="done" value="<?php echo $isDone ? 0 : 1; ?>">
                                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
                                <button type="submit" name="toggle" value="1" class="tick-btn" title="<?php echo $isDone ? 'Untick this step' : 'Tick this step as done'; ?>"><?php echo $isDone ? '✓' : '&nbsp;'; ?></button>
                            </form>
                            <div class="step-text"><?php echo htmlspecialchars($it['description'], ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php if (!$isDone): ?>
                                <a class="btn btn-ghost btn-small" href="break_down_task_steps.php?task_id=<?php echo $taskId; ?>&item_id=<?php echo (int) $it['itemId']; ?>">💡 Stuck</a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="btn-row" style="margin-top:20px;">
                    <a class="btn btn-ghost" href="checklist.php?task_id=<?php echo $taskId; ?>">Back to checklist</a>
                    <a class="btn btn-ghost" href="task.php?id=<?php echo $taskId; ?>">Back to task</a>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
