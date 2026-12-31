<?php
session_start();
include '../config/database.php';
include '../config/mailer.php';

$error = '';
$info = '';
if (isset($_GET['reset'])) {
    $info = 'Your password has been updated. You can now log in.';
}
$loginAs = (($_POST['login_as'] ?? 'student') === 'admin') ? 'admin' : 'student';
$mode = (isset($_GET['mode']) && $_GET['mode'] === 'forgot') ? 'forgot' : 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'login';

    if ($action === 'login') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            $error = 'Please enter both email and password.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (!$conn) {
            $error = 'Unable to connect to the database. Please try again later.';
        } else {
            $stmt = mysqli_prepare($conn, 'SELECT studentId, name, password, role FROM students WHERE email = ? LIMIT 1');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 's', $email);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                $student = $result ? mysqli_fetch_assoc($result) : null;
                mysqli_stmt_close($stmt);

                if ($student && password_verify($password, $student['password'])) {
                    $isAdmin = ($student['role'] ?? 'student') === 'admin';

                    if ($loginAs === 'admin' && !$isAdmin) {
                        $error = 'This account does not have admin access.';
                    } elseif ($loginAs === 'student' && $isAdmin) {
                        $error = 'This is an admin account. Choose "Admin" above to log in.';
                    } else {
                        session_regenerate_id(true);
                        $_SESSION['studentId'] = $student['studentId'];
                        $_SESSION['studentName'] = $student['name'];
                        $_SESSION['role'] = $isAdmin ? 'admin' : 'student';
                        header('Location: ' . ($isAdmin ? 'admin.php' : 'home.php'));
                        exit;
                    }
                } else {
                    $error = 'Incorrect email or password. Please check your credentials and try again.';
                }
            } else {
                $error = 'Login could not be processed right now. Please try again later.';
            }
        }
    } elseif ($action === 'forgot') {
        $mode = 'forgot';
        $resetEmail = strtolower(trim($_POST['reset_email'] ?? ''));

        if ($resetEmail === '' || !filter_var($resetEmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (!$conn) {
            $error = 'Unable to connect to the database. Please try again later.';
        } else {
            $stmt = mysqli_prepare($conn, 'SELECT studentId, name FROM students WHERE email = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 's', $resetEmail);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $account = $result ? mysqli_fetch_assoc($result) : null;
            mysqli_stmt_close($stmt);

            if ($account) {
                $accountId = (int) $account['studentId'];

                // Throttle: at most one reset email per account per minute
                $recentStmt = mysqli_prepare($conn, 'SELECT 1 FROM password_resets WHERE studentId = ? AND createdAt > (NOW() - INTERVAL 60 SECOND) LIMIT 1');
                mysqli_stmt_bind_param($recentStmt, 'i', $accountId);
                mysqli_stmt_execute($recentStmt);
                $recent = mysqli_fetch_assoc(mysqli_stmt_get_result($recentStmt));
                mysqli_stmt_close($recentStmt);

                if (!$recent) {
                    $token = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $token);

                    // Only the newest link works
                    $clearStmt = mysqli_prepare($conn, 'DELETE FROM password_resets WHERE studentId = ?');
                    mysqli_stmt_bind_param($clearStmt, 'i', $accountId);
                    mysqli_stmt_execute($clearStmt);
                    mysqli_stmt_close($clearStmt);

                    $insertStmt = mysqli_prepare($conn, 'INSERT INTO password_resets (studentId, tokenHash, expiresAt) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))');
                    mysqli_stmt_bind_param($insertStmt, 'is', $accountId, $tokenHash);
                    mysqli_stmt_execute($insertStmt);
                    mysqli_stmt_close($insertStmt);

                    $link = appBaseUrl() . '/reset_password.php?token=' . $token;
                    $body = "Hi " . $account['name'] . ",\n\n"
                        . "We received a request to reset your StartSmart password.\n"
                        . "Open the link below to choose a new password. It expires in 1 hour.\n\n"
                        . $link . "\n\n"
                        . "If you did not ask for this, you can ignore this email; your password will not change.\n\n"
                        . "StartSmart";
                    sendMail($resetEmail, 'Reset your StartSmart password', $body);
                }
            }

            // Same message whether or not the email exists, so accounts can't be guessed
            $info = 'If that email is registered, a password reset link has been sent. It expires in 1 hour.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
</head>
<body class="auth-page">
    <div class="auth-card">
        <div class="logo">🚀 StartSmart</div>
        <p class="tagline">Get unstuck and start your tasks with confidence.</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if ($info !== ''): ?>
            <div class="alert alert-info" role="status"><?php echo htmlspecialchars($info, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if ($mode === 'forgot'): ?>
            <h2>Forgot Password</h2>
            <p class="tagline">Enter your email and we'll send you a link to reset your password.</p>
            <br>
            <form action="login.php?mode=forgot" method="POST">
                <input type="hidden" name="action" value="forgot">
                <label class="field">Email
                    <input type="email" name="reset_email" placeholder="you@university.edu" value="<?php echo htmlspecialchars($_POST['reset_email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                </label>

                <button type="submit" class="btn-block">Send Reset Link</button>
            </form>

            <p class="alt"><a href="login.php">Back to Login</a></p>
        <?php else: ?>
            <h2>Welcome back</h2>
            <br>
            <form action="login.php" method="POST">
                <input type="hidden" name="action" value="login">

                <div class="role-switch" role="radiogroup" aria-label="Log in as">
                    <label><input type="radio" name="login_as" value="student" <?php echo $loginAs === 'student' ? 'checked' : ''; ?>> Student</label>
                    <label><input type="radio" name="login_as" value="admin" <?php echo $loginAs === 'admin' ? 'checked' : ''; ?>> Admin</label>
                </div>

                <label class="field">Email
                    <input type="email" name="email" placeholder="you@university.edu" value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
                </label>

                <label class="field">Password
                    <input type="password" name="password" placeholder="Your password" required>
                </label>

                <p class="alt"><a href="login.php?mode=forgot">Forgot Password?</a></p>
                <br>

                <button type="submit" class="btn-block">Log In</button>
            </form>

            <p class="alt">Don't have an account? <a href="register.php">Register here</a></p>
        <?php endif; ?>
    </div>
</body>
</html>
