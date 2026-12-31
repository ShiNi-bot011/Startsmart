<?php
session_start();
include '../config/database.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$viewMode = ($_GET['view'] ?? 'active') === 'archived' ? 'archived' : 'active';
$selectedSubjectId = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
$viewTaskId = isset($_GET['task_id']) ? (int) $_GET['task_id'] : 0;
$flashMsg = '';

// Handle POST actions for Archived Courses (Delete or Restore)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['delete_archived_subject_id'])) {
        $delSid = (int) $_POST['delete_archived_subject_id'];
        $delStmt = mysqli_prepare($conn, 'DELETE FROM subjects WHERE subjectId = ? AND studentId = ? AND isArchived = 1');
        mysqli_stmt_bind_param($delStmt, 'ii', $delSid, $studentId);
        mysqli_stmt_execute($delStmt);
        $affected = mysqli_stmt_affected_rows($delStmt);
        mysqli_stmt_close($delStmt);

        if ($affected > 0) {
            $dir = __DIR__ . "/../storage/course_files/{$studentId}/{$delSid}";
            if (is_dir($dir)) {
                foreach (glob($dir . '/*') ?: [] as $f) {
                    if (is_file($f)) {
                        @unlink($f);
                    }
                }
                @rmdir($dir);
            }
            $flashMsg = 'Archived course and its tasks/files were removed.';
        }
        $selectedSubjectId = 0;
        $viewMode = 'archived';
    } elseif (isset($_POST['restore_subject_id'])) {
        $resSid = (int) $_POST['restore_subject_id'];
        $resStmt = mysqli_prepare($conn, 'UPDATE subjects SET isArchived = 0 WHERE subjectId = ? AND studentId = ?');
        mysqli_stmt_bind_param($resStmt, 'ii', $resSid, $studentId);
        mysqli_stmt_execute($resStmt);
        mysqli_stmt_close($resStmt);
        $flashMsg = 'Course restored to active tasks.';
        $viewMode = 'active';
        $selectedSubjectId = 0;
    }
}

