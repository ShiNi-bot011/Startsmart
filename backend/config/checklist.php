<?php
// backend/config/checklist.php
// Shared helpers for the task checklist: viewing (US006) and editing (US007).
// All queries are prepared statements and every task lookup is limited to the logged-in student.

function cl_csrfToken(): string
{
    if (empty($_SESSION['cl_csrf'])) {
        $_SESSION['cl_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['cl_csrf'];
}

function cl_csrfValid($token): bool
{
    return is_string($token) && !empty($_SESSION['cl_csrf']) && hash_equals($_SESSION['cl_csrf'], $token);
}

function cl_prepare(mysqli $conn, string $sql): mysqli_stmt
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        throw new RuntimeException(mysqli_error($conn));
    }
    return $stmt;
}

function cl_run(mysqli_stmt $stmt): void
{
    if (!mysqli_stmt_execute($stmt)) {
        throw new RuntimeException(mysqli_stmt_error($stmt));
    }
}

function cl_fetchAll(mysqli_stmt $stmt): array
{
    cl_run($stmt);
    $result = mysqli_stmt_get_result($stmt);
    return $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
}

function cl_clip(string $text, int $max): string
{
    if (function_exists('mb_substr')) {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }
    return strlen($text) > $max ? substr($text, 0, $max - 3) . '...' : $text;
}

function cl_length(string $text): int
{
    return function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
}

