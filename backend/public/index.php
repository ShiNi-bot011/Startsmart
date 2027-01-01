<?php
session_start();

if (isset($_SESSION['studentId'])) {
    header('Location: ' . (($_SESSION['role'] ?? 'student') === 'admin' ? 'admin.php' : 'home.php'));
} else {
    header('Location: login.php');
}
exit;
