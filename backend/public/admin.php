<?php
session_start();
include '../config/database.php';

// Must be logged in
if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

// Re-check the role in the database on every load (session alone is not trusted)
$adminId = (int) $_SESSION['studentId'];
$roleStmt = mysqli_prepare($conn, 'SELECT role FROM students WHERE studentId = ? LIMIT 1');
mysqli_stmt_bind_param($roleStmt, 'i', $adminId);
mysqli_stmt_execute($roleStmt);
$roleRow = mysqli_fetch_assoc(mysqli_stmt_get_result($roleStmt));
mysqli_stmt_close($roleStmt);

if (!$roleRow || $roleRow['role'] !== 'admin') {
    http_response_code(403);
    $_SESSION['role'] = $roleRow['role'] ?? 'student';
    header('Location: home.php');
    exit;
}

$stats = ['students' => 0, 'admins' => 0, 'subjects' => 0, 'tasks' => 0];
$res = mysqli_query($conn, "SELECT
    SUM(role = 'student') AS students,
    SUM(role = 'admin') AS admins,
    (SELECT COUNT(*) FROM subjects) AS subjects,
    (SELECT COUNT(*) FROM academic_tasks) AS tasks
    FROM students");
if ($res && ($row = mysqli_fetch_assoc($res))) {
    $stats = array_map('intval', $row);
}

$users = mysqli_query($conn, "SELECT s.studentId, s.name, s.email, s.role, s.createdAt,
        (SELECT COUNT(*) FROM subjects sb WHERE sb.studentId = s.studentId) AS subjectCount,
        (SELECT COUNT(*) FROM academic_tasks t WHERE t.studentId = s.studentId) AS taskCount
    FROM students s
    ORDER BY s.createdAt DESC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header class="navbar">
        <a class="brand" href="admin.php">🚀 StartSmart Admin</a>
        <nav>
            <a href="admin.php">Dashboard</a>
            <a href="home.php">Student View</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <h1>Admin Dashboard</h1>
        <p class="tagline">Signed in as <?php echo htmlspecialchars($_SESSION['studentName'], ENT_QUOTES, 'UTF-8'); ?>.</p>

        <div class="admin-stats">
            <div class="admin-stat"><div class="num"><?php echo $stats['students']; ?></div><div class="lbl">Students</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['admins']; ?></div><div class="lbl">Admins</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['subjects']; ?></div><div class="lbl">Subjects</div></div>
            <div class="admin-stat"><div class="num"><?php echo $stats['tasks']; ?></div><div class="lbl">Tasks</div></div>
        </div>

        <section class="card">
            <h2>All Accounts</h2>
            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Subjects</th><th>Tasks</th><th>Joined</th></tr>
                    </thead>
                    <tbody>
                    <?php if ($users): while ($u = mysqli_fetch_assoc($users)): ?>
                        <tr>
                            <td><?php echo (int) $u['studentId']; ?></td>
                            <td><?php echo htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><span class="badge badge-<?php echo $u['role'] === 'admin' ? 'admin' : 'student'; ?>"><?php echo htmlspecialchars($u['role'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                            <td><?php echo (int) $u['subjectCount']; ?></td>
                            <td><?php echo (int) $u['taskCount']; ?></td>
                            <td><?php echo htmlspecialchars(substr($u['createdAt'], 0, 10), ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
