<?php

require_once dirname(__DIR__, 2) . '/config/paths.php';

session_start();

function getLoginPage(string $role): string
{
    return appUrl('app/login/admin/login.php');
}

function getDashboardPage(string $role): string
{
    if ($role === 'Admin' && ($_SESSION['active_mode'] ?? 'Admin') === 'Guru') {
        return appUrl('app/teacher/dashboard.php');
    }

    $dashboardPages = [
        'Admin' => appUrl('app/admin/dashboard.php'),
        'Guru' => appUrl('app/teacher/dashboard.php'),
    ];

    return $dashboardPages[$role] ?? getLoginPage($role);
}

function isApiRequest(): bool
{
    $requestedWith = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
    $accept        = $_SERVER['HTTP_ACCEPT'] ?? '';
    return strtolower($requestedWith) === 'xmlhttprequest'
        || str_contains($accept, 'application/json');
}

function requireLogin(?string $loginPage = null): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    $hasUserSession = isset($_SESSION['user_id']);
    $hasRoleSession = isset($_SESSION['role']);
    $hasStudentSession = isset($_SESSION['student_id']);

    if (!$hasUserSession || (!$hasRoleSession && !$hasStudentSession)) {
        if (isApiRequest()) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Sesi tidak valid. Silakan login kembali.'
            ]);
            exit;
        }

        header('Location: ' . ($loginPage ?? getLoginPage('')));
        exit;
    }

    if (isset($_SESSION['role']) && $_SESSION['role'] === 'Kepsek') {
        $_SESSION['role'] = 'Admin';
    }

    if (isset($_SESSION['role']) && in_array($_SESSION['role'], ['Admin', 'Guru'], true)) {
        $_SESSION['active_mode'] ??= $_SESSION['role'];
    }
}

function requireStudent(): void
{
    $studentLoginPage = appUrl('app/login/student/login.php');
    requireLogin($studentLoginPage);

    if (!isset($_SESSION['student_id']) && (!isset($_SESSION['role']) || $_SESSION['role'] !== 'Siswa')) {
        if (isApiRequest()) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Akses hanya untuk siswa.']);
            exit;
        }

        header('Location: ' . $studentLoginPage);
        exit('Access denied.');
    }
}

function requireRole(string $role): void
{
    requireLogin();

    if ($_SESSION['role'] !== $role) {
        header('Location: ' . getDashboardPage($_SESSION['role']));
        exit('Access denied.');
    }
}

function requireRoles(array $roles): void
{
    requireLogin();

    if (!in_array($_SESSION['role'], $roles, true)) {
        header('Location: ' . getDashboardPage($_SESSION['role']));
        exit('Access denied.');
    }
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode([
        'loggedIn' => isset($_SESSION['user_id'], $_SESSION['role']),
        'role' => $_SESSION['role'] ?? null,
    ]);
}
