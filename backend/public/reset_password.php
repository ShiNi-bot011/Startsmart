<?php
session_start();
include '../config/database.php';

$error = '';
$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$validReset = null;

function findValidReset(mysqli $conn, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $hash = hash('sha256', $token);
    $stmt = mysqli_prepare($conn, 'SELECT resetId, studentId FROM password_resets WHERE tokenHash = ? AND usedAt IS NULL AND expiresAt > NOW() LIMIT 1');
    mysqli_stmt_bind_param($stmt, 's', $hash);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ?: null;
}

if ($conn) {
    $validReset = findValidReset($conn, $token);
}

if ($validReset && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The two passwords do not match.';
    } else {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $studentId = (int) $validReset['studentId'];

        $update = mysqli_prepare($conn, 'UPDATE students SET password = ? WHERE studentId = ?');
        mysqli_stmt_bind_param($update, 'si', $passwordHash, $studentId);
        mysqli_stmt_execute($update);
        mysqli_stmt_close($update);

        // Burn every reset link for this account
        $burn = mysqli_prepare($conn, 'DELETE FROM password_resets WHERE studentId = ?');
        mysqli_stmt_bind_param($burn, 'i', $studentId);
        mysqli_stmt_execute($burn);
        mysqli_stmt_close($burn);

        header('Location: login.php?reset=1');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset Password - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <meta name="color-scheme" content="dark light">
    <script src="botanic_theme.js" defer></script>
</head>
<body class="auth-page">
    <div class="auth-card">
        <div class="logo">🚀 StartSmart</div>

        <?php if ($validReset): ?>
            <p class="tagline">Choose a new password for your account.</p>
            <h2>Reset Password</h2>
            <br>
            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <form action="reset_password.php" method="POST">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">

                <label class="field">New password <small>(minimum 8 characters)</small>
                    <input type="password" name="password" placeholder="New password" required>
                </label>

                <label class="field">Confirm new password
                    <input type="password" name="confirm_password" placeholder="Repeat new password" required>
                </label>

                <button type="submit" class="btn-block">Update Password</button>
            </form>
        <?php else: ?>
            <p class="tagline">This reset link is invalid or has expired.</p>
            <div class="alert alert-error" role="alert">Reset links work once and expire after 1 hour. Please request a new one.</div>
            <p class="alt"><a href="login.php?mode=forgot">Request a new reset link</a></p>
        <?php endif; ?>

        <p class="alt"><a href="login.php">Back to Login</a></p>
    </div>
</body>
</html>
