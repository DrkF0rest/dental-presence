<?php
require_once __DIR__ . '/token-store.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['valid' => false, 'message' => 'Metode tidak didukung.']);
    exit;
}

$providedToken = $_POST['token'] ?? '';
if (!is_string($providedToken) || $providedToken === '') {
    http_response_code(400);
    echo json_encode(['valid' => false, 'message' => 'Token wajib diisi.']);
    exit;
}

try {
    $valid = hash_equals(getAttendanceToken(), $providedToken);
    echo json_encode(['valid' => $valid]);
} catch (RuntimeException $error) {
    http_response_code(500);
    echo json_encode(['valid' => false, 'message' => 'Token absensi tidak dapat diperiksa.']);
}
