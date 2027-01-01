<?php
session_start();
include '../config/database.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$selectedSubjectId = isset($_GET['subject_id']) ? (int) $_GET['subject_id'] : 0;
$viewTaskId = isset($_GET['task_id']) ? (int) $_GET['task_id'] : 0;

// Fetch all subjects belonging to the student
$subjectsQuery = mysqli_query($conn, "SELECT * FROM subjects WHERE studentId = $studentId ORDER BY semesterNumber, sortOrder, subjectName");
$subjects = [];
while ($row = mysqli_fetch_assoc($subjectsQuery)) {
    $subjects[] = $row;
}

// If no subject selected and subjects exist, default to the first one
if ($selectedSubjectId === 0 && count($subjects) > 0) {
    $selectedSubjectId = (int) $subjects[0]['subjectId'];
}

// Fetch tasks for the selected subject
$tasks = [];
$selectedSubject = null;
if ($selectedSubjectId > 0) {
    foreach ($subjects as $s) {
        if ((int) $s['subjectId'] === $selectedSubjectId) {
            $selectedSubject = $s;
            break;
        }
    }

    $tasksQuery = mysqli_query($conn, "SELECT t.*, 
        (SELECT COUNT(*) FROM focus_sessions fs WHERE fs.taskId = t.taskId) as sessionCount,
        (SELECT MAX(fs.createdAt) FROM focus_sessions fs WHERE fs.taskId = t.taskId) as lastSessionDate
        FROM academic_tasks t 
        WHERE t.subjectId = $selectedSubjectId AND t.studentId = $studentId 
        ORDER BY t.createdAt DESC, t.taskId DESC");
    
    if ($tasksQuery) {
        while ($t = mysqli_fetch_assoc($tasksQuery)) {
            $tasks[] = $t;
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
</head>
<body>
    <header class="navbar">
        <a class="brand" href="home.php">🚀 StartSmart</a>
        <nav>
            <a href="home.php">Home</a>
            <a href="create_task.php">New Task</a>
            <a href="task_history.php" class="active">Task History</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <section class="hero">
            <h1>📖 Academic Task History</h1>
            <p>Access your saved conversations, checklists, and study milestones by subject.</p>
        </section>

        <!-- Subject Selector Tabs -->
        <?php if (count($subjects) === 0): ?>
            <div class="card">
                <p class="empty">No subjects found. Please add subjects from the home page first.</p>
                <div class="btn-row">
                    <a class="btn" href="home.php">+ Add Subject</a>
                </div>
            </div>
        <?php else: ?>
            <div class="history-subject-nav">
                <?php foreach ($subjects as $s): ?>
                    <a href="task_history.php?subject_id=<?php echo $s['subjectId']; ?>" 
                       class="subject-tab <?php echo ((int)$s['subjectId'] === $selectedSubjectId) ? 'active' : ''; ?>">
                        📚 <?php echo htmlspecialchars($s['subjectName']); ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if ($selectedSubject): ?>
                <div class="subject-header-banner">
                    <div>
                        <h2><?php echo htmlspecialchars($selectedSubject['subjectName']); ?></h2>
                        <span class="note">Semester <?php echo (int) $selectedSubject['semesterNumber']; ?> · <?php echo count($tasks); ?> Tasks</span>
                    </div>
                    <a class="btn btn-small" href="create_task.php">+ New Task for Subject</a>
                </div>
            <?php endif; ?>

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
                <!-- Task List View for Subject (US016 Step 1 & 2) -->
                <section class="card">
                    <div class="section-head">
                        <h3>Tasks for <?php echo htmlspecialchars($selectedSubject['subjectName'] ?? ''); ?></h3>
                    </div>

                    <?php if (count($tasks) === 0): ?>
                        <div class="empty-state">
                            <p class="empty">No tasks have been created under this subject yet.</p>
                            <a class="btn btn-small" href="create_task.php?subject_id=<?php echo $selectedSubjectId; ?>">+ Add Task</a>
                        </div>
                    <?php else: ?>
                        <div class="history-task-list">
                            <?php foreach ($tasks as $t): ?>
                                <?php 
                                    $typeSlug = strtolower(str_replace(' ', '-', $t['taskType']));
                                    $activityDate = $t['lastSessionDate'] ?: $t['createdAt'];
                                ?>
                                <a class="history-task-item" href="task_history.php?subject_id=<?php echo $selectedSubjectId; ?>&task_id=<?php echo $t['taskId']; ?>">
                                    <div class="task-info">
                                        <div class="task-title-row">
                                            <strong><?php echo htmlspecialchars($t['title']); ?></strong>
                                            <span class="badge badge-<?php echo $typeSlug; ?>"><?php echo htmlspecialchars($t['taskType']); ?></span>
                                        </div>
                                        <div class="task-meta-sub">
                                            <span>Progress: <?php echo (int) $t['progress']; ?>%</span> · 
                                            <span><?php echo (int) $t['sessionCount']; ?> focus session(s)</span> · 
                                            <span>Last activity: <?php echo htmlspecialchars(substr($activityDate, 0, 10)); ?></span>
                                        </div>
                                    </div>
                                    <div class="task-action-view">
                                        <span class="btn-ghost btn-small">View History →</span>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
