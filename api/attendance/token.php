<?php
require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/token-store.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, private');
requireLogin();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $token = getAttendanceToken();
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        requireRoles(['Admin']);
        $token = getAttendanceToken(true);
    } else {
        http_response_code(405);
        header('Allow: GET, POST');
        echo json_encode(['success' => false, 'message' => 'Metode tidak didukung.']);
        exit;
    }

    echo json_encode(['success' => true, 'token' => $token]);
} catch (RuntimeException $error) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $error->getMessage()]);
}
