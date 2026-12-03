<?php

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../auth/session.php';

header('Content-Type: application/json');

requireLogin();

$userId = $_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT id_user, username_id, nama, role, created_at
    FROM user
    WHERE id_user = ?
    LIMIT 1
");

$stmt->execute([$userId]);

$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    http_response_code(404);

    echo json_encode([
        'success' => false,
        'message' => 'Profil tidak ditemukan.'
    ]);

    exit;
}

echo json_encode([
    'success' => true,
    'data' => [
        'nama' => $user['nama'],
        'username_id' => $user['username_id'],
        'role' => $user['role'],
        'created_at' => $user['created_at']
    ]
]);