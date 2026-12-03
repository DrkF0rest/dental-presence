<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/attendance-calendar.php';
require_once __DIR__ . '/../../api/auth/session.php';

requireLogin();
$isAdminUser = ($_SESSION['role'] ?? '') === 'Admin';
if ((!$isAdminUser && ($_SESSION['role'] ?? '') !== 'Guru')
    || ($isAdminUser && ($_SESSION['active_mode'] ?? 'Admin') !== 'Guru')) {
    header('Location: ' . getDashboardPage((string) ($_SESSION['role'] ?? '')));
    exit;
}

$userId = (int) $_SESSION['user_id'];
$modeSwitchCsrfToken = $_SESSION['mode_switch_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['mode_switch_csrf'] = $modeSwitchCsrfToken;
$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$getString = static function (string $key, string $default = ''): string {
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
};
$validDate = static function (string $value, string $fallback): string {
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : $fallback;
};

$stmt = $pdo->prepare('SELECT username_id, nama, jabatan, role, created_at FROM user WHERE id_user = ? LIMIT 1');
$stmt->execute([$userId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$profile) {
    exit('Profil guru tidak ditemukan.');
}

$today = date('Y-m-d');
$dayNames = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
$todayName = $dayNames[(int) date('N')];
$initial = function_exists('mb_substr')
    ? mb_strtoupper(mb_substr((string) $profile['nama'], 0, 1, 'UTF-8'), 'UTF-8')
    : strtoupper(substr((string) $profile['nama'], 0, 1));
$year = (int) date('Y');
$semester = (int) date('n') <= 6 ? 'Semester 1' : 'Semester 2';
$academicYear = $semester === 'Semester 1' ? ($year - 1) . '/' . $year : $year . '/' . ($year + 1);
$schoolClassCount = (int) $pdo->query("SELECT COUNT(*) FROM kelas WHERE status = 'Aktif'")->fetchColumn();
$schoolTeacherCount = (int) $pdo->query("SELECT COUNT(*) FROM user WHERE role = 'Guru' AND status = 'Aktif'")->fetchColumn();

$schedules = [];
if (!$isAdminUser) {
    $stmt = $pdo->prepare("
        SELECT j.id_jadwal, j.hari, j.durasi, mg.id_kelas, k.kode_kelas, mp.nama_mapel
        FROM mengajar mg
        JOIN jadwal j ON j.id_mengajar = mg.id_mengajar
        JOIN kelas k ON k.id_kelas = mg.id_kelas AND k.status = 'Aktif'
        JOIN mapel mp ON mp.id_mapel = mg.id_mapel AND mp.status = 'Aktif'
        WHERE mg.id_user = ? AND mg.status = 'Aktif'
        ORDER BY FIELD(j.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'), j.id_jadwal
    ");
    $stmt->execute([$userId]);
    $schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
$classQuery = $isAdminUser
    ? $pdo->query("SELECT id_kelas, kode_kelas FROM kelas WHERE status = 'Aktif' ORDER BY kode_kelas")
    : $pdo->prepare("
        SELECT k.id_kelas, k.kode_kelas
        FROM kelas k
        WHERE k.status = 'Aktif'
            AND (k.id_user = ? OR EXISTS (
                SELECT 1 FROM mengajar mg
                WHERE mg.id_kelas = k.id_kelas AND mg.id_user = ? AND mg.status = 'Aktif'
            ))
        ORDER BY k.kode_kelas
    ");
if (!$isAdminUser) {
    $classQuery->execute([$userId, $userId]);
}
$classes = $classQuery->fetchAll(PDO::FETCH_ASSOC);
foreach ($classes as &$class) {
    $class['id_kelas'] = (string) $class['id_kelas'];
}
unset($class);
$classIds = array_column($classes, 'id_kelas');
$classViewId = $isAdminUser ? 'view-data-kelas' : 'view-jadwal';
$classScheduledWeekdays = getClassScheduledWeekdays($pdo, $classIds);
$classPlaceholders = $classIds ? implode(',', array_fill(0, count($classIds), '?')) : '';
$csrfToken = $_SESSION['teacher_attendance_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['teacher_attendance_csrf'] = $csrfToken;
$attendanceNotice = $_SESSION['teacher_attendance_notice'] ?? '';
$attendanceNoticeType = $_SESSION['teacher_attendance_notice_type'] ?? 'success';
unset($_SESSION['teacher_attendance_notice'], $_SESSION['teacher_attendance_notice_type']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_attendance') {
    $postedToken = $_POST['csrf_token'] ?? '';
    $postedClassId = $_POST['kelas_absen'] ?? '';
    $postedDate = $_POST['attendance_date'] ?? '';
    $noticeType = 'success';
    try {
        if (!is_string($postedToken) || !hash_equals($csrfToken, $postedToken)) {
            throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
        }
        if (!is_string($postedClassId) || !in_array($postedClassId, $classIds, true) || $postedDate !== $today) {
            throw new RuntimeException('Absensi manual hanya tersedia hari ini untuk kelas yang dapat Anda kelola.');
        }
        $selectedStudents = $_POST['selected_students'] ?? [];
        $bulkStatus = $_POST['bulk_status'] ?? '';
        $attendanceNotes = $_POST['attendance'] ?? [];
        if (!is_array($selectedStudents) || !is_array($attendanceNotes)) {
            throw new RuntimeException('Data absensi tidak valid.');
        }
        if (!$selectedStudents) {
            throw new RuntimeException('Pilih minimal satu siswa untuk diabsen.');
        }
        if (!is_string($bulkStatus) || !in_array($bulkStatus, ['hadir', 'izin', 'sakit', 'alpa'], true)) {
            throw new RuntimeException('Pilih status absensi yang valid.');
        }

        $pdo->beginTransaction();
        $studentCheck = $pdo->prepare("SELECT id_siswa FROM siswa WHERE id_siswa = ? AND id_kelas = ? AND status = 'Aktif' LIMIT 1");
        $attendanceCheck = $pdo->prepare('SELECT id_absen FROM absen WHERE id_siswa = ? AND id_kelas = ? AND tanggal = ? ORDER BY id_absen DESC LIMIT 1 FOR UPDATE');
        $attendanceUpdate = $pdo->prepare("
            UPDATE absen
            SET id_user = ?, status = ?, metode = 'Manual', keterangan = ?,
                waktu_masuk = CASE WHEN ? = 'hadir' THEN CURRENT_TIMESTAMP ELSE NULL END,
                waktu_keluar = CASE WHEN ? = 'hadir' THEN waktu_keluar ELSE NULL END
            WHERE id_absen = ?
        ");
        $attendanceInsert = $pdo->prepare("
            INSERT INTO absen (id_siswa, id_kelas, id_user, tanggal, waktu_masuk, waktu_keluar, status, metode, keterangan)
            VALUES (?, ?, ?, ?, CASE WHEN ? = 'hadir' THEN CURRENT_TIMESTAMP ELSE NULL END, NULL, ?, 'Manual', ?)
        ");
        $savedCount = 0;
        $processedStudents = [];
        foreach ($selectedStudents as $selectedStudentId) {
            $studentId = filter_var($selectedStudentId, FILTER_VALIDATE_INT);
            if (!$studentId) {
                throw new RuntimeException('Pilihan siswa tidak valid.');
            }
            if (isset($processedStudents[$studentId])) {
                continue;
            }
            $processedStudents[$studentId] = true;
            $status = $bulkStatus;
            $studentCheck->execute([$studentId, $postedClassId]);
            if (!$studentCheck->fetchColumn()) {
                throw new RuntimeException('Siswa tidak terdaftar pada kelas yang dipilih.');
            }
            $entry = $attendanceNotes[$studentId] ?? [];
            $note = is_array($entry) ? ($entry['keterangan'] ?? '') : '';
            $note = is_string($note) ? trim($note) : '';
            $note = function_exists('mb_substr') ? mb_substr($note, 0, 500, 'UTF-8') : substr($note, 0, 500);
            $attendanceCheck->execute([$studentId, $postedClassId, $today]);
            $attendanceId = $attendanceCheck->fetchColumn();
            if ($attendanceId) {
                $attendanceUpdate->execute([$userId, $status, $note, $status, $status, $attendanceId]);
            } else {
                $attendanceInsert->execute([$studentId, $postedClassId, $userId, $today, $status, $status, $note]);
            }
            $savedCount++;
        }
        $pdo->commit();
        $_SESSION['teacher_attendance_notice'] = $savedCount > 0
            ? "$savedCount catatan absensi berhasil disimpan."
            : 'Tidak ada perubahan absensi untuk disimpan.';
        $_SESSION['teacher_attendance_notice_type'] = 'success';
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $noticeType = 'error';
        $_SESSION['teacher_attendance_notice'] = $error instanceof RuntimeException
            ? $error->getMessage()
            : 'Absensi gagal disimpan. Silakan coba lagi.';
        $_SESSION['teacher_attendance_notice_type'] = 'error';
        if (!$error instanceof RuntimeException) {
            error_log('Gagal menyimpan absensi guru: ' . $error->getMessage());
        }
    }
    $redirectClass = is_string($postedClassId) && in_array($postedClassId, $classIds, true) ? $postedClassId : '';
    header('Location: ' . appUrl('app/teacher/dashboard.php') . '?kelas_absen=' . rawurlencode($redirectClass) . '&attendance_date=' . rawurlencode($today) . '#view-absensi-siswa');
    exit;
}

$todayStats = ['total' => 0, 'hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0];
$recentAttendance = [];
if ($classIds) {
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT s.id_siswa) AS total,
            COUNT(DISTINCT CASE WHEN a.status IN ('hadir', 'terlambat') THEN s.id_siswa END) AS hadir,
            COUNT(DISTINCT CASE WHEN a.status = 'terlambat' OR (a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00') THEN s.id_siswa END) AS terlambat,
            COUNT(DISTINCT CASE WHEN a.status = 'izin' THEN s.id_siswa END) AS izin,
            COUNT(DISTINCT CASE WHEN a.status = 'sakit' THEN s.id_siswa END) AS sakit,
            COUNT(DISTINCT CASE WHEN a.status = 'alpa' THEN s.id_siswa END) AS alpa
        FROM siswa s
        LEFT JOIN absen a ON a.id_siswa = s.id_siswa AND a.tanggal = ? AND a.id_kelas = s.id_kelas
        WHERE s.status = 'Aktif' AND s.id_kelas IN ($classPlaceholders)
    ");
    $stmt->execute(array_merge([$today], $classIds));
    $todayStats = array_merge($todayStats, $stmt->fetch(PDO::FETCH_ASSOC) ?: []);

    $stmt = $pdo->prepare("
        SELECT a.tanggal, a.waktu_masuk,
            CASE WHEN a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00' THEN 'terlambat' ELSE a.status END AS status,
            s.nama, k.kode_kelas
        FROM absen a
        JOIN siswa s ON s.id_siswa = a.id_siswa
        JOIN kelas k ON k.id_kelas = a.id_kelas
        WHERE a.id_kelas IN ($classPlaceholders)
        ORDER BY a.tanggal DESC, a.waktu_masuk DESC
        LIMIT 6
    ");
    $stmt->execute($classIds);
    $recentAttendance = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
$attendancePercent = (int) $todayStats['total'] > 0
    ? (int) round((int) $todayStats['hadir'] / (int) $todayStats['total'] * 100)
    : 0;
$todaySchedules = array_values(array_filter($schedules, static fn($schedule) => $schedule['hari'] === $todayName));

$reportPeriod = $getString('laporan_periode', 'Bulanan');
if (!in_array($reportPeriod, ['Harian', 'Mingguan', 'Bulanan', 'Per Semester'], true)) {
    $reportPeriod = 'Bulanan';
}
$reportStart = match ($reportPeriod) {
    'Harian' => $today,
    'Mingguan' => date('Y-m-d', strtotime('monday this week', strtotime($today))),
    'Per Semester' => sprintf('%s-%02d-01', date('Y'), date('n') <= 6 ? 1 : 7),
    default => date('Y-m-01', strtotime($today)),
};
$reportSchoolDaysByClass = [];
foreach ($classIds as $classId) {
    $reportSchoolDaysByClass[$classId] = countScheduledSchoolDays(
        $reportStart,
        $today,
        $classScheduledWeekdays[$classId] ?? []
    );
}
$monthNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$reportPeriodLabel = match ($reportPeriod) {
    'Harian' => date('d-m-Y', strtotime($reportStart)),
    'Mingguan' => date('d-m-Y', strtotime($reportStart)) . ' - ' . date('d-m-Y', strtotime($today)),
    'Per Semester' => (date('n') <= 6 ? 'Semester 1' : 'Semester 2') . ' (' . date('d-m-Y', strtotime($reportStart)) . ' - ' . date('d-m-Y', strtotime($today)) . ')',
    default => $monthNames[(int) date('n', strtotime($reportStart))] . ' ' . date('Y', strtotime($reportStart)),
};
$reportClassId = $getString('laporan_kelas');
if (!in_array($reportClassId, $classIds, true)) {
    $reportClassId = '';
}
$reportStatus = $getString('laporan_status');
if (!in_array($reportStatus, ['', 'hadir', 'terlambat', 'izin', 'sakit', 'alpa'], true)) {
    $reportStatus = '';
}
$reportRows = [];
if ($classIds) {
    $reportFilterIds = $reportClassId !== '' ? [$reportClassId] : $classIds;
    $reportPlaceholders = implode(',', array_fill(0, count($reportFilterIds), '?'));
    $stmt = $pdo->prepare("
        SELECT s.id_siswa, s.id_kelas, s.nama, s.nosis, k.kode_kelas,
            COALESCE(SUM(a.status IN ('hadir', 'terlambat')), 0) AS hadir,
            COALESCE(SUM(a.status = 'terlambat' OR (a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00')), 0) AS terlambat,
            MAX(a.waktu_masuk) AS waktu_absen_terakhir,
            COALESCE(SUM(a.status = 'izin'), 0) AS izin,
            COALESCE(SUM(a.status = 'sakit'), 0) AS sakit,
            COALESCE(SUM(a.status = 'alpa'), 0) AS alpa,
            COUNT(a.id_absen) AS total_hari
        FROM siswa s
        JOIN kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN absen a ON a.id_siswa = s.id_siswa AND a.id_kelas = s.id_kelas AND a.tanggal BETWEEN ? AND ?
        WHERE s.status = 'Aktif' AND s.id_kelas IN ($reportPlaceholders)
        GROUP BY s.id_siswa, s.id_kelas, s.nama, s.nosis, k.kode_kelas
        ORDER BY k.kode_kelas, s.nama
    ");
    $stmt->execute(array_merge([$reportStart, $today], $reportFilterIds));
    $reportRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($reportStatus !== '') {
        $reportRows = array_values(array_filter($reportRows, static fn($row) => (int) $row[$reportStatus] > 0));
    }
}

$attendanceDate = $validDate($getString('attendance_date', $today), $today);
$attendanceClassId = $getString('kelas_absen');
if (!in_array($attendanceClassId, $classIds, true)) {
    $attendanceClassId = '';
}
$attendanceSearch = function_exists('mb_substr')
    ? mb_substr($getString('absensi_cari'), 0, 100, 'UTF-8')
    : substr($getString('absensi_cari'), 0, 100);
$attendanceRows = [];
if ($attendanceClassId !== '') {
    $attendanceFilterIds = [$attendanceClassId];
    $attendancePlaceholders = implode(',', array_fill(0, count($attendanceFilterIds), '?'));
    $sql = "
        SELECT s.id_siswa, s.nama, s.nosis, k.kode_kelas, a.tanggal, a.waktu_masuk,
            a.waktu_keluar,
            CASE WHEN a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00' THEN 'terlambat' ELSE a.status END AS status,
            a.keterangan
        FROM siswa s
        JOIN kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN absen a ON a.id_siswa = s.id_siswa AND a.id_kelas = s.id_kelas AND a.tanggal = ?
        WHERE s.status = 'Aktif' AND s.id_kelas IN ($attendancePlaceholders)
    ";
    $params = array_merge([$attendanceDate], $attendanceFilterIds);
    if ($attendanceSearch !== '') {
        $sql .= ' AND (s.nama LIKE ? OR s.nosis LIKE ?)';
        $searchPattern = '%' . $attendanceSearch . '%';
        $params[] = $searchPattern;
        $params[] = $searchPattern;
    }
    $sql .= ' ORDER BY k.kode_kelas, s.nama';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $attendanceRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
$reportStatusLabels = ['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Tanpa Keterangan'];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="app-base-path" content="<?= htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8') ?>">
    <meta name="theme-color" content="#0f1c33">
    <title><?= $isAdminUser ? 'Mode Guru Admin' : 'Dashboard Guru' ?> | Dental Presence</title>
    <link rel="icon" type="image/webp" href="<?= appUrl('assets/images/Logo-Sekolah.webp') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?= appUrl('assets/css/admin/admin.css') ?>">
    <link rel="stylesheet" href="<?= appUrl('assets/css/admin/admin-settings.css') ?>">
    <link rel="stylesheet" href="<?= appUrl('assets/css/teacher/teacher.css') ?>">
</head>

<body>
    <div id="app-layout" data-user-id="<?= $escape($userId) ?>" data-user-role="<?= $isAdminUser ? 'Admin' : 'Guru' ?>">
        <nav class="sidebar" id="sidebar" aria-label="Navigasi utama">
            <div class="sidebar-brand">
                <div class="brand-logo"><img src="<?= appUrl('assets/images/Logo-Sekolah.webp') ?>" alt="Logo sekolah"></div>
                <div class="brand-info"><span class="brand-title">DENTAL PRESENCE</span><span class="brand-subtitle">SMK Dental Asisten Sekesal Jakarta</span></div>
            </div>
            <ul class="sidebar-menu">
                <li class="sidebar-menu-header">Menu Utama</li>
                <li class="active"><a href="#view-dashboard"><i class="fa-solid fa-border-all" aria-hidden="true"></i><span class="menu-text">Dashboard</span></a></li>
                <li><a href="#<?= $classViewId ?>"><i class="fa-solid <?= $isAdminUser ? 'fa-school' : 'fa-calendar-days' ?>" aria-hidden="true"></i><span class="menu-text"><?= $isAdminUser ? 'Data Kelas' : 'Jadwal Mengajar' ?></span></a></li>
                <li><a href="#view-absensi-siswa"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i><span class="menu-text">Absensi Siswa</span></a></li>
                <li><a href="#view-laporan"><i class="fa-solid fa-file-lines" aria-hidden="true"></i><span class="menu-text">Laporan</span></a></li>
            </ul>
            <div class="sidebar-bottom">
                <li id="btnLogout"><i class="fa-solid fa-sign-out-alt" aria-hidden="true"></i><span class="menu-text">Keluar</span></li>
            </div>
        </nav>
        <div class="sidebar-backdrop" aria-hidden="true"></div>
        <nav class="mobile-bottom-nav" aria-label="Navigasi utama guru">
            <a href="#view-dashboard" class="mobile-nav-item" aria-label="Dashboard">
                <i class="fa-solid fa-border-all" aria-hidden="true"></i>
                <span>Beranda</span>
            </a>
            <a href="#<?= $classViewId ?>" class="mobile-nav-item" aria-label="<?= $isAdminUser ? 'Data Kelas' : 'Jadwal Mengajar' ?>">
                <i class="fa-solid <?= $isAdminUser ? 'fa-school' : 'fa-calendar-days' ?>" aria-hidden="true"></i>
                <span><?= $isAdminUser ? 'Kelas' : 'Jadwal' ?></span>
            </a>
            <a href="#view-absensi-siswa" class="mobile-nav-item mobile-nav-qr" aria-label="Absensi Siswa">
                <span class="mobile-nav-qr-icon"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i></span>
                <span>Absensi</span>
            </a>
            <a href="#view-laporan" class="mobile-nav-item" aria-label="Laporan">
                <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
                <span>Laporan</span>
            </a>
            <button type="button" class="mobile-nav-item mobile-nav-more" id="mobile-more-btn" aria-expanded="false" aria-controls="mobile-more-sheet">
                <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
                <span>Lainnya</span>
            </button>
        </nav>
        <div class="mobile-more-backdrop" id="mobile-more-backdrop" aria-hidden="true"></div>
        <section class="mobile-more-sheet" id="mobile-more-sheet" aria-label="Menu lainnya" aria-hidden="true">
            <div class="mobile-more-handle" aria-hidden="true"></div>
            <h2>Menu lainnya</h2>
            <div class="mobile-more-links">
                <button type="button" id="mobile-profile-btn"><i class="fa-solid fa-user" aria-hidden="true"></i><span>Profil</span></button>
                <button type="button" id="mobile-logout-btn"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i><span>Keluar</span></button>
            </div>
        </section>
        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button id="mobile-menu-btn" class="hamburger-btn" type="button" aria-label="Buka Menu" aria-controls="sidebar" aria-expanded="false"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
                    <div class="topbar-header-info">
                        <h2 id="page-title">Dashboard</h2>
                        <p class="page-subtitle" id="page-subtitle">Ringkasan mengajar dan kehadiran siswa hari ini</p>
                    </div>
                </div>
                <div class="topbar-right">
                    <?php if ($isAdminUser): ?>
                        <form class="mode-switch-form" method="post" action="<?= appUrl('api/auth/switch-mode.php') ?>">
                            <input type="hidden" name="csrf_token" value="<?= $escape($modeSwitchCsrfToken) ?>">
                            <input type="hidden" name="mode" value="Admin">
                            <button class="btn btn-outline mode-switch-button" type="submit"><i class="fa-solid fa-user-gear" aria-hidden="true"></i> Mode Admin</button>
                        </form>
                    <?php endif; ?>
                    <div class="notification-center" id="notificationCenter">
                        <button class="icon-btn-notif" id="notifBtn" type="button" aria-label="Notifikasi" title="Notifikasi" aria-haspopup="true" aria-expanded="false" aria-controls="notificationPopover"><i class="fa-regular fa-bell" aria-hidden="true"></i><span class="notification-unread-badge" id="notificationUnreadBadge" hidden></span></button>
                        <section class="notification-popover" id="notificationPopover" aria-label="Pusat notifikasi" hidden>
                            <div class="notification-popover-header">
                                <div>
                                    <h3>Notifikasi</h3>
                                    <p>Menampilkan notifikasi.</p>
                                </div><button type="button" class="close-modal notification-close-button" id="notificationClose" aria-label="Tutup notifikasi"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                            </div>
                            <div class="notification-popover-actions"><button type="button" id="notificationMarkAllRead">Tandai semua dibaca</button></div>
                            <div class="notification-list" id="notificationList" aria-live="polite"></div>
                            <p class="notification-empty" id="notificationEmpty">Belum ada notifikasi.</p>
                        </section>
                    </div>
                    <div class="profile-trigger" id="profileTrigger" title="Profil Pengguna">
                        <div class="avatar avatar-purple"><?= $escape($initial) ?></div>
                    </div>
                </div>
            </header>

            <div class="content-wrapper" id="feature-views">
                <section id="view-dashboard" class="view-section active">
                    <div class="exec-summary-card">
                        <div class="exec-card-header"><span class="exec-card-label">RINGKASAN EKSEKUTIF</span>
                            <h2 class="exec-card-title"><?= $isAdminUser ? 'Ringkasan Absensi Sekolah' : 'Aktivitas Mengajar Hari Ini' ?></h2>
                            <p class="exec-card-date"><?= $escape($profile['nama']) ?> · <?= $escape($todayName) ?>, <?= date('d M Y') ?></p>
                        </div>
                        <div class="exec-stats-grid">
                            <div class="exec-stat-col">
                                <div class="exec-stat-num"><?= $attendancePercent ?>%</div>
                                <div class="exec-stat-label">Kehadiran Siswa</div>
                                <div class="exec-stat-desc"><?= (int) $todayStats['hadir'] ?> dari <?= (int) $todayStats['total'] ?> siswa hadir</div>
                            </div>
                            <div class="exec-stat-col">
                                <div class="exec-stat-num"><?= $isAdminUser ? count($classes) : count($todaySchedules) ?></div>
                                <div class="exec-stat-label"><?= $isAdminUser ? 'Kelas Aktif' : 'Jadwal Hari Ini' ?></div>
                                <div class="exec-stat-desc"><?= $isAdminUser ? 'Kelas tersedia untuk absensi manual' : 'Mata pelajaran terjadwal' ?></div>
                            </div>
                            <div class="exec-stat-col">
                                <div class="exec-stat-num"><?= $isAdminUser ? 'Guru' : count($classes) ?></div>
                                <div class="exec-stat-label"><?= $isAdminUser ? 'Mode Aktif' : 'Kelas Diajar' ?></div>
                                <div class="exec-stat-desc"><?= $isAdminUser ? 'Mode Guru Admin' : 'Kelas dengan jadwal atau tanggung jawab aktif' ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="teacher-section-heading">
                        <div><span class="teacher-kicker">KEHADIRAN HARI INI</span>
                            <h2>Statistik Siswa</h2>
                        </div><span class="teacher-scope-label"><?= $isAdminUser ? 'Semua kelas aktif' : 'Kelas yang Anda ajar' ?></span>
                    </div>
                    <div class="stats-grid-siswa teacher-stats">
                        <article class="stat-card"><span class="stat-card-label">TOTAL SISWA</span><strong class="stat-card-value text-dark"><?= (int) $todayStats['total'] ?></strong></article>
                        <article class="stat-card"><span class="stat-card-label">HADIR</span><strong class="stat-card-value text-green"><?= (int) $todayStats['hadir'] ?></strong></article>
                        <article class="stat-card"><span class="stat-card-label">TERLAMBAT</span><strong class="stat-card-value text-orange"><?= (int) $todayStats['terlambat'] ?></strong></article>
                        <article class="stat-card"><span class="stat-card-label">IZIN / SAKIT</span><strong class="stat-card-value text-blue"><?= (int) $todayStats['izin'] + (int) $todayStats['sakit'] ?></strong></article>
                        <article class="stat-card"><span class="stat-card-label">TANPA KETERANGAN</span><strong class="stat-card-value text-red"><?= (int) $todayStats['alpa'] ?></strong></article>
                        <article class="stat-card teacher-attendance-rate"><span class="stat-card-label">KEHADIRAN</span><strong class="stat-card-value text-green"><?= $attendancePercent ?>%</strong></article>
                    </div>
                    <div class="teacher-dashboard-grid">
                        <article class="card teacher-table-card">
                            <div class="card-header-flex">
                                <div><span class="teacher-kicker"><?= $isAdminUser ? 'ABSENSI MANUAL' : 'JADWAL HARI INI' ?></span>
                                    <h4><?= $isAdminUser ? 'Pilih Kelas' : $escape($todayName) ?></h4>
                                </div><a class="btn-link-all" href="#<?= $classViewId ?>"><?= $isAdminUser ? 'Semua kelas' : 'Semua jadwal' ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                            </div>
                            <div class="table-scroll-wrap">
                                <table class="data-table-clean">
                                    <thead>
                                        <?php if ($isAdminUser): ?>
                                            <tr><th>KELAS</th><th></th></tr>
                                        <?php else: ?>
                                            <tr>
                                            <th>MATA PELAJARAN</th>
                                            <th>KELAS</th>
                                            <th>DURASI</th>
                                            <th></th>
                                        </tr>
                                        <?php endif; ?>
                                    </thead>
                                    <tbody>
                                        <?php if ($isAdminUser): ?>
                                            <?php if (!$classes): ?><tr><td colspan="2" class="teacher-empty-cell">Belum ada kelas aktif.</td></tr>
                                            <?php else: foreach ($classes as $class): ?><tr>
                                                <td><span class="teacher-class-tag"><?= $escape($class['kode_kelas']) ?></span></td>
                                                <td><a class="btn teacher-action-button" href="<?= appUrl('app/teacher/dashboard.php') ?>?kelas_absen=<?= rawurlencode((string) $class['id_kelas']) ?>&amp;attendance_date=<?= rawurlencode($today) ?>#view-absensi-siswa"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Absensi</a></td>
                                            </tr><?php endforeach; endif; ?>
                                        <?php elseif (!$todaySchedules): ?><tr>
                                                <td colspan="4" class="teacher-empty-cell">Tidak ada jadwal mengajar hari ini.</td>
                                            </tr>
                                            <?php else: foreach ($todaySchedules as $schedule): ?><tr>
                                                    <td><?= $escape($schedule['nama_mapel']) ?></td>
                                                    <td><span class="teacher-class-tag"><?= $escape($schedule['kode_kelas']) ?></span></td>
                                                    <td><?= (int) $schedule['durasi'] ?> menit</td>
                                                    <td><a class="btn teacher-action-button" href="<?= appUrl('app/teacher/dashboard.php') ?>?kelas_absen=<?= rawurlencode((string) $schedule['id_kelas']) ?>&amp;attendance_date=<?= rawurlencode($today) ?>#view-absensi-siswa"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Absensi</a></td>
                                                </tr><?php endforeach;
                                                endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                        <article class="card teacher-recent-card">
                            <div class="card-header-flex">
                                <div><span class="teacher-kicker">AKTIVITAS TERBARU</span>
                                    <h4>Absensi Siswa</h4>
                                </div><a class="btn-link-all" href="#view-absensi-siswa">Lihat semua <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                            </div>
                            <?php if (!$recentAttendance): ?><p class="teacher-empty-note"><?= $isAdminUser ? 'Belum ada catatan absensi pada kelas aktif.' : 'Belum ada catatan absensi pada kelas yang Anda ajar.' ?></p>
                            <?php else: ?><ul class="teacher-activity-list"><?php foreach ($recentAttendance as $item): ?><li><span class="teacher-activity-dot" aria-hidden="true"></span>
                                            <div><strong><?= $escape($item['nama']) ?></strong>
                                                <p><?= $escape($item['kode_kelas']) ?> · <?= $escape($reportStatusLabels[$item['status']] ?? ucfirst((string) $item['status'])) ?></p>
                                            </div><time><?= $escape(date('d M', strtotime($item['tanggal']))) ?></time>
                                        </li><?php endforeach; ?></ul><?php endif; ?>
                        </article>
                    </div>
                </section>

                <section id="<?= $classViewId ?>" class="view-section">
                    <div class="page-inner-header">
                        <div class="page-inner-title"><i class="fa-solid <?= $isAdminUser ? 'fa-school' : 'fa-calendar-days' ?> page-icon" aria-hidden="true"></i>
                            <h2><?= $isAdminUser ? 'Data Kelas' : 'Jadwal Mengajar' ?></h2>
                        </div>
                    </div>
                    <p class="teacher-page-intro"><?= $isAdminUser ? 'Pilih salah satu kelas aktif untuk melihat dan mengubah absensi siswa.' : 'Daftar jadwal mata pelajaran dan kelas yang ditugaskan kepada Anda.' ?></p>
                    <div class="card teacher-table-card">
                        <div class="table-scroll-wrap">
                            <table class="data-table-clean">
                                <thead>
                                    <?php if ($isAdminUser): ?>
                                        <tr><th>KELAS</th><th>STATUS</th><th></th></tr>
                                    <?php else: ?>
                                        <tr>
                                            <th>HARI</th>
                                            <th>MATA PELAJARAN</th>
                                            <th>KELAS</th>
                                            <th>DURASI</th>
                                            <th></th>
                                        </tr>
                                    <?php endif; ?>
                                </thead>
                                <tbody>
                                    <?php if ($isAdminUser): ?>
                                        <?php if (!$classes): ?><tr><td colspan="3" class="teacher-empty-cell">Belum ada kelas aktif.</td></tr>
                                        <?php else: foreach ($classes as $class): ?><tr>
                                            <td><span class="teacher-class-tag"><?= $escape($class['kode_kelas']) ?></span></td>
                                            <td>Aktif</td>
                                            <td><a class="btn teacher-action-button" href="<?= appUrl('app/teacher/dashboard.php') ?>?kelas_absen=<?= rawurlencode((string) $class['id_kelas']) ?>&amp;attendance_date=<?= rawurlencode($today) ?>#view-absensi-siswa"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Absensi Siswa</a></td>
                                        </tr><?php endforeach; endif; ?>
                                    <?php elseif (!$schedules): ?><tr>
                                            <td colspan="5" class="teacher-empty-cell">Belum ada jadwal mengajar yang aktif.</td>
                                        </tr>
                                        <?php else: foreach ($schedules as $schedule): ?><tr>
                                                <td><span class="teacher-day-tag<?= $schedule['hari'] === $todayName ? ' is-today' : '' ?>"><?= $escape($schedule['hari']) ?></span></td>
                                                <td><?= $escape($schedule['nama_mapel']) ?></td>
                                                <td><span class="teacher-class-tag"><?= $escape($schedule['kode_kelas']) ?></span></td>
                                                <td><?= (int) $schedule['durasi'] ?> menit</td>
                                                <td><a class="btn teacher-action-button" href="<?= appUrl('app/teacher/dashboard.php') ?>?kelas_absen=<?= rawurlencode((string) $schedule['id_kelas']) ?>&amp;attendance_date=<?= rawurlencode($today) ?>#view-absensi-siswa"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Absensi Siswa</a></td>
                                            </tr><?php endforeach;
                                            endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if (!$isAdminUser): ?><p class="teacher-data-note">Data jadwal yang tersedia mencatat hari dan durasi; jam mulai dan ruang belum tersedia di sistem.</p><?php endif; ?>
                    </div>
                </section>

                <section id="view-absensi-siswa" class="view-section">
                    <div class="page-inner-header">
                        <div class="page-inner-title"><i class="fa-solid fa-clipboard-check page-icon" aria-hidden="true"></i>
                            <h2>Absensi Siswa</h2>
                        </div>
                    </div>
                    <p class="teacher-page-intro">Pilih kelas terlebih dahulu untuk melihat daftar siswa dan status absensinya.</p>
                    <form class="teacher-filter-card" method="get" action="<?= appUrl('app/teacher/dashboard.php') ?>#view-absensi-siswa">
                        <label class="teacher-filter-field"><span>Kelas</span>
                            <select name="kelas_absen" required>
                                <option value=""><?= $classes ? 'Pilih kelas' : 'Belum ada kelas yang dapat dikelola' ?></option>
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?= $escape($class['id_kelas']) ?>" <?= $attendanceClassId === $class['id_kelas'] ? 'selected' : '' ?>><?= $escape($class['kode_kelas']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="teacher-filter-field"><span>Tanggal</span><input type="date" name="attendance_date" value="<?= $escape($attendanceDate) ?>"></label>
                        <label class="teacher-filter-field teacher-search-field"><span>Cari siswa</span><input type="search" name="absensi_cari" value="<?= $escape($attendanceSearch) ?>" placeholder="Nama atau nomor siswa"></label>
                        <button class="btn teacher-filter-button" type="submit" <?= !$classes ? 'disabled' : '' ?>><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Terapkan</button>
                    </form>
                    <?php if ($attendanceNotice !== ''): ?><p class="teacher-attendance-notice<?= $attendanceNoticeType === 'error' ? ' is-error' : '' ?>" role="status"><?= $escape($attendanceNotice) ?></p><?php endif; ?>
                    <?php if ($attendanceClassId === ''): ?>
                        <div class="card teacher-class-required" role="status">
                            <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                            <div class="teacher-class-required-copy">
                                <p>Silakan pilih kelas terlebih dahulu untuk melihat data absensi siswa.</p>
                                <a class="btn teacher-action-button" href="#<?= $classViewId ?>">
                                    <i class="fa-solid <?= $isAdminUser ? 'fa-school' : 'fa-calendar-days' ?>" aria-hidden="true"></i>
                                    <?= $isAdminUser ? 'Lihat Data Kelas' : 'Lihat Jadwal &amp; Pilih Kelas' ?>
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                    <form method="post" action="<?= appUrl('app/teacher/dashboard.php') ?>#view-absensi-siswa" class="teacher-table-card teacher-attendance-form">
                        <input type="hidden" name="action" value="save_attendance">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                        <input type="hidden" name="kelas_absen" value="<?= $escape($attendanceClassId) ?>">
                        <input type="hidden" name="attendance_date" value="<?= $escape($attendanceDate) ?>">
                        <div class="teacher-attendance-toolbar">
                            <label class="teacher-select-all"><input id="selectAllStudents" type="checkbox" aria-label="Pilih semua siswa" <?= $attendanceDate !== $today || $attendanceClassId === '' || !$attendanceRows ? 'disabled' : '' ?>><span>Pilih Semua</span></label>
                            <div class="teacher-bulk-actions">
                                <label class="teacher-bulk-status-label" for="bulkAttendanceStatus">Status terpilih</label>
                                <select id="bulkAttendanceStatus" name="bulk_status" class="teacher-bulk-status" required <?= $attendanceDate !== $today || $attendanceClassId === '' || !$attendanceRows ? 'disabled' : '' ?>>
                                    <option value="">Pilih status</option>
                                    <option value="hadir">Hadir</option>
                                    <option value="izin">Izin</option>
                                    <option value="sakit">Sakit</option>
                                    <option value="alpa">Tanpa Keterangan</option>
                                </select>
                                <button class="btn teacher-filter-button" id="saveSelectedAttendance" type="submit" <?= $attendanceDate !== $today || $attendanceClassId === '' || !$attendanceRows ? 'disabled' : '' ?>><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan</button>
                            </div>
                            <p class="teacher-selected-count" id="selectedStudentCount" aria-live="polite">0 siswa dipilih</p>
                        </div>
                        <div class="table-scroll-wrap">
                            <table class="data-table-clean">
                                <thead>
                                    <tr>
                                        <th class="teacher-select-column"><span class="sr-only">Pilih</span></th>
                                        <th>SISWA</th>
                                        <th>NOMOR SISWA</th>
                                        <th>KELAS</th>
                                        <th>JAM MASUK</th>
                                        <th>JAM PULANG</th>
                                        <th>STATUS</th>
                                        <th>KETERANGAN</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$attendanceRows): ?><tr>
                                            <td colspan="8" class="teacher-empty-cell">Tidak ada siswa pada filter ini.</td>
                                        </tr>
                                        <?php else: foreach ($attendanceRows as $row): $status = (string) ($row['status'] ?? '');
                                            $studentId = (int) $row['id_siswa'];
                                            $statusClass = $status !== '' ? strtolower($status) : 'belum-absen';
                                            $statusLabel = $status !== '' ? ($reportStatusLabels[$status] ?? ucfirst($status)) : 'Belum Absen'; ?><tr>
                                                <td class="teacher-select-column"><input class="teacher-student-checkbox" type="checkbox" name="selected_students[]" value="<?= $studentId ?>" aria-label="Pilih <?= $escape($row['nama']) ?>" <?= $attendanceDate !== $today || $attendanceClassId === '' ? 'disabled' : '' ?>></td>
                                                <td><?= $escape($row['nama']) ?></td>
                                                <td><?= $escape($row['nosis']) ?></td>
                                                <td><?= $escape($row['kode_kelas']) ?></td>
                                                <td><?= $escape($row['waktu_masuk'] ? date('H:i', strtotime($row['waktu_masuk'])) : '-') ?></td>
                                                <td><?= $escape($row['waktu_keluar'] ? date('H:i', strtotime($row['waktu_keluar'])) : '-') ?></td>
                                                <td><span class="teacher-status-tag status-<?= $escape($statusClass) ?>"><?= $escape($statusLabel) ?></span></td>
                                                <td><input class="teacher-row-note" type="text" name="attendance[<?= $studentId ?>][keterangan]" value="<?= $escape($row['keterangan'] ?? '') ?>" maxlength="500" aria-label="Keterangan <?= $escape($row['nama']) ?>" <?= $attendanceDate !== $today || $attendanceClassId === '' ? 'disabled' : '' ?>></td>
                                            </tr><?php endforeach;
                                            endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </form>
                    <?php endif; ?>
                </section>

                <section id="view-laporan" class="view-section">
                    <div class="page-inner-header">
                        <div class="page-inner-title"><i class="fa-solid fa-file-lines page-icon" aria-hidden="true"></i>
                            <h2>Laporan</h2>
                        </div>
                    </div>
                    <form class="laporan-filter-card teacher-report-filters" method="get" action="<?= appUrl('app/teacher/dashboard.php') ?>#view-laporan">
                        <div class="laporan-filter-row">
                            <div class="laporan-field"><label for="laporanJenisSelect">Jenis Laporan</label>
                                <div class="select-input-box"><select id="laporanJenisSelect" disabled>
                                        <option>Rekap Kehadiran Siswa</option>
                                    </select></div>
                            </div>
                            <div class="laporan-field"><label for="laporanPeriodeSelect">Periode</label>
                                <div class="select-input-box"><select id="laporanPeriodeSelect" name="laporan_periode">
                                        <option <?= $reportPeriod === 'Harian' ? 'selected' : '' ?>>Harian</option>
                                        <option <?= $reportPeriod === 'Mingguan' ? 'selected' : '' ?>>Mingguan</option>
                                        <option <?= $reportPeriod === 'Bulanan' ? 'selected' : '' ?>>Bulanan</option>
                                        <option <?= $reportPeriod === 'Per Semester' ? 'selected' : '' ?>>Per Semester</option>
                                    </select></div>
                            </div>
                            <div class="laporan-field"><label for="laporanKelasSelect">Kelas</label>
                                <div class="select-input-box"><select id="laporanKelasSelect" name="laporan_kelas">
                                        <option value="">Semua Kelas</option><?php foreach ($classes as $class): ?><option value="<?= $escape($class['id_kelas']) ?>" <?= $reportClassId === $class['id_kelas'] ? 'selected' : '' ?>><?= $escape($class['kode_kelas']) ?></option><?php endforeach; ?>
                                    </select></div>
                            </div>
                            <div class="laporan-field"><label for="laporanStatusSelect">Keterangan</label>
                                <div class="select-input-box"><select id="laporanStatusSelect" name="laporan_status">
                                        <option value="">Semua Keterangan</option><?php foreach ($reportStatusLabels as $value => $label): ?><option value="<?= $escape($value) ?>" <?= $reportStatus === $value ? 'selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?>
                                    </select></div>
                            </div>
                            <div class="laporan-export-actions teacher-report-actions"><button class="btn teacher-filter-button" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> Tampilkan</button><button class="btn btn-outline" id="btnExportExcel" type="button"><i class="fa-solid fa-file-excel text-green" aria-hidden="true"></i> Excel</button><button class="btn btn-outline" id="btnCetakLaporan" type="button"><i class="fa-solid fa-print text-blue" aria-hidden="true"></i> Cetak</button></div>
                        </div>
                    </form>
                    <div class="card abs-laporan-table-card teacher-table-card" id="laporan-card-hasil">
                        <header class="qr-school-header print-school-header">
                            <img src="<?= appUrl('assets/images/Logo-Sekolah.webp') ?>" alt="Logo SMK Dental Asisten Sekesal Jakarta" width="88" height="88">
                            <div class="qr-school-heading">
                                <p class="qr-school-foundation">Yayasan Hang Tuah</p>
                                <h1>SMK Dental Asisten Sekesal Jakarta</h1>
                                <p class="qr-school-label">Lembar Laporan Kehadiran</p>
                            </div>
                        </header>
                        <div class="qr-school-details print-school-details">
                            <span><strong>NPSN</strong> 20109319</span>
                            <span><strong>Akreditasi</strong> A</span>
                            <span><strong>Tahun Ajaran</strong> <?= $escape($academicYear) ?></span>
                        </div>
                        <div class="table-card-heading-clean">
                            <h4 id="laporanHasilJudul">Rekap Kehadiran Siswa</h4>
                            <p id="laporanHasilSubtitle">Periode: <?= $escape($reportPeriodLabel) ?></p>
                        </div>
                        <div class="table-scroll-wrap">
                            <table class="data-table-clean" id="exportTable">
                                <thead>
                                    <tr>
                                        <th data-sort-type="text">NAMA SISWA</th>
                                        <th data-sort-type="text">NOMOR SISWA</th>
                                        <th data-sort-type="text">KELAS</th>
                                        <th data-sort-type="number">HADIR</th>
                                        <th data-sort-type="number">TERLAMBAT</th>
                                        <th data-sort-type="datetime">ABSEN MASUK TERAKHIR</th>
                                        <th data-sort-type="number">IZIN</th>
                                        <th data-sort-type="number">SAKIT</th>
                                        <th data-sort-type="number">TANPA KETERANGAN</th>
                                        <th data-sort-type="number">% KEHADIRAN</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$reportRows): ?><tr>
                                            <td colspan="10" class="teacher-empty-cell">Tidak ada data untuk filter dan periode ini.</td>
                                        </tr>
                                        <?php else: foreach ($reportRows as $row):
                                            $expectedSchoolDays = $reportSchoolDaysByClass[(string) $row['id_kelas']] ?? 0;
                                            $percent = $expectedSchoolDays > 0
                                                ? min(100, (int) round((int) $row['hadir'] / $expectedSchoolDays * 100))
                                                : 0;
                                        ?><tr>
                                                <td><?= $escape($row['nama']) ?></td>
                                                <td><?= $escape($row['nosis']) ?></td>
                                                <td><?= $escape($row['kode_kelas']) ?></td>
                                                <td><?= (int) $row['hadir'] ?></td>
                                                <td><?= (int) $row['terlambat'] ?></td>
                                                <td><?= $escape($row['waktu_absen_terakhir'] ? date('d-m-Y H:i', strtotime($row['waktu_absen_terakhir'])) : '-') ?></td>
                                                <td><?= (int) $row['izin'] ?></td>
                                                <td><?= (int) $row['sakit'] ?></td>
                                                <td><?= (int) $row['alpa'] ?></td>
                                                <td><?= $percent ?>%</td>
                                            </tr><?php endforeach;
                                            endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </div>
        </main>

        <div class="modal-overlay" id="profileModal" role="dialog" aria-modal="true" aria-labelledby="profileModalTitle" aria-hidden="true">
            <div class="modal-content modal-profil-container">
                <div class="modal-header profile-modal-header">
                    <div class="modal-title-wrap"><i class="fa-regular fa-user modal-title-icon" aria-hidden="true"></i>
                        <h3 id="profileModalTitle">Profil</h3>
                    </div>
                    <button type="button" class="close-modal" id="btnCloseProfileModal" aria-label="Tutup modal profil"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                </div>
                <div class="profil-cards-grid">
                    <div class="profil-card profil-card-personal">
                        <div class="profil-card-personal-top">
                            <div class="profil-personal-centered">
                                <div class="avatar-large avatar-purple-solid" id="profileAvatarModal"><?= $escape($initial) ?></div>
                                <div class="profil-identity-center">
                                    <h3 class="profil-fullname" id="profilNamaDisplay"><?= $escape($profile['nama']) ?></h3>
                                    <p class="profil-position" id="profilRoleDisplay"><?= $escape($profile['role']) ?></p>
                                </div>
                            </div>
                        </div>
                        <div class="profil-card-divider"></div>
                        <div class="profil-info-list">
                            <div class="profil-info-row"><span class="profil-info-label">Nama Lengkap</span>
                                <div class="profil-info-value"><?= $escape($profile['nama']) ?></div>
                            </div>
                            <div class="profil-info-row"><span class="profil-info-label">Jabatan</span>
                                <div class="profil-info-value"><?= $escape($profile['jabatan']) ?></div>
                            </div>
                            <div class="profil-info-row"><span class="profil-info-label">Bergabung Sejak</span>
                                <div class="profil-info-value"><?= $escape(date('d M Y', strtotime($profile['created_at']))) ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="profil-card profil-card-school">
                        <div class="profil-card-school-header">
                            <h4 class="profil-school-title">Profil Sekolah</h4>
                            <p class="profil-school-subtitle">Informasi umum satuan pendidikan</p>
                        </div>
                        <div class="profil-card-divider"></div>
                        <div class="profil-school-grid">
                            <div class="profil-school-item"><span class="profil-info-label">Nama Sekolah</span><span class="profil-school-value">SMK DENTAL ASISTEN SEKESAL JAKARTA</span></div>
                            <div class="profil-school-item"><span class="profil-info-label">NPSN</span><span class="profil-school-value">20109319</span></div>
                            <div class="profil-school-item"><span class="profil-info-label">Yayasan</span><span class="profil-school-value">Yayasan Hang Tuah</span></div>
                            <div class="profil-school-item"><span class="profil-info-label">Tahun Ajaran</span><span class="profil-school-value"><?= $escape($academicYear) ?></span></div>
                            <div class="profil-school-item"><span class="profil-info-label">Akreditasi</span><span class="profil-school-value">A</span></div>
                            <div class="profil-school-item"><span class="profil-info-label">Total Kelas</span><span class="profil-school-value"><?= $schoolClassCount ?></span></div>
                            <div class="profil-school-item"><span class="profil-info-label">Tenaga Pendidik</span><span class="profil-school-value"><?= $schoolTeacherCount ?></span></div>
                        </div>
                        <div class="profil-school-note"><i class="fa-solid fa-circle-info note-icon" aria-hidden="true"></i>
                            <p>Untuk perubahan data sekolah atau data pribadi, silakan hubungi Admin sistem.</p>
                        </div>
                    </div>
                </div>
                <div class="profile-password-action"><button type="button" class="btn-profile-password" id="btnOpenChangePassword"><i class="fa-solid fa-key" aria-hidden="true"></i> Ganti Kata Sandi</button></div>
            </div>
        </div>
        <div class="modal-overlay profile-password-modal" id="changePasswordModal" role="dialog" aria-modal="true" aria-labelledby="changePasswordTitle" aria-hidden="true">
            <div class="modal-content change-password-dialog">
                <div class="modal-header">
                    <div class="modal-title-wrap"><i class="fa-solid fa-lock modal-title-icon" aria-hidden="true"></i>
                        <h3 id="changePasswordTitle">Ganti Kata Sandi</h3>
                    </div><button type="button" class="close-modal" id="btnCloseChangePassword" aria-label="Tutup modal ganti password"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                </div>
                <p class="change-password-help">Gunakan kata sandi baru minimal 8 karakter.</p>
                <form id="changePasswordForm" data-endpoint="<?= appUrl('api/user/teacher/change-password.php') ?>" novalidate>
                    <div class="profile-password-fields">
                        <div class="profile-password-field"><label for="currentPassword">Kata sandi saat ini</label>
                            <div class="password-input-wrap"><input type="password" id="currentPassword" name="current_password" autocomplete="current-password" required><button type="button" class="password-visibility-toggle" aria-label="Tampilkan kata sandi saat ini" aria-pressed="false" data-password-toggle="currentPassword" title="Tampilkan kata sandi"><i class="fa-regular fa-eye" aria-hidden="true"></i></button></div>
                        </div>
                        <div class="profile-password-field"><label for="newPassword">Kata sandi baru</label>
                            <div class="password-input-wrap"><input type="password" id="newPassword" name="new_password" autocomplete="new-password" minlength="8" required><button type="button" class="password-visibility-toggle" aria-label="Tampilkan kata sandi baru" aria-pressed="false" data-password-toggle="newPassword" title="Tampilkan kata sandi"><i class="fa-regular fa-eye" aria-hidden="true"></i></button></div>
                        </div>
                        <div class="profile-password-field"><label for="confirmPassword">Ulangi kata sandi baru</label>
                            <div class="password-input-wrap"><input type="password" id="confirmPassword" name="confirm_password" autocomplete="new-password" minlength="8" required><button type="button" class="password-visibility-toggle" aria-label="Tampilkan konfirmasi kata sandi" aria-pressed="false" data-password-toggle="confirmPassword" title="Tampilkan kata sandi"><i class="fa-regular fa-eye" aria-hidden="true"></i></button></div>
                        </div>
                    </div>
                    <div class="profile-password-footer">
                        <p id="changePasswordMessage" class="profile-password-message" role="status" aria-live="polite"></p><button type="submit" class="btn-profile-password" id="btnChangePassword"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Kata Sandi</button>
                    </div>
                </form>
            </div>
        </div>
        <div class="notification-toast-region" id="notificationToasts" aria-live="polite" aria-relevant="additions"></div>
    </div>
    <script type="module" src="<?= appUrl('assets/js/teacher/dashboard.js') ?>"></script>
</body>

</html>