<?php
// backend/config/admin_guard.php
// Include at the top of every admin page (after database.php).
// - Requires a logged-in user whose role is 'admin' (re-checked in the DB each load)
// - Provides $adminId, $admin (row), csrf helpers and e()

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['studentId'])) {
    header('Location: login.php');
    exit;
}

$adminId = (int) $_SESSION['studentId'];

$guardStmt = mysqli_prepare($conn, 'SELECT studentId, name, email, role, createdAt FROM students WHERE studentId = ? LIMIT 1');
mysqli_stmt_bind_param($guardStmt, 'i', $adminId);
mysqli_stmt_execute($guardStmt);
$admin = mysqli_fetch_assoc(mysqli_stmt_get_result($guardStmt));
mysqli_stmt_close($guardStmt);

if (!$admin || $admin['role'] !== 'admin') {
    $_SESSION['role'] = $admin['role'] ?? 'student';
    header('Location: home.php');
    exit;
}

// ---------- helpers ----------
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '">';
}

function csrfValid(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

function adminNav(string $active): string
{
    $links = [
        'dashboard' => ['admin.php', 'Dashboard'],
        'accounts'  => ['admin_accounts.php', 'Accounts'],
        'profile'   => ['admin_profile.php', 'My Profile'],
    ];
    $html = '<header class="navbar"><a class="brand" href="admin.php">🚀 StartSmart Admin</a><nav>';
    foreach ($links as $key => [$href, $label]) {
        $style = $key === $active ? ' style="font-weight:800;"' : '';
        $html .= '<a href="' . $href . '"' . $style . '>' . $label . '</a>';
    }
    $html .= '<a href="home.php">Student View</a><a href="logout.php">Log Out</a></nav></header>';
    return $html;
}
