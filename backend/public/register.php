<?php
session_start();
include '../config/database.php';
include '../config/admin.php';
include '../config/semester_lifecycle.php';

// Make database problems throw exceptions so they can be explained below
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = '';
$registerAs = (($_POST['register_as'] ?? 'student') === 'admin') ? 'admin' : 'student';
$selectedSem = (int) ($_POST['current_semester'] ?? 5); // Default: Year 3, Semester 1
if ($selectedSem < 1 || $selectedSem > 8) {
    $selectedSem = 5;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $adminCode = (string) ($_POST['admin_code'] ?? '');

    if ($name === '' || $email === '' || $password === '') {
        $error = 'Please fill in all fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($registerAs === 'admin' && !adminRegistrationEnabled()) {
        $error = 'Admin registration is turned off because no invite code has been set. Open backend/config/admin.php, replace CHANGE-ME with your own code, save the file, and try again.';
    } elseif ($registerAs === 'admin' && !hash_equals(ADMIN_INVITE_CODE, $adminCode)) {
        $error = 'Invalid admin invite code.';
    } elseif (!$conn) {
        $error = 'Unable to connect to the database. Please try again later.';
    } else {
        try {
            $checkStmt = mysqli_prepare($conn, 'SELECT studentId FROM students WHERE email = ? LIMIT 1');
            mysqli_stmt_bind_param($checkStmt, 's', $email);
            mysqli_stmt_execute($checkStmt);
            $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt));
            mysqli_stmt_close($checkStmt);

            if ($existing) {
                $error = 'That email is already registered. Please log in or use another email address.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $role = $registerAs;
                $activeTerm = sem_getCurrentAcademicTerm($conn);
                $termStart = $activeTerm['startDate'] ?? null;
                $insertStmt = mysqli_prepare($conn, 'INSERT INTO students (name, email, password, role, currentSemester, activeTermStart) VALUES (?, ?, ?, ?, ?, ?)');
                mysqli_stmt_bind_param($insertStmt, 'ssssis', $name, $email, $passwordHash, $role, $selectedSem, $termStart);
                mysqli_stmt_execute($insertStmt);
                $newId = mysqli_insert_id($conn);
                mysqli_stmt_close($insertStmt);

                session_regenerate_id(true);
                $_SESSION['studentId'] = $newId;
                $_SESSION['studentName'] = $name;
                $_SESSION['role'] = $role;
                header('Location: ' . ($role === 'admin' ? 'admin.php' : 'home.php'));
                exit;
            }
        } catch (mysqli_sql_exception $e) {
            if ((int) $e->getCode() === 1062) {
                $error = 'That email is already registered. Please log in or use another email address.';
            } elseif ((int) $e->getCode() === 1054 || stripos($e->getMessage(), 'role') !== false) {
                $error = 'The database is missing the "role" column. In phpMyAdmin, open the startsmart database and run database/migrations/004_admin_role.sql, then try again.';
            } else {
                $error = 'Could not create account right now. Please try again later.';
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
    <title>Register - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
</head>
<body class="auth-page">
    <div class="auth-card">
        <div class="logo">🚀 StartSmart</div>
        <p class="tagline">Create your account and start smarter.</p>

        <h2>Register Account</h2>
        <br>
        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <form action="register.php" method="POST">
            <div class="role-switch" role="radiogroup" aria-label="Register as">
                <label><input type="radio" name="register_as" value="student" <?php echo $registerAs === 'student' ? 'checked' : ''; ?>> Student</label>
                <label><input type="radio" name="register_as" value="admin" <?php echo $registerAs === 'admin' ? 'checked' : ''; ?>> Admin</label>
            </div>

            <label class="field">Name
                <input type="text" name="name" placeholder="Your full name" value="<?php echo htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
            </label>

            <label class="field">Email
                <input type="email" name="email" placeholder="you@university.edu" value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
            </label>

            <label class="field">Password <small>(minimum 8 characters)</small>
                <input type="password" name="password" placeholder="Create a password" required>
            </label>

            <label class="field" id="semesterField" <?php echo $registerAs === 'admin' ? 'hidden' : ''; ?>>What semester are you in right now?
                <select name="current_semester">
                    <?php for ($s = 1; $s <= 8; $s++): ?>
                        <option value="<?php echo $s; ?>" <?php echo $selectedSem === $s ? 'selected' : ''; ?>>
                            Year <?php echo intdiv($s - 1, 2) + 1; ?>, Semester <?php echo (($s - 1) % 2) + 1; ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </label>

            <label class="field" id="adminCodeField" <?php echo $registerAs === 'admin' ? '' : 'hidden'; ?>>Admin invite code
                <input type="password" name="admin_code" placeholder="Enter the admin invite code" autocomplete="off">
                <?php if (!adminRegistrationEnabled()): ?>
                    <small>No invite code is set yet. Set one in backend/config/admin.php first.</small>
                <?php endif; ?>
            </label>

            <button type="submit" class="btn-block">Create Account</button>
        </form>

        <p class="alt">Already have an account? <a href="login.php">Login here</a></p>
    </div>

    <script>
        document.querySelectorAll('input[name="register_as"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                var isAdmin = this.value === 'admin' && this.checked;
                document.getElementById('adminCodeField').hidden = !isAdmin;
                document.getElementById('semesterField').hidden = isAdmin;
            });
        });
    </script>
</body>
</html>
