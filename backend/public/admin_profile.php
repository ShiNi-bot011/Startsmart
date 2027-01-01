<?php
// Admin Profile - personal details, change password, registered date
include '../config/database.php';
include '../config/admin_guard.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid()) {
        $error = 'Security check failed. Please try again.';
    } elseif (isset($_POST['update_details'])) {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));

        if ($name === '' || $email === '') {
            $error = 'Name and email cannot be empty.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif ($name === $admin['name'] && $email === $admin['email']) {
            $message = 'No changes made.';
        } else {
            $dStmt = mysqli_prepare($conn, 'SELECT 1 FROM students WHERE email = ? AND studentId <> ? LIMIT 1');
            mysqli_stmt_bind_param($dStmt, 'si', $email, $adminId);
            mysqli_stmt_execute($dStmt);
            $dup = mysqli_fetch_row(mysqli_stmt_get_result($dStmt));
            mysqli_stmt_close($dStmt);

            if ($dup) {
                $error = 'Email already in use by another account.';
            } else {
                $uStmt = mysqli_prepare($conn, 'UPDATE students SET name = ?, email = ? WHERE studentId = ?');
                mysqli_stmt_bind_param($uStmt, 'ssi', $name, $email, $adminId);
                if (mysqli_stmt_execute($uStmt)) {
                    $_SESSION['studentName'] = $name;
                    $admin['name'] = $name;
                    $admin['email'] = $email;
                    $message = 'Profile updated successfully.';
                } else {
                    $error = 'Could not update profile. Please try again.';
                }
                mysqli_stmt_close($uStmt);
            }
        }
    } elseif (isset($_POST['change_password'])) {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $pStmt = mysqli_prepare($conn, 'SELECT password FROM students WHERE studentId = ? LIMIT 1');
        mysqli_stmt_bind_param($pStmt, 'i', $adminId);
        mysqli_stmt_execute($pStmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($pStmt));
        mysqli_stmt_close($pStmt);

        if (!$row || !password_verify($current, $row['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($new) < 8) {
            $error = 'New password must be at least 8 characters long.';
        } elseif ($new !== $confirm) {
            $error = 'New password and confirmation do not match.';
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $uStmt = mysqli_prepare($conn, 'UPDATE students SET password = ? WHERE studentId = ?');
            mysqli_stmt_bind_param($uStmt, 'si', $hash, $adminId);
            if (mysqli_stmt_execute($uStmt)) {
                $message = 'Password changed successfully.';
            } else {
                $error = 'Could not update password. Please try again.';
            }
            mysqli_stmt_close($uStmt);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Profile - StartSmart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php echo adminNav('profile'); ?>

    <main class="container">
        <h1>My Admin Profile</h1>

        <?php if ($message): ?><div class="alert alert-success"><?php echo e($message); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?php echo e($error); ?></div><?php endif; ?>

        <section class="card">
            <h2>Personal Details</h2>
            <form method="post" action="admin_profile.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="update_details" value="1">
                <label class="field">Name
                    <input type="text" name="name" maxlength="100" required value="<?php echo e($admin['name']); ?>">
                </label>
                <label class="field">Email
                    <input type="email" name="email" maxlength="150" required value="<?php echo e($admin['email']); ?>">
                </label>
                <label class="field">Registered on
                    <input type="text" value="<?php echo e($admin['createdAt']); ?>" disabled>
                </label>
                <label class="field">Role
                    <input type="text" value="<?php echo e($admin['role']); ?>" disabled>
                </label>
                <button type="submit">Save Details</button>
            </form>
        </section>

        <section class="card">
            <h2>Change Password</h2>
            <form method="post" action="admin_profile.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="change_password" value="1">
                <label class="field">Current password
                    <input type="password" name="current_password" required autocomplete="current-password">
                </label>
                <label class="field">New password <small>(at least 8 characters)</small>
                    <input type="password" name="new_password" minlength="8" required autocomplete="new-password">
                </label>
                <label class="field">Confirm new password
                    <input type="password" name="confirm_password" minlength="8" required autocomplete="new-password">
                </label>
                <button type="submit">Change Password</button>
            </form>
        </section>
    </main>
    <script src="password_toggle.js"></script>
</body>
</html>
