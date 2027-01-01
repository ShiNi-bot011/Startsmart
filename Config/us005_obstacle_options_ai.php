<?php
// backend/config/us005_obstacle_options_ai.php
// US005 (Identify Task Obstacles): lets the AI create the obstacle options for a task.
// It only CALLS the existing AI function in ai_obstacles_hints.php, it does not change that file.

/**
 * Returns the same prompt set as us005_getSubjectAwareObstaclePromptSet(), but the
 * obstacle options are written by the AI from the task's subject, title and description.
 * If the AI is not available, the original built-in options are returned (E1).
 */
function us005_getAiObstaclePromptSet(array $task): array
{
    // The original built-in options (also the fallback)
    $base = us005_getSubjectAwareObstaclePromptSet($task);

    $subjectCode = strtoupper(trim($task['subjectCode'] ?? ''));
    $subjectName = trim($task['subjectName'] ?? '');
    $taskType    = trim($task['taskType'] ?? 'General');
    $title       = trim($task['title'] ?? '');
    $description = trim($task['description'] ?? '');

    // Keep the same options when the form is submitted (the page loads again on submit)
    $cacheKey = (int) ($task['taskId'] ?? 0) . '_' . md5($subjectName . $title . $description);
    if (isset($_SESSION['us005_ai_options'][$cacheKey])) {
        $base['categories'] = $_SESSION['us005_ai_options'][$cacheKey];
        return $base;
    }

    $systemPrompt = "You help Faculty of Computing students find out what is blocking them on a task. "
        . "Reply with ONLY a JSON array of exactly 5 short strings (each under 60 characters). "
        . "Each string is one likely obstacle for this specific task. No extra text, no markdown.";

    $userPrompt = "Subject: " . ($subjectCode !== '' ? $subjectCode . ' - ' : '') . $subjectName . "\n"
        . "Task Type: {$taskType}\n"
        . "Task Title: {$title}\n"
        . "Task Description: " . ($description !== '' ? $description : 'None provided');

    $reply = us005_us009_callLLM($systemPrompt, $userPrompt);
    if ($reply === null) {
        return $base;
    }

    $clean = trim(preg_replace('/^```(?:json)?|```$/m', '', $reply));
    $list  = json_decode($clean, true);
    if (!is_array($list)) {
        return $base;
    }

    $options = [];
    foreach ($list as $item) {
        if (is_string($item) && trim($item) !== '') {
            $options[] = mb_substr(trim($item), 0, 100);
        }
    }
    $options = array_slice($options, 0, 6);

    if (count($options) >= 3) {
        $_SESSION['us005_ai_options'][$cacheKey] = $options;
        $base['categories'] = $options;
    }
    return $base;
}
