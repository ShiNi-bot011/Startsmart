<?php
session_start();
include '../config/database.php';
include '../config/semester_lifecycle.php';

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['studentId'];
$message = '';
$error = '';

$activeSemester = sem_syncStudentSemester($conn, $studentId);
$activeTerm = sem_getCurrentAcademicTerm($conn);

// Check student details from DB
$query = mysqli_query($conn, "SELECT * FROM students WHERE studentId = $studentId LIMIT 1");
$student = mysqli_fetch_assoc($query);

if (!$student) {
    die('Student not found.');
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $name = trim($_POST['name'] ?? '');
        $matricNumber = trim($_POST['matric_number'] ?? '');
        $programme = trim($_POST['programme'] ?? '');
        $faculty = trim($_POST['faculty'] ?? '');
        $currentSemester = (int) ($_POST['current_semester'] ?? 1);
        $avatarColor = trim($_POST['avatar_color'] ?? '#5b4fe9');
        $bio = trim($_POST['bio'] ?? '');

        if ($name === '') {
            $error = 'Name cannot be empty.';
        } elseif ($currentSemester < 1 || $currentSemester > 8) {
            $error = 'Please enter a valid semester (1-8).';
        } else {
            $nameEsc = mysqli_real_escape_string($conn, $name);
            $matricEsc = mysqli_real_escape_string($conn, $matricNumber);
            $progEsc = mysqli_real_escape_string($conn, $programme);
            $facEsc = mysqli_real_escape_string($conn, $faculty);
            $colorEsc = mysqli_real_escape_string($conn, $avatarColor);
            $bioEsc = mysqli_real_escape_string($conn, $bio);

            // Safe update query supporting both base schema and migrated schema
            $updateSql = "UPDATE students SET 
                name = '$nameEsc',
                matricNumber = '$matricEsc',
                programme = '$progEsc',
                faculty = '$facEsc',
                currentSemester = $currentSemester,
                avatarColor = '$colorEsc',
                bio = '$bioEsc'
                WHERE studentId = $studentId";

            // If the extra columns don't exist yet, fallback gracefully
            try {
                if (mysqli_query($conn, $updateSql)) {
                    $_SESSION['studentName'] = $name;
                    $activeSemester = sem_syncStudentSemester($conn, $studentId);
                    $message = 'Profile updated! Past semesters have been automatically archived.';
                    // Refresh student data
                    $res = mysqli_query($conn, "SELECT * FROM students WHERE studentId = $studentId LIMIT 1");
                    $student = mysqli_fetch_assoc($res);
                } else {
                    $error = 'Could not update profile: ' . mysqli_error($conn);
                }
            } catch (mysqli_sql_exception $e) {
                // In case migration columns are not yet executed, update basic name
                $basicSql = "UPDATE students SET name = '$nameEsc' WHERE studentId = $studentId";
                if (mysqli_query($conn, $basicSql)) {
                    $_SESSION['studentName'] = $name;
                    $message = 'Basic profile name updated. Note: Run migration 003 to enable advanced profile fields.';
                    $student['name'] = $name;
                } else {
                    $error = 'Failed to update profile: ' . $e->getMessage();
                }
            }
        }
    } elseif (isset($_POST['change_password'])) {
        $currentPass = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        if (!password_verify($currentPass, $student['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($newPass) < 8) {
            $error = 'New password must be at least 8 characters long.';
        } elseif ($newPass !== $confirmPass) {
            $error = 'New password and confirmation do not match.';
        } else {
            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $updatePassSql = "UPDATE students SET password = '$newHash' WHERE studentId = $studentId";
            if (mysqli_query($conn, $updatePassSql)) {
                $message = 'Password changed successfully.';
            } else {
                $error = 'Could not update password. Please try again.';
            }
        }
    }
}

// Student Stats
// 1. Total Subjects
$subjectCountRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM subjects WHERE studentId = $studentId");
$totalSubjects = $subjectCountRes ? mysqli_fetch_assoc($subjectCountRes)['total'] : 0;

// 2. Total Tasks & Completed Tasks
$taskStatsRes = mysqli_query($conn, "SELECT 
    COUNT(*) AS total,
    SUM(CASE WHEN status = 'Completed' OR progress = 100 THEN 1 ELSE 0 END) AS completed
    FROM academic_tasks WHERE studentId = $studentId");
$taskStats = $taskStatsRes ? mysqli_fetch_assoc($taskStatsRes) : ['total' => 0, 'completed' => 0];

// 3. Focus Sessions Count & Wrap-ups
$sessionStatsRes = mysqli_query($conn, "SELECT COUNT(fs.sessionId) AS totalSessions, SUM(fs.duration) AS totalMinutes
    FROM focus_sessions fs
    JOIN academic_tasks t ON fs.taskId = t.taskId
    WHERE t.studentId = $studentId");
$sessionStats = $sessionStatsRes ? mysqli_fetch_assoc($sessionStatsRes) : ['totalSessions' => 0, 'totalMinutes' => 0];

// 4. Total XP & Fruits
$totalXp = $student['totalXp'] ?? 0;
// Check if subject_fruits exists
$fruitCount = 0;
try {
    $fruitRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM subject_fruits WHERE studentId = $studentId");
    if ($fruitRes) {
        $fruitCount = mysqli_fetch_assoc($fruitRes)['total'];
    }
} catch (Exception $e) {
    $fruitCount = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Student Profile - StartSmart</title>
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
            <a href="profile.php" class="active">Profile</a>
            <a href="logout.php">Log Out</a>
        </nav>
    </header>

    <main class="container">
        <section class="hero profile-hero">
            <div class="profile-header-wrap">
                <div class="profile-avatar" style="background-color: <?php echo htmlspecialchars($student['avatarColor'] ?? '#5b4fe9'); ?>">
                    <?php echo strtoupper(substr($student['name'], 0, 1)); ?>
                </div>
                <div class="profile-header-info">
                    <h1><?php echo htmlspecialchars($student['name']); ?></h1>
                    <p class="profile-sub">
                        🎓 <?php echo htmlspecialchars($student['programme'] ?? 'Computer Science Student'); ?> · 
                        <?php echo htmlspecialchars($student['matricNumber'] ?? 'UTM Student'); ?>
                    </p>
                    <p class="profile-email">✉️ <?php echo htmlspecialchars($student['email']); ?></p>
                </div>
            </div>
        </section>

        <?php if ($message !== ''): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <!-- Academic & Progress Stats Grid -->
        <section class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo (int) $taskStats['total']; ?></div>
                <div class="stat-label">Total Tasks</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo (int) $taskStats['completed']; ?></div>
                <div class="stat-label">Tasks Completed</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo (int) $totalSubjects; ?></div>
                <div class="stat-label">Subjects Enrolled</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo (int) $fruitCount; ?> 🍎</div>
                <div class="stat-label">Fruits Grown</div>
            </div>
            <div class="stat-card highlight">
                <div class="stat-number"><?php echo (int) $totalXp; ?> XP</div>
                <div class="stat-label">Total Experience Points</div>
            </div>
        </section>

        <!-- Edit Profile Form -->
        <div class="profile-layout">
            <section class="card profile-main-card">
                <h3>👤 Personal & Academic Details</h3>
                <p class="note">Keep your academic background and profile details up to date.</p>

                <form action="profile.php" method="POST">
                    <label class="field">Full Name
                        <input type="text" name="name" value="<?php echo htmlspecialchars($student['name']); ?>" required>
                    </label>

                    <div class="form-row-2">
                        <label class="field">Matric No.
                            <input type="text" name="matric_number" placeholder="e.g. A22EC0123" value="<?php echo htmlspecialchars($student['matricNumber'] ?? ''); ?>">
                        </label>
                        <label class="field">Current Semester
                            <select name="current_semester">
                                <?php for ($s = 1; $s <= 8; $s++): ?>
                                    <option value="<?php echo $s; ?>" <?php echo ((int)($student['currentSemester'] ?? 1) === $s) ? 'selected' : ''; ?>>
                                        Year <?php echo intdiv($s - 1, 2) + 1; ?>, Semester <?php echo (($s - 1) % 2) + 1; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </label>
                    </div>

                    <div class="form-row-2">
                        <label class="field">Programme
                            <input type="text" name="programme" placeholder="e.g. Bachelor of Computer Science (Bioinformatics)" value="<?php echo htmlspecialchars($student['programme'] ?? ''); ?>">
                        </label>
                        <label class="field">Faculty
                            <input type="text" name="faculty" value="<?php echo htmlspecialchars($student['faculty'] ?? 'Faculty of Computing'); ?>">
                        </label>
                    </div>

                    <label class="field">Avatar Accent Color
                        <input type="color" name="avatar_color" value="<?php echo htmlspecialchars($student['avatarColor'] ?? '#5b4fe9'); ?>" style="height: 42px; padding: 4px;">
                    </label>

                    <label class="field">Bio / Study Goals <small>(optional)</small>
                        <textarea name="bio" rows="3" placeholder="What are your study focus and targets this semester?"><?php echo htmlspecialchars($student['bio'] ?? ''); ?></textarea>
                    </label>

                    <button type="submit" name="update_profile" class="btn">Save Profile</button>
                </form>
            </section>

            <!-- Password Change Card -->
            <section class="card profile-side-card">
                <h3>🔒 Security</h3>
                <p class="note">Update your account password.</p>

                <form action="profile.php" method="POST">
                    <label class="field">Current Password
                        <input type="password" name="current_password" required>
                    </label>

                    <label class="field">New Password <small>(min. 8 characters)</small>
                        <input type="password" name="new_password" required>
                    </label>

                    <label class="field">Confirm New Password
                        <input type="password" name="confirm_password" required>
                    </label>

                    <button type="submit" name="change_password" class="btn btn-ghost">Change Password</button>
                </form>

                <hr style="border:none;border-top:1px solid var(--border);margin:24px 0;">
                <div class="account-meta">
                    <div class="label">Account ID</div>
                    <div class="value">#<?php echo $student['studentId']; ?></div>
                    <div class="label" style="margin-top:8px;">Registered On</div>
                    <div class="value"><?php echo htmlspecialchars(substr($student['createdAt'] ?? date('Y-m-d'), 0, 10)); ?></div>
                </div>
            </section>
        </div>
    </main>
</body>
</html>
