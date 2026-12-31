<?php
session_start();

if (isset($_SESSION['studentId'])) {
    header('Location: ' . (($_SESSION['role'] ?? 'student') === 'admin' ? 'admin.php' : 'app/'));
} else {
    header('Location: login.php');
}
exit;
