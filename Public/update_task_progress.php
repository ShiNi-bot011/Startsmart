<?php
// US008: Update Task Progress (tick / untick checklist steps and see the progress)
session_start();
include '../config/database.php';
include '../config/us008_us010_helpers.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$taskId    = (int) ($_GET['task_id'] ?? $_POST['task_id'] ?? 0);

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

$error   = '';
$success = isset($_GET['msg']) ? (string) $_GET['msg'] : '';

// Tick / untick a step
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle'])) {
    $itemId = (int) ($_POST['item_id'] ?? 0);
    $done   = ((int) ($_POST['done'] ?? 0)) === 1 ? 1 : 0;

    try {
        mysqli_begin_transaction($conn);
        // Only change a step that belongs to this student's task
        us008_us010_query(
            $conn,
            "UPDATE checklist_items ci
             INNER JOIN checklists c ON ci.checklistId = c.checklistId
             SET ci.isCompleted = $done
             WHERE ci.itemId = $itemId AND c.taskId = $taskId"
        );
        us008_recalculateProgress($conn, $taskId);
        mysqli_commit($conn);
        header("Location: update_task_progress.php?task_id=$taskId");
        exit;
    } catch (Throwable $e) {
        // E1: saving failed, keep the previous status and show an error
        mysqli_rollback($conn);
        $error = 'Could not save your change. Your previous progress is kept. Please try again.';
    }
}

// Load the checklist steps in order
$items = [];
try {
    $itemsRes = us008_us010_query(
        $conn,
        "SELECT ci.*
         FROM checklist_items ci
         INNER JOIN checklists c ON ci.checklistId = c.checklistId
         WHERE c.taskId = $taskId
         ORDER BY ci.sortOrder ASC, ci.itemId ASC"
    );
    while ($row = mysqli_fetch_assoc($itemsRes)) {
        $items[] = $row;
    }
} catch (Throwable $e) {
    $error = 'Could not load the checklist. Please try again.';
}

$total = count($items);
$done  = 0;
foreach ($items as $it) {
    if ((int) $it['isCompleted'] === 1) {
        $done++;
    }
}
$progress = $total > 0 ? (int) round($done / $total * 100) : 0;
$subjectDisplay = trim(($task['subjectCode'] ? $task['subjectCode'] . ' - ' : '') . $task['subjectName']);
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
                <strong>Subject:</strong> <?php echo htmlspecialchars($subjectDisplay); ?><br>
                <strong>Task:</strong> <?php echo htmlspecialchars($task['title']); ?>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php elseif ($success !== ''): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <strong>Progress: <?php echo $progress; ?>%</strong>
            <span class="note">(<?php echo $done; ?> of <?php echo $total; ?> steps done)</span>
            <div class="progress-track"><div class="progress-fill" style="width: <?php echo $progress; ?>%;"></div></div>

            <?php if ($total === 0): ?>
                <p class="note" style="margin-top:16px;">No checklist yet. Your steps will appear here once the checklist is generated and accepted.</p>
            <?php else: ?>
                <div style="margin-top:12px;">
                    <?php foreach ($items as $it):
                        $isDone = ((int) $it['isCompleted'] === 1); ?>
                        <div class="step-row <?php echo $isDone ? 'step-done' : ''; ?>">
                            <form method="POST" action="update_task_progress.php?task_id=<?php echo $taskId; ?>" style="margin:0;">
                                <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                                <input type="hidden" name="item_id" value="<?php echo (int) $it['itemId']; ?>">
                                <input type="hidden" name="done" value="<?php echo $isDone ? 0 : 1; ?>">
                                <button type="submit" name="toggle" value="1" class="tick-btn" title="<?php echo $isDone ? 'Untick this step' : 'Tick this step as done'; ?>"><?php echo $isDone ? '✓' : '&nbsp;'; ?></button>
                            </form>
                            <div class="step-text"><?php echo htmlspecialchars($it['description']); ?></div>
                            <?php if (!$isDone): ?>
                                <a class="btn btn-ghost btn-small" href="break_down_task_steps.php?task_id=<?php echo $taskId; ?>&item_id=<?php echo (int) $it['itemId']; ?>">💡 Stuck</a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="btn-row" style="margin-top:20px;">
                <a class="btn btn-ghost" href="task.php?id=<?php echo $taskId; ?>">Back to task</a>
            </div>
        </section>
    </main>
</body>
</html>
