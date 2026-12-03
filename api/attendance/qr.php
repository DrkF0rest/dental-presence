<?php
require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/token-store.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

requireLogin();

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;

try {
    $qrCode = new QrCode(data: getAttendanceToken(), size: 300);
    $result = (new SvgWriter())->write($qrCode);

    header('Content-Type: image/svg+xml');
    header('Cache-Control: no-store, private');
    echo $result->getString();
} catch (RuntimeException $error) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'QR absensi tidak dapat dibuat.';
}
