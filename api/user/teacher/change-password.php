<?php

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../auth/session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

requireRole('Guru');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'message' => 'Metode permintaan tidak didukung.']);
    exit;
}

$currentPassword = $_POST['current_password'] ?? null;
$newPassword = $_POST['new_password'] ?? null;
$confirmPassword = $_POST['confirm_password'] ?? null;

if (!is_string($currentPassword) || !is_string($newPassword) || !is_string($confirmPassword)
    || $currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Semua kolom kata sandi wajib diisi.']);
    exit;
}

if (mb_strlen($newPassword, 'UTF-8') < 8) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Kata sandi baru minimal 8 karakter.']);
    exit;
}

if ($newPassword !== $confirmPassword) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Konfirmasi kata sandi baru tidak cocok.']);
    exit;
}

$stmt = $pdo->prepare('SELECT password FROM user WHERE id_user = ? LIMIT 1');
$stmt->execute([$_SESSION['user_id']]);
$storedPassword = $stmt->fetchColumn();

if (!$storedPassword || !password_verify($currentPassword, $storedPassword)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Kata sandi saat ini tidak sesuai.']);
    exit;
}

if (password_verify($newPassword, $storedPassword)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Kata sandi baru harus berbeda dari kata sandi saat ini.']);
    exit;
}

$newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
$stmt = $pdo->prepare('UPDATE user SET password = ? WHERE id_user = ?');
$stmt->execute([$newPasswordHash, $_SESSION['user_id']]);

echo json_encode(['success' => true, 'message' => 'Kata sandi berhasil diubah.']);