// Fetch all subjects belonging to the student, split into Active vs Archived
$subjectsQuery = mysqli_query($conn, "SELECT s.*,
    (SELECT COUNT(*) FROM academic_tasks t WHERE t.subjectId = s.subjectId AND t.studentId = $studentId) AS taskCount,
    (SELECT COUNT(*) FROM course_files cf WHERE cf.subjectId = s.subjectId AND cf.studentId = $studentId) AS fileCount
    FROM subjects s
    WHERE s.studentId = $studentId
    ORDER BY s.isArchived ASC, s.semesterNumber DESC, s.sortOrder ASC, s.subjectName ASC");
$activeSubjects = [];
$archivedSubjects = [];
$allSubjectsMap = [];
while ($row = mysqli_fetch_assoc($subjectsQuery)) {
    $allSubjectsMap[(int) $row['subjectId']] = $row;
    if (!empty($row['isArchived'])) {
        $archivedSubjects[] = $row;
    } else {
        $activeSubjects[] = $row;
    }
}

$subjects = ($viewMode === 'archived') ? $archivedSubjects : $activeSubjects;

// Determine which subjects to display in the grouped task view
$selectedSubject = ($selectedSubjectId > 0 && isset($allSubjectsMap[$selectedSubjectId])) ? $allSubjectsMap[$selectedSubjectId] : null;
$displaySubjects = $selectedSubject ? [$selectedSubject] : $subjects;

// Fetch tasks grouped by subjectId
$tasksBySubject = [];
if (!empty($displaySubjects)) {
    $ids = array_map(fn($s) => (int) $s['subjectId'], $displaySubjects);
    $idList = implode(',', $ids);
    $tasksQuery = mysqli_query($conn, "SELECT t.*,
        (SELECT COUNT(*) FROM focus_sessions fs WHERE fs.taskId = t.taskId) as sessionCount,
        (SELECT MAX(fs.createdAt) FROM focus_sessions fs WHERE fs.taskId = t.taskId) as lastSessionDate
        FROM academic_tasks t
        WHERE t.subjectId IN ($idList) AND t.studentId = $studentId
        ORDER BY (t.dueDate IS NULL) ASC, t.dueDate ASC, t.createdAt DESC, t.taskId DESC");
    if ($tasksQuery) {
        while ($t = mysqli_fetch_assoc($tasksQuery)) {
            $tasksBySubject[(int) $t['subjectId']][] = $t;
        }
    }
}

// Detail View for a specific task (US016 Step 3 & 4: Restores conversations, checklists, sessions & fruits)
$taskDetail = null;
$checklists = [];
$sessions = [];
$fruits = [];
$conversations = [];

if ($viewTaskId > 0) {
    $taskDetailQuery = mysqli_query($conn, "SELECT t.*, s.subjectName 
        FROM academic_tasks t 
        JOIN subjects s ON t.subjectId = s.subjectId 
        WHERE t.taskId = $viewTaskId AND t.studentId = $studentId");
    $taskDetail = mysqli_fetch_assoc($taskDetailQuery);

    if ($taskDetail) {
        // 1. Checklist Items
        $clQuery = mysqli_query($conn, "SELECT ci.* FROM checklist_items ci 
            JOIN checklists c ON ci.checklistId = c.checklistId 
            WHERE c.taskId = $viewTaskId ORDER BY ci.sortOrder, ci.itemId");
        if ($clQuery) {
            while ($item = mysqli_fetch_assoc($clQuery)) {
                $checklists[] = $item;
            }
        }

        // 2. Focus Sessions & Wrap-ups
        $sessQuery = mysqli_query($conn, "SELECT fs.*, sw.reflection, sw.stepStatus, sw.xpEarned 
            FROM focus_sessions fs 
            LEFT JOIN session_wrapups sw ON fs.sessionId = sw.sessionId 
            WHERE fs.taskId = $viewTaskId ORDER BY fs.sessionId DESC");
        if ($sessQuery) {
            while ($sess = mysqli_fetch_assoc($sessQuery)) {
                $sessions[] = $sess;
            }
        }

        // 3. Fruits Grown
        try {
            $fruitQuery = mysqli_query($conn, "SELECT * FROM subject_fruits WHERE taskId = $viewTaskId ORDER BY fruitId DESC");
            if ($fruitQuery) {
                while ($f = mysqli_fetch_assoc($fruitQuery)) {
                    $fruits[] = $f;
                }
            }
        } catch (Exception $e) {}

        // 4. AI Conversations & Messages (Order preserved: messages in order sent)
        $convQuery = mysqli_query($conn, "SELECT c.conversationId, c.subject, c.createdAt, 
            m.messageId, m.content, m.sender, m.sentAt 
            FROM ai_conversations c 
            LEFT JOIN ai_messages m ON c.conversationId = m.conversationId 
            WHERE c.taskId = $viewTaskId 
            ORDER BY c.conversationId, m.sentAt ASC, m.messageId ASC");
        if ($convQuery) {
            while ($msg = mysqli_fetch_assoc($convQuery)) {
                $conversations[] = $msg;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Task History - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
</head>
<body>
    <header class="navbar">
        <a class="brand" href="home.php">🚀 StartSmart</a>
        <nav>
            <a href="home.php">Home</a>
            <a href="calendar.php">Calendar</a>
            <a href="progress.php">My Forest</a>
            <a href="create_task.php">New Task</a>
            <a href="task_history.php" class="active">Task History</a>
            <a href="extension_sync.php">Extension Sync</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <section class="hero" style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:12px;">
            <div>
                <h1><?php echo $viewMode === 'archived' ? '📦 Archived Courses' : '📋 Tasks by Subject'; ?></h1>
                <p><?php echo $viewMode === 'archived'
                    ? 'Inspect or permanently remove past/archived courses from your workspace.'
                    : 'All active semester tasks grouped by subject, with deadlines, progress, and saved study history.'; ?></p>
            </div>
            <div class="btn-row" style="margin:0;">
                <a class="btn btn-small <?php echo $viewMode === 'active' ? '' : 'btn-ghost'; ?>" href="task_history.php?view=active">
                    📋 Active Tasks (<?php echo count($activeSubjects); ?>)
                </a>
                <a class="btn btn-small <?php echo $viewMode === 'archived' ? '' : 'btn-ghost'; ?>" href="task_history.php?view=archived">
                    📦 Archived Courses (<?php echo count($archivedSubjects); ?>)
                </a>
            </div>
        </section>

        <?php if ($flashMsg !== ''): ?>
            <div class="card" style="border-left:4px solid #3d6b52; padding:12px 16px; margin-bottom:16px; background:#f2f7f4;">
                <?php echo htmlspecialchars($flashMsg); ?>
            </div>
        <?php endif; ?>

        <!-- Subject Filter Pills -->
        <?php if (count($subjects) === 0): ?>
            <div class="card">
                <p class="empty"><?php echo $viewMode === 'archived'
                    ? 'No archived courses found.'
                    : 'No active subjects found for your current semester.'; ?></p>
                <div class="btn-row">
                    <?php if ($viewMode === 'archived'): ?>
                        <a class="btn" href="task_history.php?view=active">← Back to Active Tasks</a>
                    <?php else: ?>
                        <a class="btn" href="home.php">+ Add Subject</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="history-subject-nav">
                <a href="task_history.php?view=<?php echo $viewMode; ?>"
                   class="subject-tab <?php echo ($selectedSubjectId === 0) ? 'active' : ''; ?>">
                    All <?php echo $viewMode === 'archived' ? 'Archived' : 'Active'; ?> Subjects (<?php echo count($subjects); ?>)
                </a>
                <?php foreach ($subjects as $s): ?>
                    <a href="task_history.php?view=<?php echo $viewMode; ?>&subject_id=<?php echo $s['subjectId']; ?>"
                       class="subject-tab <?php echo ((int)$s['subjectId'] === $selectedSubjectId) ? 'active' : ''; ?>">
                        <?php echo htmlspecialchars(($s['subjectCode'] ? $s['subjectCode'] . ' · ' : '') . $s['subjectName']); ?>
                        <small style="opacity:0.75;">(<?php echo (int) $s['taskCount']; ?>)</small>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if ($taskDetail): ?>
                <!-- Task Detail History View -->
                <div class="card detail-history-card">
                    <div class="section-head">
                        <div>
                            <a href="task_history.php?subject_id=<?php echo $selectedSubjectId; ?>" class="back-link">← Back to <?php echo htmlspecialchars($taskDetail['subjectName']); ?> tasks</a>
                            <h2 style="margin-top:6px;"><?php echo htmlspecialchars($taskDetail['title']); ?></h2>
                        </div>
                        <a class="btn btn-small" href="task.php?id=<?php echo $taskDetail['taskId']; ?>">Open Task Workspace</a>
                    </div>

                    <div class="detail-grid" style="margin-top:14px;">
                        <div>
                            <div class="label">Type</div>
                            <div class="value"><span class="badge badge-<?php echo strtolower(str_replace(' ', '-', $taskDetail['taskType'])); ?>"><?php echo htmlspecialchars($taskDetail['taskType']); ?></span></div>
                        </div>
                        <div>
                            <div class="label">Status</div>
                            <div class="value"><?php echo htmlspecialchars($taskDetail['status']); ?> (<?php echo (int) $taskDetail['progress']; ?>%)</div>
                        </div>
                        <div>
                            <div class="label">Due Date</div>
                            <div class="value">📅 <?php echo htmlspecialchars($taskDetail['dueDate'] ?: 'No deadline'); ?></div>
                        </div>
                        <div>
                            <div class="label">Last Activity</div>
                            <div class="value">🕒 <?php echo htmlspecialchars(substr($taskDetail['createdAt'], 0, 16)); ?></div>
                        </div>
                    </div>

                    <!-- Checklist History -->
                    <h3 style="margin-top:24px;">📋 Checklists & Progress</h3>
                    <?php if (count($checklists) === 0): ?>
                        <p class="note">No checklist generated yet for this task.</p>
                    <?php else: ?>
                        <ul class="history-checklist">
                            <?php foreach ($checklists as $item): ?>
                                <li class="<?php echo $item['isCompleted'] ? 'completed' : ''; ?>">
                                    <span><?php echo $item['isCompleted'] ? '✅' : '⬜'; ?></span>
                                    <span><?php echo htmlspecialchars($item['description']); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <!-- Completed Focus Sessions & Wrap-up Notes -->
                    <h3 style="margin-top:24px;">⏱️ Past Sessions & Wrap-up Reflections</h3>
                    <?php if (count($sessions) === 0): ?>
                        <p class="note">No focus sessions recorded yet for this task.</p>
                    <?php else: ?>
                        <div class="history-sessions-list">
                            <?php foreach ($sessions as $s): ?>
                                <div class="session-history-item">
                                    <div class="session-head">
                                        <strong>Session on <?php echo htmlspecialchars(substr($s['startTime'], 0, 16)); ?></strong>
                                        <span class="badge"><?php echo (int) $s['duration']; ?> min</span>
                                    </div>
                                    <?php if (!empty($s['reflection'])): ?>
                                        <p class="session-reflection">“<?php echo htmlspecialchars($s['reflection']); ?>”</p>
                                    <?php endif; ?>
                                    <div class="session-meta">
                                        Status marked: <strong><?php echo htmlspecialchars($s['stepStatus'] ?? 'Completed'); ?></strong> · 
                                        XP Earned: <strong>+<?php echo (int) ($s['xpEarned'] ?? 20); ?> XP</strong>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Fruits Grown for this Task -->
                    <?php if (count($fruits) > 0): ?>
                        <h3 style="margin-top:24px;">🍎 Fruits Grown on Tree</h3>
                        <div class="fruit-row">
                            <?php foreach ($fruits as $fruit): ?>
                                <div class="fruit-bubble" title="<?php echo htmlspecialchars($fruit['note'] ?? 'Session completed'); ?>">
                                    🍎 <small><?php echo (int) $fruit['sessionLengthMinutes']; ?>m</small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- AI Conversation History -->
                    <?php if (count($conversations) > 0): ?>
                        <h3 style="margin-top:24px;">💬 Saved AI Discussions</h3>
                        <div class="conversation-stream">
                            <?php foreach ($conversations as $c): ?>
                                <?php if (!empty($c['content'])): ?>
                                    <div class="chat-bubble <?php echo ($c['sender'] === 'Student' || $c['sender'] === 'user') ? 'user' : 'ai'; ?>">
                                        <div class="sender-name"><?php echo htmlspecialchars($c['sender']); ?> · <small><?php echo htmlspecialchars(substr($c['sentAt'], 11, 5)); ?></small></div>
                                        <p><?php echo nl2br(htmlspecialchars($c['content'])); ?></p>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

            <?php else: ?>
                <!-- Tasks Grouped by Subject View -->
                <?php foreach ($displaySubjects as $subj): ?>
                    <?php
                        $sid = (int) $subj['subjectId'];
                        $subjTasks = $tasksBySubject[$sid] ?? [];
                        $yr = intdiv((int) $subj['semesterNumber'] - 1, 2) + 1;
                        $sm = (((int) $subj['semesterNumber'] - 1) % 2) + 1;
                    ?>
                    <section class="card" style="margin-bottom:20px;">
                        <div class="section-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                            <div>
                                <h3 style="margin:0;">
                                    <?php if (!empty($subj['subjectCode'])): ?>
                                        <span class="badge" style="margin-right:6px;"><?php echo htmlspecialchars($subj['subjectCode']); ?></span>
                                    <?php endif; ?>
                                    <?php echo htmlspecialchars($subj['subjectName']); ?>
                                </h3>
                                <span class="note">
                                    Year <?php echo $yr; ?>, Semester <?php echo $sm; ?> ·
                                    <?php echo count($subjTasks); ?> Task(s) ·
                                    <?php echo (int) $subj['fileCount']; ?> File(s)
                                    <?php if (!empty($subj['isArchived'])): ?> · <strong>Archived</strong><?php endif; ?>
                                </span>
                            </div>
                            <div class="btn-row" style="margin:0;">
                                <?php if (!empty($subj['isArchived'])): ?>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="restore_subject_id" value="<?php echo $sid; ?>">
                                        <button type="submit" class="btn btn-small btn-ghost">↩ Restore</button>
                                    </form>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Permanently remove this archived course and all its tasks/files?');">
                                        <input type="hidden" name="delete_archived_subject_id" value="<?php echo $sid; ?>">
                                        <button type="submit" class="btn btn-small" style="background:#b42318; color:#fff;">🗑 Remove Archived Course</button>
                                    </form>
                                <?php else: ?>
                                    <a class="btn btn-small" href="create_task.php?subject_id=<?php echo $sid; ?>">+ New Task</a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (count($subjTasks) === 0): ?>
                            <div class="empty-state" style="padding:14px 0;">
                                <p class="empty" style="margin:0;">No tasks under this subject yet.</p>
                            </div>
                        <?php else: ?>
                            <div class="history-task-list" style="margin-top:12px;">
                                <?php foreach ($subjTasks as $t): ?>
                                    <?php
                                        $typeSlug = strtolower(str_replace(' ', '-', $t['taskType']));
                                        $prog = (int) $t['progress'];
                                        $due = $t['dueDate'];
                                        $urgencyBorder = '#cbd5e1';
                                        $dueLabel = 'No deadline';
                                        if ($due) {
                                            $daysLeft = (int) floor((strtotime($due) - strtotime(date('Y-m-d'))) / 86400);
                                            if ($prog >= 100 || strcasecmp($t['status'], 'Completed') === 0) {
                                                $urgencyBorder = '#2f6f4e';
                                                $dueLabel = '✅ ' . $due;
                                            } elseif ($daysLeft < 0) {
                                                $urgencyBorder = '#b42318';
                                                $dueLabel = '🔴 Overdue (' . $due . ')';
                                            } elseif ($daysLeft <= 3) {
                                                $urgencyBorder = '#d97706';
                                                $dueLabel = '🟠 Due in ' . $daysLeft . 'd (' . $due . ')';
                                            } elseif ($daysLeft <= 7) {
                                                $urgencyBorder = '#ca8a04';
                                                $dueLabel = '🟡 Due ' . $due;
                                            } else {
                                                $urgencyBorder = '#4d7c5f';
                                                $dueLabel = '📅 ' . $due;
                                            }
                                        }
                                        $statusBg = $prog >= 100 ? '#dcfce7' : ($prog >= 50 ? '#ecfdf5' : '#f1f5f9');
                                        $statusColor = $prog >= 100 ? '#166534' : ($prog >= 50 ? '#1e5631' : '#475569');
                                    ?>
                                    <div class="history-task-item" style="border-left:4px solid <?php echo $urgencyBorder; ?>; display:flex; justify-content:space-between; align-items:center; gap:12px;">
                                        <div class="task-info">
                                            <div class="task-title-row">
                                                <a href="task.php?id=<?php echo $t['taskId']; ?>" style="color:inherit; text-decoration:none;">
                                                    <strong><?php echo htmlspecialchars($t['title']); ?></strong>
                                                </a>
                                                <span class="badge badge-<?php echo $typeSlug; ?>"><?php echo htmlspecialchars($t['taskType']); ?></span>
                                                <span class="badge" style="background:<?php echo $statusBg; ?>; color:<?php echo $statusColor; ?>;"><?php echo htmlspecialchars($t['status']); ?> · <?php echo $prog; ?>%</span>
                                            </div>
                                            <div class="task-meta-sub">
                                                <span><?php echo htmlspecialchars($dueLabel); ?></span> ·
                                                <span><?php echo (int) $t['sessionCount']; ?> focus session(s)</span>
                                            </div>
                                        </div>
                                        <div class="task-action-view" style="display:flex; gap:6px; flex-shrink:0;">
                                            <a class="btn btn-small" href="task.php?id=<?php echo $t['taskId']; ?>">Open Task</a>
                                            <a class="btn-ghost btn-small" href="task_history.php?view=<?php echo $viewMode; ?>&subject_id=<?php echo $sid; ?>&task_id=<?php echo $t['taskId']; ?>">History →</a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
