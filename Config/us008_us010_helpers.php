<?php
// backend/config/us008_us010_helpers.php
// Shared helpers strictly for US008 (Update Task Progress) and US010 (Break Down Task Steps).
// Named uniquely (us008_us010_) so it cannot clash with the US006 / US007 checklist modules.

/**
 * Runs a query and throws an exception if it fails (works on every PHP version).
 */
function us008_us010_query(mysqli $conn, string $sql)
{
    $result = mysqli_query($conn, $sql);
    if ($result === false) {
        throw new RuntimeException(mysqli_error($conn));
    }
    return $result;
}

/**
 * US008: progress = done steps / total steps. Saves progress and status on the task.
 * Throws an exception if anything fails. Returns the new progress percentage.
 */
function us008_recalculateProgress(mysqli $conn, int $taskId): int
{
    $res = us008_us010_query(
        $conn,
        "SELECT COUNT(*) AS total, COALESCE(SUM(ci.isCompleted), 0) AS done
         FROM checklist_items ci
         INNER JOIN checklists c ON ci.checklistId = c.checklistId
         WHERE c.taskId = $taskId"
    );
    $row   = mysqli_fetch_assoc($res);
    $total = (int) $row['total'];
    $done  = (int) $row['done'];

    $progress = $total > 0 ? (int) round($done / $total * 100) : 0;
    if ($total > 0 && $done === $total) {
        $status = 'Completed';
    } elseif ($done > 0) {
        $status = 'In Progress';
    } else {
        $status = 'Pending';
    }

    us008_us010_query($conn, "UPDATE academic_tasks SET progress = $progress, status = '$status' WHERE taskId = $taskId");
    return $progress;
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
            $subSteps[] = mb_substr(trim($item), 0, 255);
        }
    }
    $subSteps = array_slice($subSteps, 0, 5);
    return count($subSteps) >= 2 ? $subSteps : [];
}
