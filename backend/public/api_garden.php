<?php
// backend/public/api_garden.php
// JSON API powering the StartSmart React + Vite Living Botanic Garden UI.

session_start();
header('Content-Type: application/json; charset=utf-8');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#i', $origin)) {
    header("Access-Control-Allow-Origin: {$origin}");
    header('Access-Control-Allow-Credentials: true');
} else {
    header('Access-Control-Allow-Origin: *');
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/semester_lifecycle.php';
require_once __DIR__ . '/../config/ai_obstacles_hints.php';
require_once __DIR__ . '/../config/token_saver.php';

$studentId = isset($_SESSION['studentId']) ? (int) $_SESSION['studentId'] : 0;
if ($studentId <= 0) {
    // Dev convenience fallback to first active student in local MAMP DB
    $fallback = mysqli_query($conn, 'SELECT studentId FROM students ORDER BY studentId ASC LIMIT 1');
    if ($fallback && ($fr = mysqli_fetch_assoc($fallback))) {
        $studentId = (int) $fr['studentId'];
    }
}

if ($studentId <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
    exit;
}

$action = $_GET['action'] ?? 'bootstrap';
$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = [];
}

if ($action === 'bootstrap') {
    $currentSem = sem_syncStudentSemester($conn, $studentId);
    $stuRes = mysqli_query($conn, "SELECT studentId, name, email, totalXp FROM students WHERE studentId = $studentId LIMIT 1");
    $stu = $stuRes ? mysqli_fetch_assoc($stuRes) : ['studentId' => $studentId, 'name' => 'Student', 'email' => '', 'totalXp' => 0];
    $totalXp = (int) ($stu['totalXp'] ?? 0);
    $level = intdiv($totalXp, 50) + 1;

    // Subjects (Active + Archived)
    $activeSubjects = [];
    $archivedSubjects = [];
    $subMap = [];
    $subQ = mysqli_query($conn, "SELECT s.*,
        (SELECT COUNT(*) FROM academic_tasks t WHERE t.subjectId = s.subjectId AND t.studentId = $studentId) AS taskCount,
        (SELECT COUNT(*) FROM course_files cf WHERE cf.subjectId = s.subjectId AND cf.studentId = $studentId) AS fileCount,
        (SELECT COUNT(*) FROM course_files cf WHERE cf.subjectId = s.subjectId AND cf.studentId = $studentId AND cf.fileRole = 'ci') AS ciCount,
        (SELECT COUNT(*) FROM course_files cf WHERE cf.subjectId = s.subjectId AND cf.studentId = $studentId AND cf.fileRole = 'guideline') AS specCount,
        (SELECT COUNT(*) FROM course_files cf WHERE cf.subjectId = s.subjectId AND cf.studentId = $studentId AND cf.fileRole IN ('tutorial','slide')) AS slideCount
        FROM subjects s
        WHERE s.studentId = $studentId
        ORDER BY s.isArchived ASC, s.semesterNumber DESC, s.sortOrder ASC, s.subjectId ASC");
    while ($subQ && ($row = mysqli_fetch_assoc($subQ))) {
        $sid = (int) $row['subjectId'];
        $semNum = (int) $row['semesterNumber'];
        $item = [
            'subjectId' => $sid,
            'code' => trim((string) ($row['subjectCode'] ?: '')),
            'name' => (string) $row['subjectName'],
            'semesterNumber' => $semNum,
            'semKey' => 'Y' . (intdiv($semNum - 1, 2) + 1) . 'S' . ((($semNum - 1) % 2) + 1),
            'semLabel' => sem_formatLabel($semNum),
            'isArchived' => (bool) $row['isArchived'],
            'taskCount' => (int) $row['taskCount'],
            'fileCount' => (int) $row['fileCount'],
            'ciCount' => (int) $row['ciCount'],
            'specCount' => (int) $row['specCount'],
            'slideCount' => (int) $row['slideCount'],
        ];
        $subMap[$sid] = $item;
        if ($item['isArchived']) {
            $archivedSubjects[] = $item;
        } else {
            $activeSubjects[] = $item;
        }
    }

    // Course files grouped by subjectId
    $filesBySub = [];
    $cfQ = mysqli_query($conn, "SELECT fileId, subjectId, fileName, fileRole, sourceUrl FROM course_files WHERE studentId = $studentId ORDER BY FIELD(fileRole,'ci','guideline','tutorial','slide'), fileId ASC");
    while ($cfQ && ($cf = mysqli_fetch_assoc($cfQ))) {
        $filesBySub[(int) $cf['subjectId']][] = [
            'fileId' => (int) $cf['fileId'],
            'fileName' => $cf['fileName'],
            'fileRole' => $cf['fileRole'],
            'tag' => '[' . strtoupper($cf['fileRole']) . '] ' . $cf['fileName'],
            'sourceUrl' => $cf['sourceUrl'] ?: '',
        ];
    }

    // Checklists grouped by taskId
    $checksByTask = [];
    $chkQ = mysqli_query($conn, "SELECT c.taskId, ci.itemId, ci.description, ci.isCompleted
        FROM checklists c
        JOIN checklist_items ci ON ci.checklistId = c.checklistId
        JOIN academic_tasks t ON t.taskId = c.taskId
        WHERE t.studentId = $studentId
        ORDER BY ci.sortOrder ASC, ci.itemId ASC");
    while ($chkQ && ($ck = mysqli_fetch_assoc($chkQ))) {
        $checksByTask[(int) $ck['taskId']][] = [
            'itemId' => (int) $ck['itemId'],
            'text' => $ck['description'],
            'done' => (bool) $ck['isCompleted'],
        ];
    }

    // Active Tasks
    $tasks = [];
    $todayTs = strtotime(date('Y-m-d'));
    $tQ = mysqli_query($conn, "SELECT t.*, s.subjectCode, s.subjectName
        FROM academic_tasks t
        JOIN subjects s ON s.subjectId = t.subjectId
        WHERE t.studentId = $studentId AND s.isArchived = 0
        ORDER BY (t.dueDate IS NULL) ASC, t.dueDate ASC, t.taskId DESC");
    while ($tQ && ($t = mysqli_fetch_assoc($tQ))) {
        $tid = (int) $t['taskId'];
        $sid = (int) $t['subjectId'];
        $due = $t['dueDate'];
        $urgency = 'u-later';
        $dueLabel = 'No deadline';
        if ($due) {
            $days = (int) floor((strtotime($due) - $todayTs) / 86400);
            if ((int) $t['progress'] >= 100 || strcasecmp($t['status'], 'Completed') === 0) {
                $urgency = 'u-later';
                $dueLabel = 'Done · ' . $due;
            } elseif ($days < 0) {
                $urgency = 'u-crit';
                $dueLabel = abs($days) . 'd overdue';
            } elseif ($days <= 3) {
                $urgency = 'u-crit';
                $dueLabel = $days === 0 ? 'Due today' : "{$days}d left";
            } elseif ($days <= 7) {
                $urgency = 'u-soon';
                $dueLabel = "{$days}d left";
            } else {
                $urgency = 'u-later';
                $dueLabel = $due;
            }
        }
        $tasks[] = [
            'taskId' => $tid,
            'subjectId' => $sid,
            'code' => trim((string) ($t['subjectCode'] ?: 'COURSE')),
            'course' => (string) $t['subjectName'],
            'title' => (string) $t['title'],
            'description' => (string) ($t['description'] ?? ''),
            'taskType' => (string) $t['taskType'],
            'dueDate' => $due,
            'dueLabel' => $dueLabel,
            'urgency' => $urgency,
            'status' => (string) $t['status'],
            'progress' => (int) $t['progress'],
            'checklist' => $checksByTask[$tid] ?? [],
            'attachments' => array_slice($filesBySub[$sid] ?? [], 0, 6),
        ];
    }

    // Fruits
    $fruits = [];
    $fQ = mysqli_query($conn, "SELECT sf.*, s.subjectCode, s.subjectName, s.semesterNumber, t.title AS taskTitle
        FROM subject_fruits sf
        JOIN subjects s ON s.subjectId = sf.subjectId
        LEFT JOIN academic_tasks t ON t.taskId = sf.taskId
        WHERE sf.studentId = $studentId
        ORDER BY sf.fruitId DESC");
    $idx = 1;
    while ($fQ && ($f = mysqli_fetch_assoc($fQ))) {
        $semNum = (int) $f['semesterNumber'];
        $fruits[] = [
            'id' => 'f_' . $f['fruitId'],
            'fruitId' => (int) $f['fruitId'],
            'num' => str_pad((string) $idx++, 2, '0', STR_PAD_LEFT),
            'species' => 'Golden Lantern Pod',
            'semKey' => 'Y' . (intdiv($semNum - 1, 2) + 1) . 'S' . ((($semNum - 1) % 2) + 1),
            'semLabel' => 'Y' . (intdiv($semNum - 1, 2) + 1) . ' · S' . ((($semNum - 1) % 2) + 1),
            'course' => trim((string) ($f['subjectCode'] ?: $f['subjectName'])),
            'subjectId' => (int) $f['subjectId'],
            'taskId' => $f['taskId'] ? (int) $f['taskId'] : null,
            'title' => $f['taskTitle'] ?: 'Focus Harvest',
            'duration' => (int) $f['sessionLengthMinutes'],
            'xp' => 25,
            'date' => substr((string) $f['createdAt'], 0, 10),
            'steps' => [$f['note'] ?: 'Completed focused study session'],
        ];
    }

    // Extension Sync timing (1-week recommended interval)
    $lastFileTime = null;
    $lastTaskTime = null;
    $r1 = mysqli_query($conn, "SELECT MAX(createdAt) AS latest FROM course_files WHERE studentId = $studentId");
    if ($r1 && ($row1 = mysqli_fetch_assoc($r1))) $lastFileTime = $row1['latest'];
    $r2 = mysqli_query($conn, "SELECT MAX(createdAt) AS latest FROM academic_tasks WHERE studentId = $studentId AND externalEventUid IS NOT NULL");
    if ($r2 && ($row2 = mysqli_fetch_assoc($r2))) $lastTaskTime = $row2['latest'];
    $lastSyncAt = ($lastFileTime && $lastTaskTime)
        ? (strtotime($lastFileTime) >= strtotime($lastTaskTime) ? $lastFileTime : $lastTaskTime)
        : ($lastFileTime ?: $lastTaskTime);

    $daysSinceSync = $lastSyncAt ? max(0, (int) floor((time() - strtotime($lastSyncAt)) / 86400)) : null;
    $nextRec = $lastSyncAt ? date('Y-m-d', strtotime($lastSyncAt) + 7 * 86400) : null;

    echo json_encode([
        'ok' => true,
        'student' => [
            'studentId' => $studentId,
            'name' => $stu['name'],
            'email' => $stu['email'],
            'totalXp' => $totalXp,
            'level' => $level,
            'currentSemester' => $currentSem,
            'semesterLabel' => sem_formatLabel($currentSem),
        ],
        'subjects' => $activeSubjects,
        'archivedSubjects' => $archivedSubjects,
        'tasks' => $tasks,
        'fruits' => $fruits,
        'sync' => [
            'lastSyncAt' => $lastSyncAt,
            'daysSinceSync' => $daysSinceSync,
            'nextRecommendedAt' => $nextRec,
            'needsSync' => ($daysSinceSync === null || $daysSinceSync >= 7),
        ],
        'saveTokens' => startsmart_isTokenSaverEnabled(),
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'add_check' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $taskId = (int) ($input['taskId'] ?? 0);
    $text = trim((string) ($input['text'] ?? ''));
    if ($taskId <= 0 || $text === '') {
        echo json_encode(['ok' => false, 'error' => 'Missing taskId or text']);
        exit;
    }
    $clRes = mysqli_query($conn, "SELECT checklistId FROM checklists WHERE taskId = $taskId LIMIT 1");
    if ($clRes && ($row = mysqli_fetch_assoc($clRes))) {
        $checklistId = (int) $row['checklistId'];
    } else {
        $insC = mysqli_prepare($conn, 'INSERT INTO checklists (taskId, isAccepted) VALUES (?, 1)');
        mysqli_stmt_bind_param($insC, 'i', $taskId);
        mysqli_stmt_execute($insC);
        $checklistId = (int) mysqli_insert_id($conn);
        mysqli_stmt_close($insC);
    }
    $ordRes = mysqli_query($conn, "SELECT COALESCE(MAX(sortOrder), 0) + 1 AS nextOrd FROM checklist_items WHERE checklistId = $checklistId");
    $nextOrd = ($ordRes && ($or = mysqli_fetch_assoc($ordRes))) ? (int) $or['nextOrd'] : 1;

    $insI = mysqli_prepare($conn, 'INSERT INTO checklist_items (checklistId, description, isCompleted, sortOrder) VALUES (?, ?, 0, ?)');
    mysqli_stmt_bind_param($insI, 'isi', $checklistId, $text, $nextOrd);
    mysqli_stmt_execute($insI);
    $itemId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($insI);

    echo json_encode(['ok' => true, 'item' => ['itemId' => $itemId, 'text' => $text, 'done' => false]]);
    exit;
}

if ($action === 'toggle_check' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $itemId = (int) ($input['itemId'] ?? 0);
    $taskId = (int) ($input['taskId'] ?? 0);
    if ($itemId <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Missing itemId']);
        exit;
    }
    mysqli_query($conn, "UPDATE checklist_items SET isCompleted = IF(isCompleted = 1, 0, 1) WHERE itemId = $itemId");
    $progress = 0;
    if ($taskId > 0) {
        $pRes = mysqli_query($conn, "SELECT COUNT(*) AS tot, SUM(ci.isCompleted) AS done
            FROM checklist_items ci JOIN checklists c ON c.checklistId = ci.checklistId
            WHERE c.taskId = $taskId");
        if ($pRes && ($pr = mysqli_fetch_assoc($pRes)) && (int) $pr['tot'] > 0) {
            $progress = (int) round(((int) $pr['done'] / (int) $pr['tot']) * 100);
            $status = $progress >= 100 ? 'Completed' : ($progress > 0 ? 'In Progress' : 'Pending');
            $updT = mysqli_prepare($conn, 'UPDATE academic_tasks SET progress = ?, status = ? WHERE taskId = ? AND studentId = ?');
            mysqli_stmt_bind_param($updT, 'isii', $progress, $status, $taskId, $studentId);
            mysqli_stmt_execute($updT);
            mysqli_stmt_close($updT);
        }
    }
    echo json_encode(['ok' => true, 'progress' => $progress]);
    exit;
}

if ($action === 'harvest_fruit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $taskId = (int) ($input['taskId'] ?? 0);
    $subjectId = (int) ($input['subjectId'] ?? 0);
    $minutes = max(1, (int) ($input['duration'] ?? 2));
    $note = trim((string) ($input['note'] ?? 'Completed focus session'));

    if ($subjectId <= 0 && $taskId > 0) {
        $r = mysqli_query($conn, "SELECT subjectId FROM academic_tasks WHERE taskId = $taskId AND studentId = $studentId LIMIT 1");
        if ($r && ($row = mysqli_fetch_assoc($r))) {
            $subjectId = (int) $row['subjectId'];
        }
    }
    if ($subjectId <= 0) {
        $r = mysqli_query($conn, "SELECT subjectId FROM subjects WHERE studentId = $studentId AND isArchived = 0 LIMIT 1");
        if ($r && ($row = mysqli_fetch_assoc($r))) {
            $subjectId = (int) $row['subjectId'];
        }
    }
    if ($subjectId <= 0) {
        echo json_encode(['ok' => false, 'error' => 'No active subject found']);
        exit;
    }

    $taskIdParam = $taskId > 0 ? $taskId : null;
    $ins = mysqli_prepare($conn, "INSERT INTO subject_fruits (studentId, subjectId, taskId, fruitType, sessionLengthMinutes, note) VALUES (?, ?, ?, 'lantern', ?, ?)");
    mysqli_stmt_bind_param($ins, 'iiiis', $studentId, $subjectId, $taskIdParam, $minutes, $note);
    mysqli_stmt_execute($ins);
    $fruitId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($ins);

    mysqli_query($conn, "UPDATE students SET totalXp = totalXp + 25 WHERE studentId = $studentId");
    echo json_encode(['ok' => true, 'fruitId' => $fruitId, 'xpAdded' => 25]);
    exit;
}

if ($action === 'archive_action' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $subjectId = (int) ($input['subjectId'] ?? 0);
    $op = $input['op'] ?? '';
    if ($subjectId <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Missing subjectId']);
        exit;
    }
    if ($op === 'restore') {
        $st = mysqli_prepare($conn, 'UPDATE subjects SET isArchived = 0 WHERE subjectId = ? AND studentId = ?');
        mysqli_stmt_bind_param($st, 'ii', $subjectId, $studentId);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'delete') {
        $st = mysqli_prepare($conn, 'DELETE FROM subjects WHERE subjectId = ? AND studentId = ? AND isArchived = 1');
        mysqli_stmt_bind_param($st, 'ii', $subjectId, $studentId);
        mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        echo json_encode(['ok' => true]);
        exit;
    }
    echo json_encode(['ok' => false, 'error' => 'Unknown op']);
    exit;
}

if ($action === 'toggle_token_saver' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $enabled = !empty($input['enabled']);
    startsmart_setTokenSaverEnabled($enabled);
    echo json_encode(['ok' => true, 'saveTokens' => startsmart_isTokenSaverEnabled()]);
    exit;
}

if ($action === 'create_task' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim((string) ($input['title'] ?? ''));
    $subjectId = (int) ($input['subjectId'] ?? 0);
    $dueDate = trim((string) ($input['dueDate'] ?? ''));
    $taskType = trim((string) ($input['taskType'] ?? 'Individual Assignment'));
    if ($title === '' || $subjectId <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Missing title or subjectId']);
        exit;
    }
    $dueParam = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate) ? $dueDate : null;
    $desc = 'Planted from StartSmart Garden.';
    $ins = mysqli_prepare($conn, "INSERT INTO academic_tasks (studentId, subjectId, title, description, taskType, dueDate, status, progress) VALUES (?, ?, ?, ?, ?, ?, 'Pending', 0)");
    mysqli_stmt_bind_param($ins, 'iissss', $studentId, $subjectId, $title, $desc, $taskType, $dueParam);
    mysqli_stmt_execute($ins);
    $newTaskId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($ins);

    // Seed an initial 2-min starter step
    $insC = mysqli_prepare($conn, 'INSERT INTO checklists (taskId, isAccepted) VALUES (?, 1)');
    mysqli_stmt_bind_param($insC, 'i', $newTaskId);
    mysqli_stmt_execute($insC);
    $clId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($insC);

    $seedStep = 'Write what done looks like (2m)';
    $insI = mysqli_prepare($conn, 'INSERT INTO checklist_items (checklistId, description, isCompleted, sortOrder) VALUES (?, ?, 0, 1)');
    mysqli_stmt_bind_param($insI, 'is', $clId, $seedStep);
    mysqli_stmt_execute($insI);
    mysqli_stmt_close($insI);

    echo json_encode(['ok' => true, 'taskId' => $newTaskId]);
    exit;
}

if ($action === 'ai_chat' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $taskId = (int) ($input['taskId'] ?? 0);
    $message = trim((string) ($input['message'] ?? ''));
    if ($message === '') {
        echo json_encode(['ok' => false, 'error' => 'Empty message']);
        exit;
    }
    $taskContext = '';
    if ($taskId > 0) {
        $tr = mysqli_query($conn, "SELECT t.title, t.description, t.taskType, t.dueDate, s.subjectCode, s.subjectName
            FROM academic_tasks t JOIN subjects s ON s.subjectId = t.subjectId
            WHERE t.taskId = $taskId AND t.studentId = $studentId LIMIT 1");
        if ($tr && ($row = mysqli_fetch_assoc($tr))) {
            $taskContext = "Course: {$row['subjectCode']} {$row['subjectName']}\nTask: {$row['title']} ({$row['taskType']}, Due: " . ($row['dueDate'] ?: 'N/A') . ")\nGuidelines/Details:\n" . substr((string) $row['description'], 0, 2200);
        }
    }
    $sys = "You are StartSmart's anti-procrastination study coach. Give concise, actionable advice based on the student's attached task guidelines. Return ONLY valid JSON: {\"reply\":\"1-2 sentence encouragement/answer\",\"steps\":[\"Concrete micro-step 1 (2m)\",\"Step 2\",\"Step 3\"]}.";
    $userPrompt = ($taskContext !== '' ? $taskContext . "\n\n" : '') . "Student message: " . $message;
    $saveTokensOn = startsmart_isTokenSaverEnabled();
    $raw = $saveTokensOn ? null : us005_us009_callLLM($sys, $userPrompt, null);
    $reply = $saveTokensOn
        ? '[Save Tokens Mode ON · 0 AI tokens used] Start with one tiny 2-minute step from your attached task guidelines below.'
        : 'Start with one tiny 2-minute action so momentum takes over.';
    $steps = ['Open the task specification PDF and highlight 1 requirement', 'Write a 3-bullet outline or create the starter file', 'Complete a 2-minute focus seed and harvest a fruit'];
    if ($raw && preg_match('/\{[\s\S]*\}/', $raw, $m)) {
        $parsed = json_decode($m[0], true);
        if (is_array($parsed)) {
            if (!empty($parsed['reply'])) $reply = (string) $parsed['reply'];
            if (!empty($parsed['steps']) && is_array($parsed['steps'])) {
                $steps = array_values(array_slice(array_map('strval', $parsed['steps']), 0, 4));
            }
        }
    }
    echo json_encode(['ok' => true, 'reply' => $reply, 'steps' => $steps]);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Invalid action']);