/** The task, only if it belongs to this student. */
function cl_findTask(mysqli $conn, int $taskId, int $studentId): ?array
{
    $stmt = cl_prepare($conn, 'SELECT t.*, s.subjectName FROM academic_tasks t JOIN subjects s ON s.subjectId = t.subjectId WHERE t.taskId = ? AND t.studentId = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'ii', $taskId, $studentId);
    $rows = cl_fetchAll($stmt);
    mysqli_stmt_close($stmt);
    return $rows[0] ?? null;
}

function cl_latestObstacle(mysqli $conn, int $taskId): ?array
{
    $stmt = cl_prepare($conn, 'SELECT * FROM task_obstacles WHERE taskId = ? ORDER BY obstacleId DESC LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $taskId);
    $rows = cl_fetchAll($stmt);
    mysqli_stmt_close($stmt);
    return $rows[0] ?? null;
}

function cl_getChecklist(mysqli $conn, int $taskId): ?array
{
    $stmt = cl_prepare($conn, 'SELECT checklistId, isAccepted FROM checklists WHERE taskId = ? LIMIT 1');
    mysqli_stmt_bind_param($stmt, 'i', $taskId);
    $rows = cl_fetchAll($stmt);
    mysqli_stmt_close($stmt);
    return $rows[0] ?? null;
}

function cl_getItems(mysqli $conn, int $checklistId): array
{
    $stmt = cl_prepare($conn, 'SELECT itemId, description, isCompleted, sortOrder FROM checklist_items WHERE checklistId = ? ORDER BY sortOrder ASC, itemId ASC');
    mysqli_stmt_bind_param($stmt, 'i', $checklistId);
    $rows = cl_fetchAll($stmt);
    mysqli_stmt_close($stmt);
    return $rows;
}

/** Progress counts every step of the checklist. */
function cl_progress(array $items): array
{
    $total = count($items);
    $done = 0;
    foreach ($items as $item) {
        if (!empty($item['isCompleted'])) {
            $done++;
        }
    }
    return ['done' => $done, 'total' => $total, 'percent' => $total > 0 ? (int) round($done * 100 / $total) : 0];
}

/** Friendly message for a failed load, e.g. when a migration has not been run yet. */
function cl_dbProblemMessage(Throwable $e): string
{
    if (stripos($e->getMessage(), 'isAccepted') !== false) {
        return 'The database needs one more update. In phpMyAdmin, open the startsmart database and run database/migrations/006_checklist_accept.sql, then reload this page.';
    }
    return 'Something went wrong while loading the checklist. Please try again.';
}

/**
 * Rule-based checklist (no AI needed): a Starter Step first, then small steps
 * shaped by the task type and the obstacle the student picked.
 */
function cl_generateSteps(array $task, ?array $obstacle): array
{
    $title = cl_clip(trim((string) ($task['title'] ?? 'this task')), 60);
    $type = (string) ($task['taskType'] ?? 'General');
    $blocker = strtolower((string) ($obstacle['obstacleType'] ?? ''));

    $starter = "Open the materials for \"$title\" and jot down, in a minute each, what you already know and what you are unsure about.";

    if (preg_match('/time|deadline|procrastinat|rehears|workload/', $blocker)) {
        $blockerStep = "Pick the one part of \"$title\" that matters most and work on only that for 25 minutes.";
    } elseif (preg_match('/unclear|requirement|rubric|format|expects|scope|logic|architecture/', $blocker)) {
        $blockerStep = "Rewrite what \"$title\" asks for as a short list of requirements, and note anything to ask your lecturer.";
    } elseif (preg_match('/understand|concept|memoriz|lecture|formula|explain/', $blocker)) {
        $blockerStep = 'Find one worked example for the part you find hardest and copy it out in your own words.';
    } elseif (preg_match('/too big|too large|overwhelm|too many|topics|structur/', $blocker)) {
        $blockerStep = "Split \"$title\" into 3 smaller parts and choose the easiest one to do first.";
    } elseif (preg_match('/start|writer|block/', $blocker)) {
        $blockerStep = 'Write a rough, messy first attempt for 10 minutes without stopping to edit.';
    } elseif (preg_match('/debug|error|syntax|runtime|git|environment|sql|api|database/', $blocker)) {
        $blockerStep = 'Reproduce the problem with the smallest example you can and note the exact error message.';
    } else {
        $blockerStep = "Choose the smallest piece of \"$title\" you can finish today and write it at the top of a page.";
    }

    if ($type === 'Exam Prep') {
        $steps = [
            $starter,
            $blockerStep,
            'List the topics that will be in the exam and mark each one as confident, unsure or not started.',
            'Do a 25-minute revision block on a topic you marked as not started.',
            'Test yourself with 5 practice questions, or explain the topic out loud without notes.',
        ];
    } elseif ($type === 'Major Project') {
        $steps = [
            $starter,
            $blockerStep,
            'Phase 1: write down the final goal and list the main parts of the project.',
            'Phase 1: finish the first small part and save your work.',
            'Phase 2: plan the next part and choose a date to finish it.',
        ];
    } else {
        $steps = [
            $starter,
            $blockerStep,
            'Work on that piece for 25 minutes, then take a 5-minute break.',
            'Look back at what you did and write down the next small step.',
        ];
    }

    return array_map(function ($step) {
        return cl_clip($step, 255);
    }, $steps);
}

/** Create the draft checklist, or replace the steps of a draft that is not accepted yet. */
function cl_replaceWithGenerated(mysqli $conn, int $taskId, array $steps): int
{
    mysqli_begin_transaction($conn);
    try {
        $existing = cl_getChecklist($conn, $taskId);
        if ($existing) {
            $checklistId = (int) $existing['checklistId'];
            $stmt = cl_prepare($conn, 'DELETE FROM checklist_items WHERE checklistId = ?');
            mysqli_stmt_bind_param($stmt, 'i', $checklistId);
            cl_run($stmt);
            mysqli_stmt_close($stmt);
            $stmt = cl_prepare($conn, 'UPDATE checklists SET isAccepted = 0 WHERE checklistId = ?');
            mysqli_stmt_bind_param($stmt, 'i', $checklistId);
            cl_run($stmt);
            mysqli_stmt_close($stmt);
        } else {
            $stmt = cl_prepare($conn, 'INSERT INTO checklists (taskId, isAccepted) VALUES (?, 0)');
            mysqli_stmt_bind_param($stmt, 'i', $taskId);
            cl_run($stmt);
            $checklistId = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
        }

        $order = 0;
        foreach ($steps as $text) {
            $order++;
            $stmt = cl_prepare($conn, 'INSERT INTO checklist_items (checklistId, description, isCompleted, sortOrder) VALUES (?, ?, 0, ?)');
            mysqli_stmt_bind_param($stmt, 'isi', $checklistId, $text, $order);
            cl_run($stmt);
            mysqli_stmt_close($stmt);
        }

        mysqli_commit($conn);
        return $checklistId;
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        throw $e;
    }
}

/**
 * Save the edited steps in the order given and mark the checklist as accepted.
 * $rows is a list of ['id' => existing item id or 0, 'text' => step text].
 * Existing steps keep their done/not-done state; steps missing from $rows are deleted.
 */
function cl_saveRows(mysqli $conn, int $taskId, array $rows): void
{
    mysqli_begin_transaction($conn);
    try {
        $existingChecklist = cl_getChecklist($conn, $taskId);
        $existingIds = [];

        if ($existingChecklist) {
            $checklistId = (int) $existingChecklist['checklistId'];
            foreach (cl_getItems($conn, $checklistId) as $item) {
                $existingIds[] = (int) $item['itemId'];
            }
            $stmt = cl_prepare($conn, 'UPDATE checklists SET isAccepted = 1 WHERE checklistId = ?');
            mysqli_stmt_bind_param($stmt, 'i', $checklistId);
            cl_run($stmt);
            mysqli_stmt_close($stmt);
        } else {
            $stmt = cl_prepare($conn, 'INSERT INTO checklists (taskId, isAccepted) VALUES (?, 1)');
            mysqli_stmt_bind_param($stmt, 'i', $taskId);
            cl_run($stmt);
            $checklistId = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
        }

        $kept = [];
        $order = 0;
        foreach ($rows as $row) {
            $order++;
            $id = (int) $row['id'];
            $text = $row['text'];
            if ($id > 0 && in_array($id, $existingIds, true) && !isset($kept[$id])) {
                $stmt = cl_prepare($conn, 'UPDATE checklist_items SET description = ?, sortOrder = ? WHERE itemId = ? AND checklistId = ?');
                mysqli_stmt_bind_param($stmt, 'siii', $text, $order, $id, $checklistId);
                cl_run($stmt);
                mysqli_stmt_close($stmt);
                $kept[$id] = true;
            } else {
                $stmt = cl_prepare($conn, 'INSERT INTO checklist_items (checklistId, description, isCompleted, sortOrder) VALUES (?, ?, 0, ?)');
                mysqli_stmt_bind_param($stmt, 'isi', $checklistId, $text, $order);
                cl_run($stmt);
                mysqli_stmt_close($stmt);
            }
        }

        foreach ($existingIds as $id) {
            if (!isset($kept[$id])) {
                $stmt = cl_prepare($conn, 'DELETE FROM checklist_items WHERE itemId = ? AND checklistId = ?');
                mysqli_stmt_bind_param($stmt, 'ii', $id, $checklistId);
                cl_run($stmt);
                mysqli_stmt_close($stmt);
            }
        }

        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        throw $e;
    }
}
