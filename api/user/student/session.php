<?php

require_once __DIR__ . '/../../../config/paths.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function getLoginPage(string $role = ''): string
{
    return appUrl('app/login/student/login.php');
}

function getDashboardPage(string $role = ''): string
{
    return appUrl('app/student/dashboard.php');
}

function isApiRequest(): bool
{
    $requestedWith = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
    $accept        = $_SERVER['HTTP_ACCEPT'] ?? '';
    return strtolower($requestedWith) === 'xmlhttprequest'
        || str_contains($accept, 'application/json');
}

function requireStudentLogin(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');

    if (!isset($_SESSION['user_id'], $_SESSION['student_id'])) {
        if (isApiRequest()) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Sesi siswa tidak valid. Silakan login kembali.'
            ]);
            exit;
        }

        header('Location: ' . getLoginPage(''));
        exit;
    }
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode([
        'loggedIn' => isset($_SESSION['user_id'], $_SESSION['student_id']),
        'studentId' => $_SESSION['student_id'] ?? null,
    ]);
}
