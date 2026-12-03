<?php

require_once __DIR__ . '/api/auth/session.php';

$role = $_SESSION['role'] ?? '';
$loginPage = ($role === 'Admin' || $role === 'Guru')
    ? appUrl('app/login/admin/login.php')
    : appUrl('app/login/student/login.php');

requireLogin($loginPage);
$role = $_SESSION['role'] ?? '';

if ($role === 'Siswa') {
    $destination = isset($_SESSION['student_id'])
        ? appUrl('app/student/dashboard.php')
        : $loginPage;
} else {
    $destination = in_array($role, ['Admin', 'Guru'], true)
        ? getDashboardPage($role)
        : $loginPage;
}

header('Location: ' . $destination);
exit;
