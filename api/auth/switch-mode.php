<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/session.php';

requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Metode tidak didukung.');
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$postedToken = $_POST['csrf_token'] ?? '';
$mode = $_POST['mode'] ?? '';
$csrfToken = $_SESSION['mode_switch_csrf'] ?? '';

if ($userId === false || $userId === null || $userId < 1 || !is_string($postedToken)
    || !is_string($csrfToken) || $csrfToken === '' || !hash_equals($csrfToken, $postedToken)) {
    http_response_code(403);
    exit('Permintaan tidak valid. Muat ulang halaman lalu coba lagi.');
}

$userQuery = $pdo->prepare("SELECT role FROM user WHERE id_user = ? AND status = 'Aktif' LIMIT 1");
$userQuery->execute([$userId]);
$storedRole = $userQuery->fetchColumn();

if ($storedRole !== 'Admin' || ($_SESSION['role'] ?? '') !== 'Admin') {
    http_response_code(403);
    exit('Fitur pergantian mode hanya tersedia untuk admin.');
}

if (!in_array($mode, ['Admin', 'Guru'], true)) {
    http_response_code(400);
    exit('Mode yang dipilih tidak valid.');
}

$_SESSION['active_mode'] = $mode;
header('Location: ' . getDashboardPage('Admin'));
exit;
