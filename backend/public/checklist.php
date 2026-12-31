<?php
session_start();
include '../config/database.php';
include '../config/checklist.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$taskId = (int) ($_GET['task_id'] ?? $_POST['task_id'] ?? 0);
$error = '';
$notice = '';
$checklist = null;
$items = [];
$task = null;

try {
    $task = $taskId > 0 ? cl_findTask($conn, $taskId, $studentId) : null;
    if (!$task) {
        http_response_code(404);
        die('Task not found. <a href="home.php">Back to home</a>');
    }

    // US006: build a draft checklist when the student asks for one
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'generate') {
        $current = cl_getChecklist($conn, $taskId);
        if (!cl_csrfValid($_POST['csrf'] ?? null)) {
            $error = 'Your session expired. Please try again.';
        } elseif ($current && (int) $current['isAccepted'] === 1) {
            $error = 'This checklist is already accepted. Use Edit checklist to change it.';
        } else {
            cl_replaceWithGenerated($conn, $taskId, cl_generateSteps($task, cl_latestObstacle($conn, $taskId)));
            header('Location: checklist.php?task_id=' . $taskId . '&generated=1');
            exit;
        }
    }

    $checklist = cl_getChecklist($conn, $taskId);
    $items = $checklist ? cl_getItems($conn, (int) $checklist['checklistId']) : [];
} catch (Throwable $e) {
    $error = cl_dbProblemMessage($e);
}

if (isset($_GET['generated'])) {
    $notice = 'Here is a draft checklist. Read it, then edit it to fit how you work and accept it.';
} elseif (isset($_GET['saved'])) {
    $notice = 'Your checklist has been saved.';
}

$progress = cl_progress($items);
$isAccepted = $checklist && (int) $checklist['isAccepted'] === 1;
$csrf = cl_csrfToken();
$taskTitle = $task['title'] ?? 'Task';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Checklist - <?php echo htmlspecialchars($taskTitle, ENT_QUOTES, 'UTF-8'); ?> - StartSmart</title>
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
            <a href="home.php">Home</a>
            <a href="create_task.php">New Task</a>
            <a href="task_history.php">Task History</a>
            <a href="extension_sync.php">Extension Sync</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <section class="hero">
            <h1>📋 Checklist</h1>
            <p><?php echo htmlspecialchars($taskTitle, ENT_QUOTES, 'UTF-8'); ?><?php if ($task): ?> · <?php echo htmlspecialchars($task['subjectName'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></p>
        </section>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if ($notice !== ''): ?>
            <div class="alert alert-info" role="status"><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if ($task && count($items) === 0): ?>
            <section class="card">
                <h3>No checklist yet</h3>
                <p class="note">A checklist breaks this task into small steps so it is easier to begin. We can draft one for you, or you can write your own steps.</p>
                <div class="btn-row">
                    <form action="checklist.php?task_id=<?php echo $taskId; ?>" method="POST">
                        <input type="hidden" name="action" value="generate">
                        <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                        <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                        <button type="submit">Generate a checklist</button>
                    </form>
                    <a class="btn btn-ghost" href="edit_checklist.php?task_id=<?php echo $taskId; ?>">Add steps myself</a>
                </div>
            </section>
        <?php elseif ($task): ?>
            <section class="card">
                <div class="section-head">
                    <h3>Your steps</h3>
                    <span class="cl-status <?php echo $isAccepted ? 'cl-status-accepted' : 'cl-status-draft'; ?>"><?php echo $isAccepted ? 'Accepted' : 'Draft'; ?></span>
                </div>

                <div class="cl-progress" aria-label="Progress">
                    <div class="cl-progress-bar"><div class="cl-progress-fill" style="width: <?php echo $progress['percent']; ?>%"></div></div>
                    <span><?php echo $progress['done']; ?> of <?php echo $progress['total']; ?> steps done (<?php echo $progress['percent']; ?>%)</span>
                </div>

                <ol class="cl-view">
                    <?php foreach ($items as $index => $item): ?>
                        <li class="<?php echo $item['isCompleted'] ? 'cl-done' : ''; ?>">
                            <span class="cl-text"><?php echo htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php if ($index === 0): ?><span class="cl-starter">Starter Step · about 5 min</span><?php endif; ?>
                            <?php if ($item['isCompleted']): ?><span class="cl-check">✓ Done</span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>

                <div class="btn-row" style="margin-top:16px;">
                    <?php if ($isAccepted): ?><a class="btn" href="update_task_progress.php?task_id=<?php echo $taskId; ?>">Update progress</a><?php endif; ?>
                    <a class="btn" href="edit_checklist.php?task_id=<?php echo $taskId; ?>"><?php echo $isAccepted ? 'Edit checklist' : 'Edit &amp; accept'; ?></a>
                    <a class="btn btn-ghost" href="task.php?id=<?php echo $taskId; ?>">Back to task</a>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!$task || count($items) === 0): ?>
            <p><a href="<?php echo $task ? 'task.php?id=' . $taskId : 'home.php'; ?>">&larr; Back</a></p>
        <?php endif; ?>
    </main>
</body>
</html>