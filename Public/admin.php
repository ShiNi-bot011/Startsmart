<?php
// US018 - View System Dashboard (Admin)
include '../config/database.php';
include '../config/admin_guard.php';

function scalar($conn, string $sql): int
{
    try {
        $res = mysqli_query($conn, $sql);
        if ($res && ($row = mysqli_fetch_row($res))) {
            return (int) $row[0];
        }
    } catch (mysqli_sql_exception $ex) {
        // table/column may not exist yet - show 0 instead of crashing
    }
    return 0;
}

$stats = [
    'students'      => scalar($conn, "SELECT COUNT(*) FROM students WHERE role = 'student'"),
    'admins'        => scalar($conn, "SELECT COUNT(*) FROM students WHERE role = 'admin'"),
    'newWeek'       => scalar($conn, "SELECT COUNT(*) FROM students WHERE role = 'student' AND createdAt >= (NOW() - INTERVAL 7 DAY)"),
    'subjects'      => scalar($conn, 'SELECT COUNT(*) FROM subjects'),
    'tasks'         => scalar($conn, 'SELECT COUNT(*) FROM academic_tasks'),
    'tasksDone'     => scalar($conn, "SELECT COUNT(*) FROM academic_tasks WHERE status = 'Completed' OR progress = 100"),
    'sessions'      => scalar($conn, 'SELECT COUNT(*) FROM focus_sessions'),
];
$stats['tasksOpen'] = $stats['tasks'] - $stats['tasksDone'];

$recent = [];
try {
    $res = mysqli_query($conn, "SELECT studentId, name, email, createdAt FROM students WHERE role = 'student' ORDER BY createdAt DESC LIMIT 5");
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $recent[] = $row;
    }
} catch (mysqli_sql_exception $ex) {
    $recent = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Dashboard - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php echo adminNav('dashboard'); ?>

    <main class="container">
        <h1>Admin Dashboard</h1>
        <p class="tagline">Signed in as <?php echo e($admin['name']); ?>.</p>

        <div class="admin-stats">
            <div class="admin-stat"><div class="num"><?php echo $stats['students']; ?></div><div class="lbl">Students</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['admins']; ?></div><div class="lbl">Admins</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['newWeek']; ?></div><div class="lbl">New students (7 days)</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['subjects']; ?></div><div class="lbl">Subjects</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['tasks']; ?></div><div class="lbl">Total tasks</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['tasksDone']; ?></div><div class="lbl">Tasks completed</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['tasksOpen']; ?></div><div class="lbl">Tasks in progress</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['sessions']; ?></div><div class="lbl">Focus sessions</div></div>
        </div>

        <section class="card">
            <div class="btn-row" style="justify-content:space-between;">
                <h2 style="margin:0;">Recent Registrations</h2>
                <a class="btn btn-ghost btn-small" href="admin_accounts.php">Manage all accounts</a>
            </div>
            <div class="table-wrap" style="margin-top:12px;">
                <table class="admin-table">
                    <thead><tr><th>Name</th><th>Email</th><th>Joined</th></tr></thead>
                    <tbody>
                    <?php if (!$recent): ?>
                        <tr><td colspan="3">No student accounts yet.</td></tr>
                    <?php else: foreach ($recent as $u): ?>
                        <tr>
                            <td><?php echo e($u['name']); ?></td>
                            <td><?php echo e($u['email']); ?></td>
                            <td><?php echo e(substr($u['createdAt'], 0, 10)); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
