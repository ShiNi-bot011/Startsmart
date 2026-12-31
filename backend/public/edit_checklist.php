<?php
session_start();
include '../config/database.php';
include '../config/checklist.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

const CL_MAX_STEPS = 30;
const CL_MAX_LENGTH = 255;

$studentId = (int) $_SESSION['studentId'];
$taskId = (int) ($_GET['task_id'] ?? $_POST['task_id'] ?? 0);
$error = '';
$notice = '';
$task = null;
$checklist = null;
$rows = [];       // rows shown in the editor: ['id' => int, 'text' => string]
$doneById = [];   // itemId => true when the step is already ticked off

try {
    $task = $taskId > 0 ? cl_findTask($conn, $taskId, $studentId) : null;
    if (!$task) {
        http_response_code(404);
        die('Task not found. <a href="home.php">Back to home</a>');
    }

    $checklist = cl_getChecklist($conn, $taskId);
    $dbItems = $checklist ? cl_getItems($conn, (int) $checklist['checklistId']) : [];
    foreach ($dbItems as $item) {
        $doneById[(int) $item['itemId']] = (bool) $item['isCompleted'];
    }
    $isAccepted = $checklist && (int) $checklist['isAccepted'] === 1;

    // Rows exactly as the student submitted them (kept on screen if something goes wrong)
    $posted = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $ids = is_array($_POST['item_ids'] ?? null) ? array_values($_POST['item_ids']) : [];
        $texts = is_array($_POST['steps'] ?? null) ? array_values($_POST['steps']) : [];
        foreach ($texts as $i => $text) {
            $posted[] = ['id' => (int) ($ids[$i] ?? 0), 'text' => is_string($text) ? trim($text) : ''];
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? 'save';
        $rows = $posted;

        if (!cl_csrfValid($_POST['csrf'] ?? null)) {
            $error = 'Your session expired. Please try again.';
        } elseif ($action === 'regenerate') {
            // US007 A1: a new draft replaces the one that has not been accepted yet
            if ($isAccepted) {
                $error = 'An accepted checklist cannot be regenerated. Edit its steps instead.';
            } else {
                cl_replaceWithGenerated($conn, $taskId, cl_generateSteps($task, cl_latestObstacle($conn, $taskId)));
                $checklist = cl_getChecklist($conn, $taskId);
                $dbItems = cl_getItems($conn, (int) $checklist['checklistId']);
                $rows = [];
                foreach ($dbItems as $item) {
                    $rows[] = ['id' => (int) $item['itemId'], 'text' => $item['description']];
                }
                $notice = 'A new draft has been generated. Edit it and accept when you are happy.';
            }
        } else {
            $clean = array_values(array_filter($posted, function ($row) {
                return $row['text'] !== '';
            }));

            if (count($clean) === 0) {
                $error = 'Please add at least one step before saving your checklist.';   // E1
            } elseif (count($clean) > CL_MAX_STEPS) {
                $error = 'A checklist can have at most ' . CL_MAX_STEPS . ' steps.';
            } else {
                foreach ($clean as $row) {
                    if (cl_length($row['text']) > CL_MAX_LENGTH) {
                        $error = 'Each step can be at most ' . CL_MAX_LENGTH . ' characters long. Please shorten the long step.';
                        break;
                    }
                }
            }

            if ($error === '') {
                try {
                    cl_saveRows($conn, $taskId, $clean);
                    header('Location: checklist.php?task_id=' . $taskId . '&saved=1');
                    exit;
                } catch (Throwable $e) {
                    // E2: keep the edits on screen
                    $error = 'Saving failed, so nothing was changed. Your edits are still on screen. Please try again.';
                }
            }
        }
    } else {
        foreach ($dbItems as $item) {
            $rows[] = ['id' => (int) $item['itemId'], 'text' => $item['description']];
        }
    }
} catch (Throwable $e) {
    $error = cl_dbProblemMessage($e);
}

if (count($rows) === 0) {
    $rows[] = ['id' => 0, 'text' => ''];
}

