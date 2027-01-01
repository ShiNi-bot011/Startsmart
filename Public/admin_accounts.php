<?php
// US017 - Manage Student Accounts (Admin): view, search, edit, delete
include '../config/database.php';
include '../config/admin_guard.php';

$message = '';
$error = '';

// ---------- POST actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $targetId = (int) ($_POST['studentId'] ?? 0);
    $action = $_POST['action'] ?? '';

    if (!csrfValid()) {
        $error = 'Security check failed. Please try again.';
    } else {
        // Load the target account
        $tStmt = mysqli_prepare($conn, 'SELECT studentId, name, email, role FROM students WHERE studentId = ? LIMIT 1');
        mysqli_stmt_bind_param($tStmt, 'i', $targetId);
        mysqli_stmt_execute($tStmt);
        $target = mysqli_fetch_assoc(mysqli_stmt_get_result($tStmt));
        mysqli_stmt_close($tStmt);

        if (!$target) {
            $error = 'Account not found.';
        } elseif ($target['role'] !== 'student') {
            $error = 'Admin accounts cannot be edited or deleted here.';
        } elseif ($action === 'edit') {
            $name = trim($_POST['name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));

            if ($name === '' || $email === '') {
                $error = 'Name and email cannot be empty.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid email address.';
            } else {
                $dStmt = mysqli_prepare($conn, 'SELECT 1 FROM students WHERE email = ? AND studentId <> ? LIMIT 1');
                mysqli_stmt_bind_param($dStmt, 'si', $email, $targetId);
                mysqli_stmt_execute($dStmt);
                $dup = mysqli_fetch_row(mysqli_stmt_get_result($dStmt));
                mysqli_stmt_close($dStmt);

                if ($dup) {
                    $error = 'Email already in use by another account.';
                } else {
                    $uStmt = mysqli_prepare($conn, 'UPDATE students SET name = ?, email = ? WHERE studentId = ? AND role = \'student\'');
                    mysqli_stmt_bind_param($uStmt, 'ssi', $name, $email, $targetId);
                    if (mysqli_stmt_execute($uStmt)) {
                        $message = 'Account updated successfully.';
                    } else {
                        $error = 'Could not update the account. Please try again.';
                    }
                    mysqli_stmt_close($uStmt);
                }
            }
        } elseif ($action === 'delete') {
            // Related subjects, tasks, checklists, sessions etc. are removed by ON DELETE CASCADE
            $xStmt = mysqli_prepare($conn, 'DELETE FROM students WHERE studentId = ? AND role = \'student\'');
            mysqli_stmt_bind_param($xStmt, 'i', $targetId);
            if (mysqli_stmt_execute($xStmt) && mysqli_stmt_affected_rows($xStmt) === 1) {
                $message = 'Account "' . $target['name'] . '" and all its data were deleted.';
            } else {
                $error = 'Could not delete the account. Please try again.';
            }
            mysqli_stmt_close($xStmt);
        }
    }
}

// ---------- Edit form target (GET ?edit=ID) ----------
$editing = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $eStmt = mysqli_prepare($conn, "SELECT studentId, name, email FROM students WHERE studentId = ? AND role = 'student' LIMIT 1");
    mysqli_stmt_bind_param($eStmt, 'i', $editId);
    mysqli_stmt_execute($eStmt);
    $editing = mysqli_fetch_assoc(mysqli_stmt_get_result($eStmt));
    mysqli_stmt_close($eStmt);
}

// ---------- Search + list ----------
$search = trim($_GET['q'] ?? '');
$like = '%' . $search . '%';

$sql = "SELECT s.studentId, s.name, s.email, s.role, s.createdAt,
            (SELECT COUNT(*) FROM subjects sb WHERE sb.studentId = s.studentId) AS subjectCount,
            (SELECT COUNT(*) FROM academic_tasks t WHERE t.studentId = s.studentId) AS taskCount
        FROM students s
        WHERE (s.name LIKE ? OR s.email LIKE ?)
        ORDER BY s.createdAt DESC";
$lStmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($lStmt, 'ss', $like, $like);
mysqli_stmt_execute($lStmt);
$users = mysqli_stmt_get_result($lStmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Accounts - StartSmart Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php echo adminNav('accounts'); ?>

    <main class="container">
        <h1>Manage Student Accounts</h1>

        <?php if ($message): ?><div class="alert alert-success"><?php echo e($message); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?php echo e($error); ?></div><?php endif; ?>

        <?php if ($editing): ?>
        <section class="card">
            <h2>Edit Account #<?php echo (int) $editing['studentId']; ?></h2>
            <form method="post" action="admin_accounts.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="studentId" value="<?php echo (int) $editing['studentId']; ?>">
                <label class="field">Name
                    <input type="text" name="name" maxlength="100" required value="<?php echo e($editing['name']); ?>">
                </label>
                <label class="field">Email
                    <input type="email" name="email" maxlength="150" required value="<?php echo e($editing['email']); ?>">
                </label>
                <div class="btn-row">
                    <button type="submit">Save Changes</button>
                    <a class="btn btn-ghost" href="admin_accounts.php">Cancel</a>
                </div>
            </form>
        </section>
        <?php endif; ?>

        <section class="card">
            <form method="get" action="admin_accounts.php" class="btn-row" style="margin-bottom:14px;">
                <input type="text" name="q" placeholder="Search by name or email" value="<?php echo e($search); ?>" style="flex:1; min-width:200px; margin-top:0;">
                <button type="submit">Search</button>
                <?php if ($search !== ''): ?><a class="btn btn-ghost" href="admin_accounts.php">Clear</a><?php endif; ?>
            </form>

            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Subjects</th><th>Tasks</th><th>Joined</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php $count = 0; while ($users && ($u = mysqli_fetch_assoc($users))): $count++; ?>
                        <tr>
                            <td><?php echo (int) $u['studentId']; ?></td>
                            <td><?php echo e($u['name']); ?></td>
                            <td><?php echo e($u['email']); ?></td>
                            <td><span class="badge badge-<?php echo $u['role'] === 'admin' ? 'admin' : 'student'; ?>"><?php echo e($u['role']); ?></span></td>
                            <td><?php echo (int) $u['subjectCount']; ?></td>
                            <td><?php echo (int) $u['taskCount']; ?></td>
                            <td><?php echo e(substr($u['createdAt'], 0, 10)); ?></td>
                            <td>
                            <?php if ($u['role'] === 'student'): ?>
                                <div class="btn-row">
                                    <a class="btn btn-icon btn-small" href="admin_accounts.php?edit=<?php echo (int) $u['studentId']; ?>">Edit</a>
                                    <form method="post" action="admin_accounts.php" style="margin:0;"
                                          onsubmit="return confirm('Delete this student and ALL their subjects, tasks and progress? This cannot be undone.');">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="studentId" value="<?php echo (int) $u['studentId']; ?>">
                                        <button type="submit" class="btn-danger btn-small">Delete</button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <span class="task-meta">Protected</span>
                            <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; mysqli_stmt_close($lStmt); ?>
                    <?php if ($count === 0): ?>
                        <tr><td colspan="8">No accounts found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
