<?php
session_start();
include '../config/database.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];

// Determine last extension sync / generation / check time from synced tasks & course files
$lastFileTime = null;
$lastTaskTime = null;

$q1 = mysqli_query($conn, "SELECT MAX(createdAt) AS latest FROM course_files WHERE studentId = $studentId");
if ($q1 && ($r1 = mysqli_fetch_assoc($q1))) {
    $lastFileTime = $r1['latest'];
}

$q2 = mysqli_query($conn, "SELECT MAX(createdAt) AS latest FROM academic_tasks WHERE studentId = $studentId AND externalEventUid IS NOT NULL");
if ($q2 && ($r2 = mysqli_fetch_assoc($q2))) {
    $lastTaskTime = $r2['latest'];
}

$lastSyncAt = null;
if ($lastFileTime && $lastTaskTime) {
    $lastSyncAt = (strtotime($lastFileTime) >= strtotime($lastTaskTime)) ? $lastFileTime : $lastTaskTime;
} else {
    $lastSyncAt = $lastFileTime ?: $lastTaskTime;
}

$daysSinceSync = null;
$nextRecommendedAt = null;
$needsSync = true;
if ($lastSyncAt) {
    $syncTs = strtotime($lastSyncAt);
    $daysSinceSync = max(0, (int) floor((time() - $syncTs) / 86400));
    $nextRecommendedAt = date('Y-m-d H:i', $syncTs + (7 * 86400));
    $needsSync = ($daysSinceSync >= 7);
}

// Per-subject summary (active semester courses)
$subjects = [];
$subQ = mysqli_query($conn, "SELECT s.subjectId, s.subjectCode, s.subjectName, s.semesterNumber,
    (SELECT COUNT(*) FROM course_files cf WHERE cf.subjectId = s.subjectId AND cf.studentId = $studentId AND cf.fileRole = 'ci') AS ciCount,
    (SELECT COUNT(*) FROM course_files cf WHERE cf.subjectId = s.subjectId AND cf.studentId = $studentId AND cf.fileRole = 'guideline') AS specCount,
    (SELECT COUNT(*) FROM course_files cf WHERE cf.subjectId = s.subjectId AND cf.studentId = $studentId AND cf.fileRole IN ('tutorial', 'slide')) AS studyCount,
    (SELECT COUNT(*) FROM academic_tasks t WHERE t.subjectId = s.subjectId AND t.studentId = $studentId AND t.externalEventUid IS NOT NULL) AS syncedTaskCount,
    (SELECT MAX(t.createdAt) FROM academic_tasks t WHERE t.subjectId = s.subjectId AND t.studentId = $studentId AND t.externalEventUid IS NOT NULL) AS lastCourseSync
    FROM subjects s
    WHERE s.studentId = $studentId AND s.isArchived = 0
    ORDER BY s.sortOrder ASC, s.subjectCode ASC, s.subjectId ASC");
if ($subQ) {
    while ($row = mysqli_fetch_assoc($subQ)) {
        $subjects[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Extension Sync - StartSmart</title>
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
            <a href="task_history.php">Task History</a>
            <a href="extension_sync.php" class="active">Extension Sync</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <section class="hero">
            <h1>🧩 e-Learning Web Extension Sync</h1>
            <p>Replaced the old calendar import with live UTM e-Learning scanning for courses, CIs, project specs, slides, and deadlines.</p>
        </section>

        <!-- Last Check & 1-Week Interval Status -->
        <section class="card" style="border-left: 5px solid <?php echo $needsSync ? '#d97706' : '#2f6f4e'; ?>; margin-bottom:20px;">
            <div class="section-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                <div>
                    <h2 style="margin:0;">Sync &amp; Check Status</h2>
                    <p class="note" style="margin-top:6px;">
                        <?php if ($lastSyncAt): ?>
                            Last synced / generated: <strong><?php echo htmlspecialchars($lastSyncAt); ?></strong>
                            (<?php echo $daysSinceSync === 0 ? 'today' : "{$daysSinceSync} day(s) ago"; ?>)
                            · Next recommended check: <strong><?php echo htmlspecialchars($nextRecommendedAt); ?></strong>
                        <?php else: ?>
                            No extension sync recorded yet.
                        <?php endif; ?>
                    </p>
                </div>
                <span class="badge" style="background:<?php echo $needsSync ? '#fef3c7' : '#dcfce7'; ?>; color:<?php echo $needsSync ? '#92400e' : '#166534'; ?>; padding:6px 12px;">
                    <?php echo $needsSync ? '⏰ Weekly Check Due (7-day interval)' : '✅ Up to Date (Weekly Interval)'; ?>
                </span>
            </div>
            <p class="note" style="margin-top:10px;">
                <strong>Recommended Interval:</strong> Run the StartSmart Chrome Extension <strong>once every 1 week (7 days)</strong> to catch newly posted quizzes, updated assignments, and Google Drive lecture slides without overloading UTM e-Learning.
            </p>
        </section>

        <!-- How to Run the Chrome Extension -->
        <section class="card" style="margin-bottom:20px;">
            <h2>How to Sync Now</h2>
            <ol style="margin:12px 0 16px 20px; line-height:1.7;">
                <li>Open <a href="https://elearning.utm.my/26271/my/courses.php" target="_blank" rel="noopener">UTM e-Learning → My Courses</a> while logged in.</li>
                <li>Click the <strong>StartSmart Chrome Extension</strong> icon in your browser toolbar.</li>
                <li>Click <strong>Sync All Courses</strong> — duplicate files are automatically skipped, and new CIs / Project Specifications are parsed into tasks.</li>
            </ol>
            <div class="btn-row">
                <a class="btn" href="https://elearning.utm.my/26271/my/courses.php" target="_blank" rel="noopener">Open UTM e-Learning ↗</a>
                <a class="btn btn-ghost" href="task_history.php">View Tasks by Subject</a>
            </div>
        </section>

        <!-- Active Courses Sync Summary -->
        <section class="card">
            <h2>Active Semester Sync Audit (<?php echo count($subjects); ?> Courses)</h2>
            <?php if (empty($subjects)): ?>
                <p class="empty">No active semester courses synced yet.</p>
            <?php else: ?>
                <div class="history-task-list" style="margin-top:12px;">
                    <?php foreach ($subjects as $s): ?>
                        <div class="history-task-item" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                            <div>
                                <strong><?php echo htmlspecialchars(($s['subjectCode'] ? $s['subjectCode'] . ' · ' : '') . $s['subjectName']); ?></strong>
                                <div class="task-meta-sub" style="margin-top:4px;">
                                    CI: <strong><?php echo (int) $s['ciCount']; ?></strong> ·
                                    Project Specs: <strong><?php echo (int) $s['specCount']; ?></strong> ·
                                    Slides/Tutorials: <strong><?php echo (int) $s['studyCount']; ?></strong> ·
                                    Synced Tasks: <strong><?php echo (int) $s['syncedTaskCount']; ?></strong>
                                </div>
                            </div>
                            <span class="note">
                                Last check: <?php echo $s['lastCourseSync'] ? htmlspecialchars(substr($s['lastCourseSync'], 0, 16)) : '—'; ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
