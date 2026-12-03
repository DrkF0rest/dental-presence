<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../auth/session.php';
require_once __DIR__ . '/token-store.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'message' => 'Metode tidak didukung.']);
    exit;
}

requireStudent();

$sessionStudentId = $_SESSION['student_id'] ?? null;
if ($sessionStudentId === null && ($_SESSION['role'] ?? '') === 'Siswa') {
    $sessionStudentId = $_SESSION['user_id'] ?? null;
}
$studentId = filter_var($sessionStudentId, FILTER_VALIDATE_INT);

if ($studentId === false || $studentId === null || $studentId < 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Akses hanya untuk siswa.']);
    exit;
}

$csrfToken = $_SESSION['student_attendance_csrf'] ?? '';
$postedCsrfToken = $_POST['csrf_token'] ?? '';
$providedToken = $_POST['token'] ?? '';

if (!is_string($csrfToken) || !is_string($postedCsrfToken) || !hash_equals($csrfToken, $postedCsrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Sesi scanner tidak valid. Muat ulang halaman.']);
    exit;
}

if (!is_string($providedToken) || $providedToken === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'QR absensi tidak valid.']);
    exit;
}

try {
    if (!hash_equals(getAttendanceToken(), $providedToken)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'QR absensi tidak valid atau sudah diperbarui.']);
        exit;
    }

    $checkoutCooldownSeconds = 60;
    $today = date('Y-m-d');
    $pdo->beginTransaction();

    $studentQuery = $pdo->prepare(" 
        SELECT s.id_siswa, s.id_kelas
        FROM siswa s
        JOIN kelas k ON k.id_kelas = s.id_kelas
        WHERE s.id_siswa = ? AND s.status = 'Aktif' AND k.status = 'Aktif'
        LIMIT 1
        FOR UPDATE
    ");
    $studentQuery->execute([$studentId]);
    $student = $studentQuery->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        throw new RuntimeException('Akun siswa atau kelas tidak aktif.');
    }

    $attendanceQuery = $pdo->prepare('
        SELECT id_absen, waktu_masuk, waktu_keluar, status
        FROM absen
        WHERE id_siswa = ? AND id_kelas = ? AND tanggal = ?
        ORDER BY id_absen DESC
        LIMIT 1
        FOR UPDATE
    ');
    $attendanceQuery->execute([$studentId, $student['id_kelas'], $today]);
    $attendance = $attendanceQuery->fetch(PDO::FETCH_ASSOC);
    $attendanceId = null;

    if ($attendance && $attendance['status'] !== 'hadir') {
        throw new RuntimeException('Absensi hari ini sudah tercatat dengan status ' . $attendance['status'] . '.');
    }

    if (!$attendance) {
        $insert = $pdo->prepare("
            INSERT INTO absen (id_siswa, id_kelas, id_user, tanggal, waktu_masuk, status, metode)
            VALUES (?, ?, NULL, ?, CURRENT_TIMESTAMP, 'hadir', 'QR')
        ");
        $insert->execute([$studentId, $student['id_kelas'], $today]);
        $attendanceId = (int) $pdo->lastInsertId();
        $action = 'masuk';
        $waktuMasuk = date('H:i');
        $waktuKeluar = null;
    } elseif (empty($attendance['waktu_masuk'])) {
        $update = $pdo->prepare('UPDATE absen SET id_user = NULL, waktu_masuk = CURRENT_TIMESTAMP, metode = \'QR\' WHERE id_absen = ?');
        $update->execute([$attendance['id_absen']]);
        $attendanceId = (int) $attendance['id_absen'];
        $action = 'masuk';
        $waktuMasuk = date('H:i');
        $waktuKeluar = $attendance['waktu_keluar']
            ? date('H:i', strtotime($attendance['waktu_keluar']))
            : null;
    } elseif (empty($attendance['waktu_keluar'])) {
        $cooldownQuery = $pdo->prepare('
            SELECT GREATEST(0, ? - TIMESTAMPDIFF(SECOND, waktu_masuk, CURRENT_TIMESTAMP))
            FROM absen
            WHERE id_absen = ?
        ');
        $cooldownQuery->execute([$checkoutCooldownSeconds, $attendance['id_absen']]);
        $retryAfter = (int) $cooldownQuery->fetchColumn();
        if ($retryAfter > 0) {
            $pdo->rollBack();
            http_response_code(429);
            echo json_encode([
                'success' => false,
                'retryAfter' => $retryAfter,
                'message' => "Absen pulang tersedia dalam {$retryAfter} detik.",
            ]);
            exit;
        }

        $update = $pdo->prepare('UPDATE absen SET waktu_keluar = CURRENT_TIMESTAMP WHERE id_absen = ?');
        $update->execute([$attendance['id_absen']]);
        $action = 'pulang';
        $waktuMasuk = date('H:i', strtotime($attendance['waktu_masuk']));
        $waktuKeluar = date('H:i');
    } else {
        throw new RuntimeException('Absensi masuk dan pulang hari ini sudah lengkap.');
    }

    $terlambat = false;
    if ($action === 'masuk') {
        $lateQuery = $pdo->prepare("SELECT TIME(waktu_masuk) > '06:30:00' FROM absen WHERE id_absen = ?");
        $lateQuery->execute([$attendanceId]);
        $terlambat = (bool) $lateQuery->fetchColumn();
        if ($terlambat) {
            $lateNote = $pdo->prepare("UPDATE absen SET keterangan = 'Terlambat' WHERE id_absen = ?");
            $lateNote->execute([$attendanceId]);
        }
    }

    $pdo->commit();
    echo json_encode([
        'success' => true,
        'action' => $action,
        'terlambat' => $terlambat,
        'waktuMasuk' => $waktuMasuk,
        'waktuKeluar' => $waktuKeluar,
        'checkoutCooldownSeconds' => $action === 'masuk' ? $checkoutCooldownSeconds : 0,
        'message' => $action === 'masuk'
            ? 'Absen masuk berhasil. Pindai untuk absen pulang setelah jeda singkat.'
            : 'Absen pulang berhasil. Absensi hari ini selesai.',
    ]);
} catch (RuntimeException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Gagal menyimpan absensi QR siswa: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Absensi gagal disimpan. Silakan coba lagi.']);
}