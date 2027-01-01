<?php
// US010: Break Down Task Steps (press Stuck on a step and split it into smaller sub-steps)
session_start();
include '../config/database.php';
include '../config/ai_obstacles_hints.php';
include '../config/us008_us010_helpers.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$taskId    = (int) ($_GET['task_id'] ?? $_POST['task_id'] ?? 0);
$itemId    = (int) ($_GET['item_id'] ?? $_POST['item_id'] ?? 0);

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

// The step must belong to this student's task
$itemResult = mysqli_query(
    $conn,
    "SELECT ci.*
     FROM checklist_items ci
     INNER JOIN checklists c ON ci.checklistId = c.checklistId
     WHERE ci.itemId = $itemId AND c.taskId = $taskId"
);
$item = mysqli_fetch_assoc($itemResult);
if (!$item) {
    die('Step not found.');
}

// Precondition: the step is not done yet
if ((int) $item['isCompleted'] === 1) {
    header("Location: update_task_progress.php?task_id=$taskId&msg=" . urlencode('That step is already done, so there is nothing to break down.'));
    exit;
}

$mode      = 'prompt';   // 'prompt' = show the stuck message, 'edit' = show the sub-steps to edit
$error     = '';
$aiWorked  = false;
$subSteps  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['cancel'])) {
        // A1: Cancel keeps the original step
        header("Location: update_task_progress.php?task_id=$taskId");
        exit;
    }

    if (isset($_POST['generate'])) {
        // Student pressed "Click here": ask the AI for 2-5 sub-steps
        $mode     = 'edit';
        $subSteps = us010_generateSubSteps($task, $item['description']);
        $aiWorked = count($subSteps) > 0;
    } elseif (isset($_POST['accept'])) {
        $mode   = 'edit';
        $posted = $_POST['sub'] ?? [];
        if (!is_array($posted)) {
            $posted = [];
        }
        foreach ($posted as $text) {
            $text = trim((string) $text);
            if ($text !== '') {
                $subSteps[] = mb_substr($text, 0, 255);
            }
        }
        $subSteps = array_slice($subSteps, 0, 10);
        $aiWorked = true;

        if (count($subSteps) === 0) {
            // E2: accepted with no sub-steps
            $error = 'Please add at least one smaller step.';
        } else {
            $checklistId = (int) $item['checklistId'];
            try {
                mysqli_begin_transaction($conn);

                // Rebuild the order: the original step is replaced by the sub-steps in the same position
                $res = us008_us010_query(
                    $conn,
                    "SELECT itemId FROM checklist_items WHERE checklistId = $checklistId ORDER BY sortOrder ASC, itemId ASC"
                );
                $n = 0;
                while ($row = mysqli_fetch_assoc($res)) {
                    $existingId = (int) $row['itemId'];
                    if ($existingId === $itemId) {
                        foreach ($subSteps as $text) {
                            $n++;
                            $safe = mysqli_real_escape_string($conn, $text);
                            us008_us010_query(
                                $conn,
                                "INSERT INTO checklist_items (checklistId, description, isCompleted, sortOrder)
                                 VALUES ($checklistId, '$safe', 0, $n)"
                            );
                        }
                    } else {
                        $n++;
                        us008_us010_query($conn, "UPDATE checklist_items SET sortOrder = $n WHERE itemId = $existingId");
                    }
                }
                us008_us010_query($conn, "DELETE FROM checklist_items WHERE itemId = $itemId");
                us008_recalculateProgress($conn, $taskId);

                mysqli_commit($conn);
                header("Location: update_task_progress.php?task_id=$taskId&msg=" . urlencode('Nice! Your step is now split into smaller steps.'));
                exit;
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $error = 'Could not save the new steps. Your original step is kept. Please try again.';
            }
        }
    }
}

if ($mode === 'edit' && count($subSteps) === 0) {
    $subSteps = ['', ''];
}
$subjectDisplay = trim(($task['subjectCode'] ? $task['subjectCode'] . ' - ' : '') . $task['subjectName']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Break Down Task Steps - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        .sub-row { display: flex; gap: 8px; align-items: center; margin-bottom: 10px; }
        .sub-row input { flex: 1; }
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
            <h2>💡 Break Down Task Steps</h2>
            <div class="callout">
                <strong>Task:</strong> <?php echo htmlspecialchars($task['title']); ?> (<?php echo htmlspecialchars($subjectDisplay); ?>)<br>
                <strong>Step:</strong> <?php echo htmlspecialchars($item['description']); ?>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <?php if ($mode === 'prompt'): ?>
                <form method="POST" action="break_down_task_steps.php?task_id=<?php echo $taskId; ?>&item_id=<?php echo $itemId; ?>">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <input type="hidden" name="item_id" value="<?php echo $itemId; ?>">
                    <p>It's totally normal to feel stuck.
                        <button type="submit" name="generate" value="1" class="btn btn-small">Click here</button>
                        and AI will break it down even further for you.</p>
                    <div class="btn-row">
                        <button type="submit" name="cancel" value="1" class="btn btn-ghost">Cancel</button>
                    </div>
                </form>
            <?php else: ?>
                <?php if (!$aiWorked): ?>
                    <p class="note">AI is not available right now, so please type the smaller steps yourself. Start with something that takes about 2 minutes.</p>
                <?php else: ?>
                    <p class="note">You can edit, add or delete any of these smaller steps.</p>
                <?php endif; ?>

                <form method="POST" action="break_down_task_steps.php?task_id=<?php echo $taskId; ?>&item_id=<?php echo $itemId; ?>">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <input type="hidden" name="item_id" value="<?php echo $itemId; ?>">

                    <div id="subList">
                        <?php foreach ($subSteps as $i => $text): ?>
                            <div class="sub-row">
                                <input type="text" name="sub[]" maxlength="255" value="<?php echo htmlspecialchars($text); ?>" placeholder="<?php echo $i === 0 ? 'A 2-minute starter action' : 'Next small step'; ?>">
                                <button type="button" class="btn btn-danger btn-small" onclick="removeRow(this)">Delete</button>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <button type="button" class="btn btn-ghost btn-small" onclick="addRow()">➕ Add another step</button>

                    <div class="btn-row" style="margin-top:20px;">
                        <button type="submit" name="accept" value="1" class="btn">Accept</button>
                        <button type="submit" name="cancel" value="1" class="btn btn-ghost">Cancel</button>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </main>

    <script>
        function addRow() {
            var list = document.getElementById('subList');
            var row = document.createElement('div');
            row.className = 'sub-row';
            row.innerHTML = '<input type="text" name="sub[]" maxlength="255" placeholder="Next small step">' +
                '<button type="button" class="btn btn-danger btn-small" onclick="removeRow(this)">Delete</button>';
            list.appendChild(row);
        }
        function removeRow(btn) {
            btn.parentNode.parentNode.removeChild(btn.parentNode);
        }
    </script>
</body>
</html>