$isAccepted = $checklist && (int) $checklist['isAccepted'] === 1;
$csrf = cl_csrfToken();
$taskTitle = $task['title'] ?? 'Task';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit checklist - <?php echo htmlspecialchars($taskTitle, ENT_QUOTES, 'UTF-8'); ?> - StartSmart</title>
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
            <h1>✏️ Edit checklist</h1>
            <p><?php echo htmlspecialchars($taskTitle, ENT_QUOTES, 'UTF-8'); ?><?php if ($task): ?> · <?php echo htmlspecialchars($task['subjectName'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></p>
        </section>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if ($notice !== ''): ?>
            <div class="alert alert-info" role="status"><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if ($task): ?>
        <section class="card">
            <p class="note">Change the wording, add steps, delete steps or move them up and down. Your first step is your Starter Step, so keep it small.
                <?php echo $isAccepted ? '' : 'This checklist is a draft until you accept it.'; ?></p>

            <form action="edit_checklist.php?task_id=<?php echo $taskId; ?>" method="POST" id="editForm">
                <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                <input type="hidden" name="action" value="save">

                <ol class="cl-edit" id="stepList">
                    <?php foreach ($rows as $row): ?>
                        <li class="cl-row">
                            <input type="hidden" name="item_ids[]" value="<?php echo (int) $row['id']; ?>">
                            <input type="text" name="steps[]" maxlength="<?php echo CL_MAX_LENGTH; ?>" placeholder="Write a small step"
                                   value="<?php echo htmlspecialchars($row['text'], ENT_QUOTES, 'UTF-8'); ?>"
                                   aria-label="Step text">
                            <?php if (!empty($doneById[(int) $row['id']])): ?><span class="cl-check" title="Already ticked off">✓</span><?php endif; ?>
                            <button type="button" class="btn-icon" data-act="up" aria-label="Move step up" title="Move up">↑</button>
                            <button type="button" class="btn-icon" data-act="down" aria-label="Move step down" title="Move down">↓</button>
                            <button type="button" class="btn-icon btn-danger" data-act="delete" aria-label="Delete step" title="Delete step">✕</button>
                        </li>
                    <?php endforeach; ?>
                </ol>

                <div class="btn-row">
                    <button type="button" class="btn-ghost" id="addStep">+ Add step</button>
                </div>

                <div class="btn-row" style="margin-top:20px;">
                    <button type="submit"><?php echo $isAccepted ? 'Save changes' : 'Accept checklist'; ?></button>
                    <a class="btn btn-ghost" href="checklist.php?task_id=<?php echo $taskId; ?>">Cancel</a>
                </div>
            </form>

            <?php if (!$isAccepted): ?>
                <form action="edit_checklist.php?task_id=<?php echo $taskId; ?>" method="POST" style="margin-top:14px;"
                      onsubmit="return confirm('Replace these steps with a new draft? Your current edits will be lost.');">
                    <input type="hidden" name="task_id" value="<?php echo $taskId; ?>">
                    <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                    <input type="hidden" name="action" value="regenerate">
                    <button type="submit" class="btn-ghost btn-small">↻ Regenerate checklist</button>
                </form>
            <?php endif; ?>
        </section>
        <?php endif; ?>
    </main>

    <script>
        (function () {
            var list = document.getElementById('stepList');
            if (!list) { return; }

            function newRow() {
                var li = document.createElement('li');
                li.className = 'cl-row';
                li.innerHTML =
                    '<input type="hidden" name="item_ids[]" value="0">' +
                    '<input type="text" name="steps[]" maxlength="<?php echo CL_MAX_LENGTH; ?>" placeholder="Write a small step" aria-label="Step text">' +
                    '<button type="button" class="btn-icon" data-act="up" aria-label="Move step up" title="Move up">↑</button>' +
                    '<button type="button" class="btn-icon" data-act="down" aria-label="Move step down" title="Move down">↓</button>' +
                    '<button type="button" class="btn-icon btn-danger" data-act="delete" aria-label="Delete step" title="Delete step">✕</button>';
                return li;
            }

            document.getElementById('addStep').addEventListener('click', function () {
                if (list.children.length >= <?php echo CL_MAX_STEPS; ?>) { return; }
                var li = newRow();
                list.appendChild(li);
                li.querySelector('input[type="text"]').focus();
            });

            list.addEventListener('click', function (event) {
                var button = event.target.closest('button[data-act]');
                if (!button) { return; }
                var row = button.closest('li');
                var act = button.getAttribute('data-act');

                if (act === 'up' && row.previousElementSibling) {
                    list.insertBefore(row, row.previousElementSibling);
                } else if (act === 'down' && row.nextElementSibling) {
                    list.insertBefore(row.nextElementSibling, row);
                } else if (act === 'delete') {
                    list.removeChild(row);
                    if (list.children.length === 0) { list.appendChild(newRow()); }
                }
            });
        })();
    </script>
</body>
</html>
