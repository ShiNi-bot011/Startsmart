<?php
// US010: Break Down Task Steps (press Stuck on a step and split it into smaller sub-steps)
session_start();
include '../config/database.php';
include '../config/ai_obstacles_hints.php';
include '../config/checklist.php';
include '../config/us008_us010_helpers.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$taskId    = (int) ($_GET['task_id'] ?? $_POST['task_id'] ?? 0);
$itemId    = (int) ($_GET['item_id'] ?? $_POST['item_id'] ?? 0);

try {
    $task = $taskId > 0 ? cl_findTask($conn, $taskId, $studentId) : null;
} catch (Throwable $e) {
    die(htmlspecialchars(cl_dbProblemMessage($e), ENT_QUOTES, 'UTF-8'));
}
if (!$task) {
    http_response_code(404);
    die('Task not found. <a href="home.php">Back to home</a>');
}

// The step must belong to this student's task
$checklist = null;
$items     = [];
$item      = null;
try {
    $checklist = cl_getChecklist($conn, $taskId);
    $items     = $checklist ? cl_getItems($conn, (int) $checklist['checklistId']) : [];
    foreach ($items as $row) {
        if ((int) $row['itemId'] === $itemId) {
            $item = $row;
        }
    }
} catch (Throwable $e) {
    die(htmlspecialchars(cl_dbProblemMessage($e), ENT_QUOTES, 'UTF-8'));
}
if (!$item) {
    http_response_code(404);
    die('Step not found. <a href="update_task_progress.php?task_id=' . $taskId . '">Back</a>');
}

$progressUrl = 'update_task_progress.php?task_id=' . $taskId;

// Precondition: the step is not done yet
if ((int) $item['isCompleted'] === 1) {
    header('Location: ' . $progressUrl . '&msg=' . urlencode('That step is already done, so there is nothing to break down.'));
    exit;
}

$mode     = 'prompt';   // 'prompt' = show the stuck message, 'edit' = show the sub-steps to edit
$error    = '';
$aiWorked = false;
$subSteps = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['cancel'])) {
        // A1: Cancel keeps the original step
        header('Location: ' . $progressUrl);
        exit;
    }

    if (!cl_csrfValid($_POST['csrf'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } elseif (isset($_POST['generate'])) {
        // The student pressed "Click here": ask the AI for 2-5 sub-steps
        $mode     = 'edit';
        $subSteps = us010_generateSubSteps($task, $item['description']);
        $aiWorked = count($subSteps) > 0;
    } elseif (isset($_POST['accept'])) {
        $mode   = 'edit';
        $posted = is_array($_POST['sub'] ?? null) ? $_POST['sub'] : [];
        foreach ($posted as $text) {
            $text = is_string($text) ? trim($text) : '';
            if ($text !== '') {
                $subSteps[] = $text;
            }
        }
        $aiWorked = true;

        if (count($subSteps) === 0) {
            // E2: accepted with no sub-steps
            $error = 'Please add at least one smaller step.';
        } elseif (count($items) - 1 + count($subSteps) > US010_MAX_STEPS) {
            $error = 'A checklist can have at most ' . US010_MAX_STEPS . ' steps. Please use fewer smaller steps.';
        } else {
            foreach ($subSteps as $text) {
                if (cl_length($text) > US010_MAX_LENGTH) {
                    $error = 'Each step can be at most ' . US010_MAX_LENGTH . ' characters long. Please shorten the long step.';
                    break;
                }
            }
        }

        if ($error === '') {
            try {
                us010_replaceStep($conn, $taskId, (int) $checklist['checklistId'], $itemId, $subSteps);
                header('Location: ' . $progressUrl . '&msg=' . urlencode('Nice! Your step is now split into smaller steps.'));
                exit;
            } catch (Throwable $e) {
                $error = 'Could not save the new steps. Your original step is kept. Please try again.';
            }
        }
    }
}

if ($mode === 'edit' && count($subSteps) === 0) {
    $subSteps = ['', ''];
}
$csrf        = cl_csrfToken();
$subjectName = (string) ($task['subjectName'] ?? '');
$formAction  = 'break_down_task_steps.php?task_id=' . $taskId . '&item_id=' . $itemId;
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
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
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
                <strong>Task:</strong> <?php echo htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars($subjectName, ENT_QUOTES, 'UTF-8'); ?>)<br>
                <strong>Step:</strong> <?php echo htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8'); ?>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <?php if ($mode === 'prompt'): ?>
                <form method="POST" action="<?php echo htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <input type="hidden" name="item_id" value="<?php echo $itemId; ?>">
                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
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

                <form method="POST" action="<?php echo htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <input type="hidden" name="item_id" value="<?php echo $itemId; ?>">
                    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">

                    <div id="subList">
                        <?php foreach ($subSteps as $i => $text): ?>
                            <div class="sub-row">
                                <input type="text" name="sub[]" maxlength="255" value="<?php echo htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); ?>" placeholder="<?php echo $i === 0 ? 'A 2-minute starter action' : 'Next small step'; ?>">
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
