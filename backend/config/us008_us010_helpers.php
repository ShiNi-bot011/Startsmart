<?php
// backend/config/us008_us010_helpers.php
// Helpers strictly for US008 (Update Task Progress) and US010 (Break Down Task Steps).
// Uses the prepared-statement helpers (cl_*) from config/checklist.php, so include that file first.

const US010_MAX_STEPS  = 30;   // same limit as the checklist editor (US007)
const US010_MAX_LENGTH = 255;

/**
 * US008: progress = done steps / total steps. Saves progress and status on the task.
 * Throws an exception if anything fails. Returns the new progress percentage.
 */
function us008_recalculateProgress(mysqli $conn, int $taskId): int
{
    $checklist = cl_getChecklist($conn, $taskId);
    $items     = $checklist ? cl_getItems($conn, (int) $checklist['checklistId']) : [];
    $progress  = cl_progress($items);
    $percent   = (int) $progress['percent'];

    if ($progress['total'] > 0 && $progress['done'] === $progress['total']) {
        $status = 'Completed';
    } elseif ($progress['done'] > 0) {
        $status = 'In Progress';
    } else {
        $status = 'Pending';
    }

    $stmt = cl_prepare($conn, 'UPDATE academic_tasks SET progress = ?, status = ? WHERE taskId = ?');
    mysqli_stmt_bind_param($stmt, 'isi', $percent, $status, $taskId);
    cl_run($stmt);
    mysqli_stmt_close($stmt);

    return $percent;
}

/**
 * US008: ticks or unticks one step. Only changes a step that belongs to this task.
 */
function us008_setStepDone(mysqli $conn, int $taskId, int $itemId, bool $done): void
{
    $value = $done ? 1 : 0;
    $stmt  = cl_prepare(
        $conn,
        'UPDATE checklist_items ci
         INNER JOIN checklists c ON ci.checklistId = c.checklistId
         SET ci.isCompleted = ?
         WHERE ci.itemId = ? AND c.taskId = ?'
    );
    mysqli_stmt_bind_param($stmt, 'iii', $value, $itemId, $taskId);
    cl_run($stmt);
    mysqli_stmt_close($stmt);
}

/**
 * US010: asks the AI to split one step into 2-5 smaller sub-steps (the first is a 2-minute starter).
 * Returns an array of strings, or an empty array when the AI is not available (E1).
 */
function us010_generateSubSteps(array $task, string $stepText): array
{
    $systemPrompt = "You are StartSmart AI, a kind study coach for university students. "
        . "Split the given step into 2 to 5 smaller sub-steps. The first sub-step must be a 2-minute starter action. "
        . "Use encouraging wording and never suggest the student did something wrong. "
        . "Reply with ONLY a JSON array of short strings (each under 100 characters). No extra text, no markdown.";

    $subject = trim(($task['subjectCode'] ?? '') . ' ' . ($task['subjectName'] ?? ''));
    $userPrompt = "Subject: {$subject}\n"
        . "Task Title: {$task['title']}\n"
        . "Task Description: " . (trim($task['description'] ?? '') !== '' ? $task['description'] : 'None provided') . "\n"
        . "Step the student is stuck on: {$stepText}";

    $reply = us005_us009_callLLM($systemPrompt, $userPrompt);
    if ($reply === null) {
        return [];
    }

    $clean = trim(preg_replace('/^```(?:json)?|```$/m', '', $reply));
    $list  = json_decode($clean, true);
    if (!is_array($list)) {
        return [];
    }

    $subSteps = [];
    foreach ($list as $item) {
        if (is_string($item) && trim($item) !== '') {
            $subSteps[] = cl_clip(trim($item), US010_MAX_LENGTH);
        }
    }
    $subSteps = array_slice($subSteps, 0, 5);
    return count($subSteps) >= 2 ? $subSteps : [];
}

/**
 * US010: replaces one step with its sub-steps in the same position (all not done),
 * renumbers the order and recalculates the progress. All or nothing (one transaction).
 */
function us010_replaceStep(mysqli $conn, int $taskId, int $checklistId, int $itemId, array $subSteps): void
{
    mysqli_begin_transaction($conn);
    try {
        $order = 0;
        foreach (cl_getItems($conn, $checklistId) as $row) {
            $existingId = (int) $row['itemId'];
            if ($existingId === $itemId) {
                foreach ($subSteps as $text) {
                    $order++;
                    $stmt = cl_prepare($conn, 'INSERT INTO checklist_items (checklistId, description, isCompleted, sortOrder) VALUES (?, ?, 0, ?)');
                    mysqli_stmt_bind_param($stmt, 'isi', $checklistId, $text, $order);
                    cl_run($stmt);
                    mysqli_stmt_close($stmt);
                }
            } else {
                $order++;
                $stmt = cl_prepare($conn, 'UPDATE checklist_items SET sortOrder = ? WHERE itemId = ? AND checklistId = ?');
                mysqli_stmt_bind_param($stmt, 'iii', $order, $existingId, $checklistId);
                cl_run($stmt);
                mysqli_stmt_close($stmt);
            }
        }

        $stmt = cl_prepare($conn, 'DELETE FROM checklist_items WHERE itemId = ? AND checklistId = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $itemId, $checklistId);
        cl_run($stmt);
        mysqli_stmt_close($stmt);

        us008_recalculateProgress($conn, $taskId);
        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        throw $e;
    }
}
