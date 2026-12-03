<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/attendance-calendar.php';
require_once __DIR__ . '/../../api/auth/session.php';

requireRole('Admin');

if (($_SESSION['active_mode'] ?? 'Admin') !== 'Admin') {
    header('Location: ' . appUrl('app/teacher/dashboard.php'));
    exit;
}

// Get the ID of the currently logged-in user
$userId = $_SESSION['user_id'];
$settingsCsrfToken = $_SESSION['settings_csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['settings_csrf_token'] = $settingsCsrfToken;
$modeSwitchCsrfToken = $_SESSION['mode_switch_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['mode_switch_csrf'] = $modeSwitchCsrfToken;

// Retrieve the user's profile from the database
$stmt = $pdo->prepare("
    SELECT username_id, nama, jabatan, role, created_at
    FROM user
    WHERE id_user = ?
    LIMIT 1
");
$stmt->execute([$userId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    exit('Profil tidak ditemukan.');
}

$name = mb_strtoupper(mb_substr($profile['nama'], 0, 1, 'UTF-8'), 'UTF-8');

// Set up helpers to escape output and read text parameters
$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$requestHost = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_ADDR'] ?? '';
$requestScheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
$studentLoginUrl = $requestHost === '' ? appUrl('student') : $requestScheme . '://' . $requestHost . appUrl('student');
// Convert the stored attendance status to its display label
$attendanceStatusLabel = static fn($status) => in_array(strtolower((string) $status), ['alpa', 'tanpa_keterangan'], true)
    ? 'Tanpa Keterangan'
    : ucfirst((string) $status);
$getString = static function (string $key, string $default = ''): string {
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? $value : $default;
};

// Validate the date and monitoring filters from URL parameters
$today = date('Y-m-d');
$requestedClassDate = $getString('kelas_date', $today);
$parsedClassDate = DateTime::createFromFormat('!Y-m-d', $requestedClassDate);
$classAttendanceDate = $parsedClassDate && $parsedClassDate->format('Y-m-d') === $requestedClassDate
    ? $requestedClassDate
    : $today;
$requestedAttendanceDate = $getString('attendance_date', $today);
$parsedAttendanceDate = DateTime::createFromFormat('!Y-m-d', $requestedAttendanceDate);
$attendanceDate = $parsedAttendanceDate && $parsedAttendanceDate->format('Y-m-d') === $requestedAttendanceDate
    ? $requestedAttendanceDate
    : $today;
$monitoringPeriod = $getString('monitoring_period', '30');
if (!in_array($monitoringPeriod, ['7', '30', 'semester'], true)) {
    $monitoringPeriod = '30';
}
$monitoringPeriodLabel = match ($monitoringPeriod) {
    '7' => '7 hari terakhir',
    'semester' => 'semester ini',
    default => '30 hari terakhir',
};
$monitoringStartDate = match ($monitoringPeriod) {
    '7' => date('Y-m-d', strtotime('-6 days', strtotime($today))),
    'semester' => sprintf('%s-%02d-01', date('Y'), date('n') <= 6 ? 1 : 7),
    default => date('Y-m-d', strtotime('-29 days', strtotime($today))),
};
$activeClasses = $pdo->query("SELECT id_kelas, kode_kelas FROM kelas WHERE status = 'Aktif' ORDER BY kode_kelas")->fetchAll(PDO::FETCH_ASSOC);
$activeClassIds = array_map(static fn($class) => (string) $class['id_kelas'], $activeClasses);
$classScheduledWeekdays = getClassScheduledWeekdays($pdo, $activeClassIds);
$monitoringSchoolDaysByClass = [];
foreach ($activeClassIds as $classId) {
    $monitoringSchoolDaysByClass[$classId] = countScheduledSchoolDays(
        $monitoringStartDate,
        $today,
        $classScheduledWeekdays[$classId] ?? []
    );
}
$monitoringSearch = mb_substr(trim($getString('monitoring_search')), 0, 100, 'UTF-8');
$monitoringClassFilter = $getString('monitoring_kelas');
$attendanceSearch = mb_substr(trim($getString('attendance_search')), 0, 100, 'UTF-8');
$attendanceClassFilter = $getString('attendance_kelas');
$attendanceStatusFilter = strtolower($getString('attendance_status'));
if ($attendanceStatusFilter === 'alpa') {
    $attendanceStatusFilter = 'tanpa_keterangan';
}
if (!in_array($attendanceStatusFilter, ['', 'hadir', 'terlambat', 'izin', 'sakit', 'tanpa_keterangan'], true)) {
    $attendanceStatusFilter = '';
}
$reportType = $getString('laporan_jenis', 'Rekap Kehadiran Siswa');
if (!in_array($reportType, ['Rekap Kehadiran Siswa', 'Laporan Sekolah'], true)) {
    $reportType = 'Rekap Kehadiran Siswa';
}
$reportPeriodSelection = $getString('laporan_periode', 'Bulanan');
if (!in_array($reportPeriodSelection, ['Harian', 'Mingguan', 'Bulanan', 'Per Semester'], true)) {
    $reportPeriodSelection = 'Bulanan';
}
$reportClassFilter = $getString('laporan_kelas');
$reportStatusFilter = $getString('laporan_status');
if (!in_array($reportStatusFilter, ['', 'hadir', 'terlambat', 'izin', 'sakit', 'tanpa_keterangan'], true)) {
    $reportStatusFilter = '';
}

// Count active classes
$stmt = $pdo->prepare("
    SELECT COUNT(*) as total_kelas
    FROM kelas
    WHERE status = 'Aktif'
");

$stmt->execute();

$totalKelas = $stmt->fetchColumn();

// Count active students
$stmt = $pdo->prepare("
    SELECT COUNT(*) as total_siswa
    FROM siswa
    WHERE status = 'Aktif'
");

$stmt->execute();

$totalSiswa = $stmt->fetchColumn();

// Count active teachers
$stmt = $pdo->prepare("
    SELECT COUNT(*) as total_guru
    FROM user
    WHERE role = 'Guru' AND status = 'Aktif'
");

$stmt->execute();

$totalGuru = $stmt->fetchColumn();

// Count active classes for the school profile summary
$stmt = $pdo->prepare("
    SELECT COUNT(*) as total_kelas
    FROM kelas
    WHERE status = 'Aktif'
");

$stmt->execute();

$totalKelas = $stmt->fetchColumn();

// Calculate today's student attendance summary
$stmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(a.status IN ('hadir', 'terlambat')), 0) AS hadir,
        COALESCE(SUM(a.status = 'terlambat' OR (a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00')), 0) AS terlambat,
        COALESCE(SUM(a.status IN ('izin', 'sakit', 'alpa', 'tanpa_keterangan')), 0) AS tidak_hadir
    FROM siswa s
    LEFT JOIN absen a ON a.id_siswa = s.id_siswa AND a.tanggal = ?
    WHERE s.status = 'Aktif'
");
$stmt->execute([$today]);
$todaySummary = $stmt->fetch(PDO::FETCH_ASSOC);
$hadirSiswa = (int) $todaySummary['hadir'];
$terlambatSiswa = (int) $todaySummary['terlambat'];
$tidakHadirSiswa = (int) $todaySummary['tidak_hadir'];
$persenSiswa = $totalSiswa > 0 ? round($hadirSiswa / $totalSiswa * 100) : 0;

// Retrieve today's student attendance statistics for each class
$stmt = $pdo->prepare("
    SELECT k.id_kelas, k.kode_kelas,
        COUNT(DISTINCT s.id_siswa) AS total_siswa,
        COUNT(DISTINCT CASE WHEN a.status IN ('hadir', 'terlambat') THEN s.id_siswa END) AS hadir,
        COUNT(DISTINCT CASE WHEN a.status = 'terlambat' OR (a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00') THEN s.id_siswa END) AS terlambat,
        COUNT(DISTINCT CASE WHEN a.status = 'izin' THEN s.id_siswa END) AS izin,
        COUNT(DISTINCT CASE WHEN a.status = 'sakit' THEN s.id_siswa END) AS sakit,
        COUNT(DISTINCT CASE WHEN a.status IN ('alpa', 'tanpa_keterangan') THEN s.id_siswa END) AS tanpa_keterangan
    FROM kelas k
    LEFT JOIN siswa s ON s.id_kelas = k.id_kelas AND s.status = 'Aktif'
    LEFT JOIN absen a ON a.id_siswa = s.id_siswa AND a.tanggal = ?
    WHERE k.status = 'Aktif'
    GROUP BY k.id_kelas, k.kode_kelas
    ORDER BY k.kode_kelas
");
$stmt->execute([$today]);
$classStats = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Retrieve class attendance statistics for the selected monitoring date
$stmt = $pdo->prepare("
    SELECT k.id_kelas, k.kode_kelas,
        COUNT(DISTINCT s.id_siswa) AS total_siswa,
        COUNT(DISTINCT CASE WHEN a.status IN ('hadir', 'terlambat') THEN s.id_siswa END) AS hadir,
        COUNT(DISTINCT CASE WHEN a.status = 'terlambat' OR (a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00') THEN s.id_siswa END) AS terlambat,
        COUNT(DISTINCT CASE WHEN a.status = 'izin' THEN s.id_siswa END) AS izin,
        COUNT(DISTINCT CASE WHEN a.status = 'sakit' THEN s.id_siswa END) AS sakit,
        COUNT(DISTINCT CASE WHEN a.status IN ('alpa', 'tanpa_keterangan') THEN s.id_siswa END) AS tanpa_keterangan
    FROM kelas k
    LEFT JOIN siswa s ON s.id_kelas = k.id_kelas AND s.status = 'Aktif'
    LEFT JOIN absen a ON a.id_siswa = s.id_siswa AND a.tanggal = ?
    WHERE k.status = 'Aktif'
    GROUP BY k.id_kelas, k.kode_kelas
    ORDER BY k.kode_kelas
");
$stmt->execute([$classAttendanceDate]);
$monitoringClassStats = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Retrieve student attendance records for the selected date
$stmt = $pdo->prepare("
    SELECT s.nama, s.nosis, a.id_kelas, k.kode_kelas, a.tanggal, a.waktu_masuk,
        a.waktu_keluar,
        CASE
            WHEN a.status = 'terlambat' OR (a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00') THEN 'terlambat'
            WHEN a.status = 'alpa' THEN 'tanpa_keterangan'
            ELSE a.status
        END AS status,
        a.metode, CASE WHEN a.metode = 'QR' THEN '' ELSE COALESCE(u.nama, '') END AS nama_guru
    FROM absen a
    JOIN siswa s ON s.id_siswa = a.id_siswa
    LEFT JOIN kelas k ON k.id_kelas = a.id_kelas
    LEFT JOIN user u ON u.id_user = a.id_user
    WHERE a.tanggal = ?
    ORDER BY a.waktu_masuk DESC, s.nama
");
$stmt->execute([$attendanceDate]);
$attendanceRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Retrieve student attendance summaries for the monitoring period
$stmt = $pdo->prepare("
    SELECT s.id_kelas, s.nosis, s.nama, k.kode_kelas,
        COUNT(a.id_absen) AS total_hari,
        COALESCE(SUM(a.status IN ('hadir', 'terlambat')), 0) AS hadir,
        COALESCE(SUM(a.status = 'terlambat' OR (a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00')), 0) AS terlambat,
        MAX(a.waktu_masuk) AS waktu_absen_terakhir,
        COALESCE(SUM(a.status = 'izin'), 0) AS izin,
        COALESCE(SUM(a.status = 'sakit'), 0) AS sakit,
        COALESCE(SUM(a.status IN ('alpa', 'tanpa_keterangan')), 0) AS tanpa_keterangan
    FROM siswa s
    LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN absen a ON a.id_siswa = s.id_siswa AND a.tanggal >= ? AND a.tanggal <= ?
    WHERE s.status = 'Aktif'
    GROUP BY s.id_siswa, s.id_kelas, s.nosis, s.nama, k.kode_kelas
    ORDER BY tanpa_keterangan DESC, s.nama
");
$stmt->execute([$monitoringStartDate, $today]);
$monitoringStudents = $stmt->fetchAll(PDO::FETCH_ASSOC);
$monitoringTotalTanpaKeterangan = 0;
$monitoringExpectedDays = 0;
$monitoringTotalPresent = 0;
$monitoringTotalLate = 0;
$monitoringCritical = 0;
// Calculate attendance percentages and summarize students needing attention
foreach ($monitoringStudents as &$student) {
    $classId = (string) $student['id_kelas'];
    $expectedDays = $monitoringSchoolDaysByClass[$classId]
        ?? countScheduledSchoolDays($monitoringStartDate, $today, $classScheduledWeekdays[$classId] ?? []);
    $student['persentase'] = $expectedDays > 0
        ? min(100, round((int) $student['hadir'] / $expectedDays * 100))
        : 0;
    $monitoringTotalTanpaKeterangan += (int) $student['tanpa_keterangan'];
    $monitoringExpectedDays += $expectedDays;
    $monitoringTotalPresent += (int) $student['hadir'];
    $monitoringTotalLate += (int) $student['terlambat'];
    if ($student['persentase'] < 75) {
        $monitoringCritical++;
    }
}
unset($student);
$monitoringAverage = $monitoringExpectedDays > 0
    ? min(100, round($monitoringTotalPresent / $monitoringExpectedDays * 100))
    : 0;

$monthNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$weekdayNames = [
    'Sunday' => 'Minggu',
    'Monday' => 'Senin',
    'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu',
    'Thursday' => 'Kamis',
    'Friday' => 'Jumat',
    'Saturday' => 'Sabtu',
];
$reportPeriodStart = match ($reportPeriodSelection) {
    'Harian' => $today,
    'Mingguan' => date('Y-m-d', strtotime('monday this week', strtotime($today))),
    'Per Semester' => sprintf('%s-%02d-01', date('Y'), date('n') <= 6 ? 1 : 7),
    default => date('Y-m-01', strtotime($today)),
};
$reportSemester = date('n') <= 6 ? 'Semester 1' : 'Semester 2';
$reportPeriodDescription = match ($reportPeriodSelection) {
    'Harian' => date('d-m-Y', strtotime($today)),
    'Mingguan' => date('d-m-Y', strtotime($reportPeriodStart)) . ' - ' . date('d-m-Y', strtotime($today)),
    'Per Semester' => $reportSemester . ' (' . date('d-m-Y', strtotime($reportPeriodStart)) . ' - ' . date('d-m-Y', strtotime($today)) . ')',
    default => $monthNames[(int) date('n')] . ' ' . date('Y'),
};
$reportSchoolDaysByClass = [];
foreach ($activeClassIds as $classId) {
    $reportSchoolDaysByClass[$classId] = countScheduledSchoolDays(
        $reportPeriodStart,
        $today,
        $classScheduledWeekdays[$classId] ?? []
    );
}

// Retrieve report data for the selected type and period
if ($reportType === 'Laporan Sekolah') {
    $stmt = $pdo->prepare("
        SELECT k.id_kelas, k.kode_kelas, COUNT(DISTINCT s.id_siswa) AS total_siswa,
            COALESCE(SUM(a.status IN ('hadir', 'terlambat')), 0) AS hadir,
            COALESCE(SUM(a.status = 'terlambat' OR (a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00')), 0) AS terlambat,
            COALESCE(SUM(a.status = 'izin'), 0) AS izin,
            COALESCE(SUM(a.status = 'sakit'), 0) AS sakit,
            COALESCE(SUM(a.status IN ('alpa', 'tanpa_keterangan')), 0) AS tanpa_keterangan,
            COUNT(a.id_absen) AS total_hari
        FROM kelas k
        LEFT JOIN siswa s ON s.id_kelas = k.id_kelas AND s.status = 'Aktif'
        LEFT JOIN absen a ON a.id_siswa = s.id_siswa AND a.tanggal >= ? AND a.tanggal <= ?
        WHERE k.status = 'Aktif'
        GROUP BY k.id_kelas, k.kode_kelas
        ORDER BY k.kode_kelas
    ");
    $stmt->execute([$reportPeriodStart, $today]);
} else {
    $stmt = $pdo->prepare("
        SELECT s.id_kelas, s.nama, k.kode_kelas,
            COALESCE(SUM(a.status IN ('hadir', 'terlambat')), 0) AS hadir,
            COALESCE(SUM(a.status = 'terlambat' OR (a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00')), 0) AS terlambat,
            COALESCE(SUM(a.status = 'izin'), 0) AS izin,
            COALESCE(SUM(a.status = 'sakit'), 0) AS sakit,
            COALESCE(SUM(a.status IN ('alpa', 'tanpa_keterangan')), 0) AS tanpa_keterangan,
            COUNT(a.id_absen) AS total_hari
        FROM siswa s
        LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
        LEFT JOIN absen a ON a.id_siswa = s.id_siswa AND a.tanggal >= ? AND a.tanggal <= ?
        WHERE s.status = 'Aktif'
        GROUP BY s.id_siswa, s.nama, k.kode_kelas
        HAVING total_hari > 0
        ORDER BY s.nama
    ");
    $stmt->execute([$reportPeriodStart, $today]);
}
$reportRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!in_array($reportClassFilter, $activeClassIds, true)) {
    $reportClassFilter = '';
}
$reportRows = array_values(array_filter($reportRows, static function ($row) use ($reportClassFilter, $reportStatusFilter): bool {
    $matchesClass = $reportClassFilter === '' || (string) $row['id_kelas'] === $reportClassFilter;
    $matchesStatus = $reportStatusFilter === '' || (int) $row[$reportStatusFilter] > 0;
    return $matchesClass && $matchesStatus;
}));

// Determine the academic year based on the current semester
$year = date('Y');
$month = date('m');
$semester = ($month >= 1 && $month <= 6) ? 'Semester 1' : 'Semester 2';
$tahun_ajaran = $semester === 'Semester 1' ? ($year - 1) . '/' . $year : $year . '/' . ($year + 1);
$settingsSections = [
    ['view' => 'view-data-mapel', 'type' => 'mapel', 'title' => 'Pengaturan Mata Pelajaran', 'button' => 'Tambah Mata Pelajaran', 'columns' => ['Kode Mata Pelajaran', 'Nama Mata Pelajaran', 'Status']],
    ['view' => 'view-data-mengajar', 'type' => 'mengajar', 'title' => 'Guru Pengampu dan Kelas', 'button' => 'Tambah Pengampu', 'columns' => ['Mata Pelajaran', 'Guru Pengampu', 'Kelas', 'Status']],
    ['view' => 'view-jadwal', 'type' => 'jadwal', 'title' => 'Pengaturan Jadwal', 'button' => 'Tambah Jadwal', 'columns' => ['Hari', 'Mata Pelajaran', 'Guru', 'Kelas', 'Durasi (menit)']],
    ['view' => 'view-user-settings', 'type' => 'user', 'title' => 'Pengaturan Pengguna', 'button' => 'Tambah Pengguna', 'columns' => ['ID Login', 'Nama', 'Jabatan', 'Peran', 'Status']],
    ['view' => 'view-data-siswa', 'type' => 'siswa', 'title' => 'Pengaturan Siswa', 'button' => 'Tambah Siswa', 'columns' => ['Nomor Siswa', 'Nama', 'Jenis Kelamin', 'Kelas', 'Status']],
    ['view' => 'view-data-kelas', 'type' => 'kelas', 'title' => 'Pengaturan Kelas', 'button' => 'Tambah Kelas', 'columns' => ['Kode Kelas', 'Penanggung Jawab', 'Status']],
];
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="app-base-path" content="<?= htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Dental Presence - Dashboard Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/webp" href="<?= appUrl('assets/images/Logo-Sekolah.webp') ?>">
    <link rel="stylesheet" href="<?= appUrl('assets/css/admin/admin.css') ?>">
    <link rel="stylesheet" href="<?= appUrl('assets/css/admin/admin-settings.css') ?>">
</head>

<body>
    <div id="app-layout" style="display: none" data-user-id="<?= $escape($userId) ?>" data-user-role="Admin" data-csrf-token="<?= $escape($settingsCsrfToken) ?>">
        <nav class="sidebar" id="sidebar">
            <div class="sidebar-brand">
                <div class="brand-logo">
                    <img src="<?= appUrl('assets/images/Logo-Sekolah.webp') ?>" alt="Logo SMK Dental Asisten Sekesal Jakarta" />
                </div>
                <div class="brand-info">
                    <span class="brand-title">DENTAL PRESENCE</span><span class="brand-subtitle">SMK Dental Asisten Sekesal Jakarta</span>
                </div>
            </div>
            <ul class="sidebar-menu">
                <li class="sidebar-menu-header">Menu Utama</li> <!-- Main Menu Header hide when collapsed -->
                <li class="active">
                    <a href="#view-dashboard"><i class="fa-solid fa-border-all"></i><span class="menu-text">Dashboard</span></a>
                </li>
                <li>
                    <a href="#view-mon-siswa"><i class="fa-solid fa-users"></i><span class="menu-text">Pemantauan Siswa</span></a>
                </li>
                <li>
                    <a href="#view-mon-kelas"><i class="fa-solid fa-school"></i><span class="menu-text">Pemantauan Kelas</span></a>
                </li>
                <li>
                    <a href="#view-abs-siswa"><i class="fa-solid fa-calendar-check"></i><span class="menu-text">Absensi Siswa</span></a>
                </li>
                <li>
                    <a href="#view-laporan"><i class="fa-solid fa-file-lines"></i><span class="menu-text">Laporan</span></a>
                </li>
                <li class="sidebar-menu-header">Pengaturan Pengguna</li>
                <li>
                    <a href="#view-user-settings"><i class="fa-solid fa-user-cog"></i><span class="menu-text">Pengaturan Pengguna</span></a>
                </li>
                <li>
                    <a href="#view-data-siswa"><i class="fa-solid fa-user-cog"></i><span class="menu-text">Pengaturan Siswa</span></a>
                </li>
                <li>
                    <a href="#view-data-kelas"><i class="fa-solid fa-school"></i><span class="menu-text">Pengaturan Kelas</span></a>
                </li>
                <li class="sidebar-menu-header">Pengaturan Pelajaran</li>
                <li>
                    <a href="#view-data-mapel"><i class="fa-solid fa-book"></i><span class="menu-text">Pengaturan Mata Pelajaran</span></a>
                </li>
                <li>
                    <a href="#view-data-mengajar"><i class="fa-solid fa-chalkboard-user"></i><span class="menu-text">Guru Pengampu dan Kelas</span></a>
                </li>
                <li>
                    <a href="#view-jadwal"><i class="fa-solid fa-calendar-days"></i><span class="menu-text">Pengaturan Jadwal</span></a>
                </li>
                <li class="sidebar-menu-header">Lainnya</li>
                <li>
                    <a href="#view-profile"><i class="fa-solid fa-qrcode"></i><span class="menu-text">Kode QR</span></a>
                </li>
            </ul>
            <div class="sidebar-bottom">
                <li id="btnLogout">
                    <i class="fa-solid fa-sign-out-alt"></i><span class="menu-text">Keluar</span>
                </li>
            </div>
        </nav>
        <div class="sidebar-backdrop" aria-hidden="true"></div>
        <nav class="mobile-bottom-nav" aria-label="Navigasi utama">
            <a href="#view-dashboard" class="mobile-nav-item" aria-label="Dashboard">
                <i class="fa-solid fa-border-all" aria-hidden="true"></i>
                <span>Beranda</span>
            </a>
            <a href="#view-mon-siswa" class="mobile-nav-item" aria-label="Pemantauan Siswa">
                <i class="fa-solid fa-users" aria-hidden="true"></i>
                <span>Pantau</span>
            </a>
            <a href="#view-profile" class="mobile-nav-item mobile-nav-qr" aria-label="QR Absensi">
                <span class="mobile-nav-qr-icon"><i class="fa-solid fa-qrcode" aria-hidden="true"></i></span>
                <span>QR</span>
            </a>
            <a href="#view-abs-siswa" class="mobile-nav-item" aria-label="Absensi Siswa">
                <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
                <span>Absensi</span>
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
                <a href="#view-mon-kelas"><i class="fa-solid fa-school" aria-hidden="true"></i><span>Pemantauan Kelas</span></a>
                <a href="#view-laporan"><i class="fa-solid fa-file-lines" aria-hidden="true"></i><span>Laporan</span></a>
                <a href="#view-user-settings"><i class="fa-solid fa-user-gear" aria-hidden="true"></i><span>Pengaturan Pengguna</span></a>
                <a href="#view-data-siswa"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i><span>Pengaturan Siswa</span></a>
                <a href="#view-data-kelas"><i class="fa-solid fa-school" aria-hidden="true"></i><span>Pengaturan Kelas</span></a>
                <a href="#view-data-mapel"><i class="fa-solid fa-book" aria-hidden="true"></i><span>Mata Pelajaran</span></a>
                <a href="#view-data-mengajar"><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i><span>Guru Pengampu</span></a>
                <a href="#view-jadwal"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i><span>Pengaturan Jadwal</span></a>
                <button type="button" id="mobile-logout-btn"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i><span>Keluar</span></button>
            </div>
        </section>
        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button id="mobile-menu-btn" class="hamburger-btn" aria-label="Buka Menu" aria-controls="sidebar" aria-expanded="false">
                        <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    </button>
                    <div class="topbar-header-info">
                        <h2 id="page-title">Dashboard</h2>
                        <p class="page-subtitle" id="page-subtitle">Ringkasan kehadiran sekolah hari ini</p>
                    </div>
                </div>
                <div class="topbar-right">
                    <form class="mode-switch-form" method="post" action="<?= appUrl('api/auth/switch-mode.php') ?>">
                        <input type="hidden" name="csrf_token" value="<?= $escape($modeSwitchCsrfToken) ?>">
                        <input type="hidden" name="mode" value="Guru">
                        <button class="btn btn-outline mode-switch-button" type="submit"><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i> Mode Guru</button>
                    </form>
                    <div class="notification-center" id="notificationCenter">
                        <button class="icon-btn-notif" id="notifBtn" aria-label="Notifikasi" title="Notifikasi" aria-haspopup="true" aria-expanded="false" aria-controls="notificationPopover">
                            <i class="fa-regular fa-bell" aria-hidden="true"></i>
                            <span class="notification-unread-badge" id="notificationUnreadBadge" hidden></span>
                        </button>
                        <section class="notification-popover" id="notificationPopover" aria-label="Pusat notifikasi" hidden>
                            <div class="notification-popover-header">
                                <div>
                                    <h3>Notifikasi</h3>
                                    <p>Menampilkan notifikasi.</p>
                                </div>
                                <button type="button" class="close-modal notification-close-button" id="notificationClose" aria-label="Tutup notifikasi">
                                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="notification-popover-actions">
                                <button type="button" id="notificationMarkAllRead">Tandai semua dibaca</button>
                            </div>
                            <div class="notification-list" id="notificationList" aria-live="polite"></div>
                            <p class="notification-empty" id="notificationEmpty">Belum ada notifikasi.</p>
                        </section>
                    </div>
                    <div class="profile-trigger" id="profileTrigger" title="Profil Pengguna">
                        <div class="avatar avatar-purple"><?= htmlspecialchars($name) ?></div>
                    </div>
                </div>
            </header>
            <div class="content-wrapper" id="feature-views">
                <div id="view-dashboard" class="view-section active">
                    <div class="exec-summary-card">
                        <div class="exec-card-header"><span class="exec-card-label">RINGKASAN EKSEKUTIF</span>
                            <h2 class="exec-card-title">Kondisi Kehadiran Sekolah Hari Ini</h2>
                            <p class="exec-card-date" id="exec-current-date"><?= $escape($weekdayNames[date('l')] . ', ' . date('d') . ' ' . $monthNames[(int) date('n')] . ' ' . date('Y')) ?></p>
                        </div>
                        <div class="exec-stats-grid">
                            <div class="exec-stat-col">
                                <div class="exec-stat-num" id="exec-siswa-percent"><?= $escape($persenSiswa) ?>%</div>
                                <div class="exec-stat-label">Kehadiran Siswa</div>
                                <div class="exec-stat-desc" id="exec-siswa-desc"><?= $hadirSiswa ?> dari <?= $escape($totalSiswa) ?> siswa hadir</div>
                            </div>
                            <div class="exec-stat-col">
                                <div class="exec-stat-num" id="exec-guru-percent">0%</div>
                                <div class="exec-stat-label">Kehadiran Guru</div>
                                <div class="exec-stat-desc" id="exec-guru-desc">Belum ada data kehadiran guru</div>
                            </div>
                            <div class="exec-stat-col">
                                <div class="exec-stat-num" id="exec-kelas-count"><?= htmlspecialchars($totalKelas) ?></div>
                                <div class="exec-stat-label">Kelas Aktif</div>
                                <div class="exec-stat-desc">Rombongan belajar berjalan</div>
                            </div>
                        </div>
                    </div>
                    <div class="alert-banners-container">
                        <div class="alert-banner alert-warning" id="alert-siswa-banner" style="display:none">
                            <div class="alert-icon"><i class="fa-solid fa-triangle-exclamation"></i></div>
                            <div class="alert-content"><span id="alert-siswa-text"><strong id="alert-siswa-count"></strong> memiliki
                                    tingkat kehadiran di bawah 75% dan memerlukan perhatian segera.</span></div>
                        </div>
                        <div class="alert-banner alert-info" id="alert-guru-banner" style="display:none">
                            <div class="alert-icon"><i class="fa-solid fa-circle-info"></i></div>
                            <div class="alert-content"><span id="alert-guru-text"><strong id="alert-guru-count"></strong> tidak hadir
                                    hari ini. Pastikan kelas sudah mendapat pengganti.</span></div>
                        </div>
                    </div>
                    <h4 class="section-title">STATISTIK SISWA</h4>
                    <div class="stats-grid-siswa">
                        <div class="stat-card"><span class="stat-card-label">TOTAL SISWA</span><strong class="stat-card-value text-dark"
                                id="dashTotalSiswa"><?= htmlspecialchars($totalSiswa) ?></strong></div>
                        <div class="stat-card"><span class="stat-card-label">HADIR</span><strong class="stat-card-value text-green"
                                id="dashHadirSiswa"><?= $hadirSiswa ?></strong></div>
                        <div class="stat-card"><span class="stat-card-label">TERLAMBAT</span><strong class="stat-card-value text-orange"
                                id="dashTerlambatSiswa"><?= $terlambatSiswa ?></strong></div>
                        <div class="stat-card"><span class="stat-card-label">TIDAK HADIR</span><strong class="stat-card-value text-red"
                                id="dashTidakHadirSiswa"><?= $tidakHadirSiswa ?></strong></div>
                        <div class="stat-card"><span class="stat-card-label">KEHADIRAN</span><strong class="stat-card-value text-blue"
                                id="dashPersenSiswa"><?= $escape($persenSiswa) ?>%</strong></div>
                    </div>
                    <div class="grid-2 mt-4">
                        <div class="card">
                            <div class="card-header-flex">
                                <h4>Statistik Kelas</h4><button type="button" class="btn-link-all" id="btnOpenModalKelas">Lihat semua <i
                                        class="fa-solid fa-arrow-right"></i></button>
                            </div>
                            <div id="dashboardStatKelasList">
                                <?php if (!$classStats): ?>
                                    <div class="activity-empty">Belum ada data statistik kelas</div>
                                <?php else: ?>
                                    <?php foreach ($classStats as $class): ?>
                                        <div class="activity-item"><strong><?= $escape($class['kode_kelas']) ?></strong><span><?= (int) $class['hadir'] ?> / <?= (int) $class['total_siswa'] ?> siswa hadir</span></div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="card card-recent-activity">
                            <div class="card-header-activity">
                                <h4 class="activity-title">Aktivitas Absensi Terbaru</h4>
                                <p class="activity-subtitle">Pembaruan real-time dari sistem</p>
                            </div>
                            <div id="recentActivityList" class="recent-activity-list">
                                <?php if (!$attendanceRows): ?>
                                    <div class="activity-empty">Belum ada aktivitas absensi terbaru</div>
                                <?php else: ?>
                                    <?php foreach (array_slice($attendanceRows, 0, 5) as $attendance): ?>
                                        <div class="activity-item"><strong><?= $escape($attendance['nama']) ?></strong><span><?= $escape($attendanceStatusLabel($attendance['status'])) ?> · <?= $escape($attendance['kode_kelas'] ?? '-') ?></span></div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Profile Modal -->
                <div class="modal-overlay" id="profileModal" role="dialog" aria-modal="true" aria-labelledby="profileModalTitle" aria-hidden="true">
                    <div class="modal-content modal-profil-container">
                        <div class="modal-header profile-modal-header">
                            <div class="modal-title-wrap"><i class="fa-regular fa-user modal-title-icon"></i>
                                <h3 id="profileModalTitle">Profil</h3>
                            </div><button class="close-modal" id="btnCloseProfileModal" aria-label="Tutup Modal"><i
                                    class="fa-solid fa-xmark"></i></button>
                        </div>
                        <div class="profil-cards-grid">
                            <div class="profil-card profil-card-personal">
                                <div class="profil-card-personal-top">
                                    <div class="profil-personal-centered">
                                        <div class="avatar-large avatar-purple-solid" id="profileAvatarModal"><?= htmlspecialchars($name) ?></div>
                                        <div id="profilIdentityDisplay" class="profil-identity-center">
                                            <h3 class="profil-fullname" id="profilNamaDisplay"><?= htmlspecialchars($profile['nama']) ?></h3>
                                            <p id="profilRoleDisplay" class="profil-position"><?= htmlspecialchars($profile['role']) ?></p>
                                        </div>
                                    </div>
                                </div>
                                <div class="profil-card-divider"></div>
                                <div class="profil-info-list">
                                    <div class="profil-info-row"><span class="profil-info-label">Nama Lengkap</span>
                                        <div class="profil-info-value"><?= htmlspecialchars($profile['nama']) ?></div>
                                    </div>
                                    <div class="profil-info-row"><span class="profil-info-label">JABATAN</span>
                                        <div id="profilJabatanDisplay" class="profil-info-value"><?= htmlspecialchars($profile['jabatan']) ?></div>
                                    </div>
                                    <div class="profil-info-row"><span class="profil-info-label">BERGABUNG SEJAK</span>
                                        <div id="profilBergabungDisplay" class="profil-info-value">
                                            <?php
                                            $createdAt = new DateTimeImmutable($profile['created_at']);
                                            echo $createdAt->format('d') . ' ' . $monthNames[(int) $createdAt->format('n')] . ' ' . $createdAt->format('Y');
                                            ?>
                                        </div>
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
                                    <div class="profil-school-item"><span class="profil-info-label">NAMA SEKOLAH</span><span class="profil-school-value">SMK DENTAL ASISTEN SEKESAL JAKARTA</span></div>
                                    <div class="profil-school-item"><span class="profil-info-label">NPSN</span><span class="profil-school-value">20109319</span></div>
                                    <div class="profil-school-item"><span class="profil-info-label">YAYASAN</span><span class="profil-school-value">Yayasan Hang Tuah</span></div>
                                    <!-- Tahun ajaran per 1 semester otomatis mengikuti bulan saat ini -->
                                    <?php

                                    ?>
                                    <div class="profil-school-item"><span class="profil-info-label">TAHUN AJARAN</span><span class="profil-school-value"><?= htmlspecialchars($tahun_ajaran) ?></span></div>
                                    <div class="profil-school-item"><span class="profil-info-label">AKREDITASI</span><span class="profil-school-value">A</span></div>
                                    <div class="profil-school-item"><span class="profil-info-label">TOTAL Kelas</span><span class="profil-school-value"><?= htmlspecialchars($totalKelas) ?></span></div>
                                    <div class="profil-school-item"><span class="profil-info-label">TOTAL TENAGA PENDIDIK</span><span class="profil-school-value"><?= htmlspecialchars($totalGuru) ?></span></div>
                                </div>
                                <div class="profil-school-note"><i class="fa-solid fa-circle-info note-icon"></i>
                                    <p>Untuk perubahan data sekolah, silakan hubungi Admin sistem. Kepala Sekolah memiliki akses pemantauan penuh tanpa kewenangan mengubah data.</p>
                                </div>
                            </div>
                        </div>
                        <div class="profile-password-action">
                            <button type="button" class="btn-profile-password" id="btnOpenChangePassword">
                                <i class="fa-solid fa-key" aria-hidden="true"></i> Ganti Kata Sandi
                            </button>
                        </div>
                    </div>
                </div>

                <div class="modal-overlay profile-password-modal" id="changePasswordModal" role="dialog" aria-modal="true" aria-labelledby="changePasswordTitle" aria-hidden="true">
                    <div class="modal-content change-password-dialog">
                        <div class="modal-header">
                            <div class="modal-title-wrap">
                                <i class="fa-solid fa-lock modal-title-icon" aria-hidden="true"></i>
                                <h3 id="changePasswordTitle">Ganti Kata Sandi</h3>
                            </div>
                            <button type="button" class="close-modal" id="btnCloseChangePassword" aria-label="Tutup modal ganti password">
                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            </button>
                        </div>
                        <p class="change-password-help">Gunakan kata sandi baru minimal 8 karakter.</p>
                        <form id="changePasswordForm" novalidate>
                            <div class="profile-password-fields">
                                <div class="profile-password-field">
                                    <label for="currentPassword">Kata sandi saat ini</label>
                                    <div class="password-input-wrap">
                                        <input type="password" id="currentPassword" name="current_password" autocomplete="current-password" required>
                                        <button type="button" class="password-visibility-toggle" aria-label="Tampilkan kata sandi saat ini" aria-pressed="false" data-password-toggle="currentPassword" title="Tampilkan kata sandi">
                                            <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="profile-password-field">
                                    <label for="newPassword">Kata sandi baru</label>
                                    <div class="password-input-wrap">
                                        <input type="password" id="newPassword" name="new_password" autocomplete="new-password" minlength="8" required>
                                        <button type="button" class="password-visibility-toggle" aria-label="Tampilkan kata sandi baru" aria-pressed="false" data-password-toggle="newPassword" title="Tampilkan kata sandi">
                                            <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="profile-password-field">
                                    <label for="confirmPassword">Ulangi kata sandi baru</label>
                                    <div class="password-input-wrap">
                                        <input type="password" id="confirmPassword" name="confirm_password" autocomplete="new-password" minlength="8" required>
                                        <button type="button" class="password-visibility-toggle" aria-label="Tampilkan konfirmasi kata sandi" aria-pressed="false" data-password-toggle="confirmPassword" title="Tampilkan kata sandi">
                                            <i class="fa-regular fa-eye" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="profile-password-footer">
                                <p id="changePasswordMessage" class="profile-password-message" role="status" aria-live="polite"></p>
                                <button type="submit" class="btn-profile-password" id="btnChangePassword">
                                    <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Kata Sandi
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Monitoring Siswa  -->
                <div id="view-mon-siswa" class="view-section">
                    <div class="page-inner-header">
                        <div class="page-inner-title"><i class="fa-solid fa-users page-icon"></i>
                            <h2>Pemantauan Siswa</h2>
                        </div>
                    </div>
                    <div class="stats-grid-4 mb-4">
                        <div class="stat-card"><span class="stat-card-label">TOTAL TANPA KETERANGAN</span><strong class="stat-card-value text-red"
                                id="monSiswaTotalAlpa"><?= $monitoringTotalTanpaKeterangan ?></strong><span class="stat-card-desc" id="monSiswaDescAlpa">Semua siswa, periode
                                <?= $escape($monitoringPeriodLabel) ?></span></div>
                        <div class="stat-card"><span class="stat-card-label">RATA-RATA KEHADIRAN</span><strong
                                class="stat-card-value text-orange" id="monSiswaAvgKehadiran"><?= $escape($monitoringAverage) ?>%</strong><span
                                class="stat-card-desc">Keseluruhan siswa</span></div>
                        <div class="stat-card"><span class="stat-card-label">SISWA KRITIS (&lt;75%)</span><strong
                                class="stat-card-value text-red" id="monSiswaKritisCount"><?= $monitoringCritical ?></strong><span class="stat-card-desc">Perlu
                                perhatian</span></div>
                        <div class="stat-card"><span class="stat-card-label">TOTAL TERLAMBAT</span><strong
                                class="stat-card-value text-orange" id="monSiswaTotalTerlambat"><?= $monitoringTotalLate ?></strong><span class="stat-card-desc"
                                id="monSiswaDescTerlambat">Periode <?= $escape($monitoringPeriodLabel) ?>, lewat pukul 06:30</span></div>
                    </div>
                    <div class="mon-siswa-filter-row mb-4">
                        <div class="search-input-box"><i class="fa-solid fa-magnifying-glass search-icon"></i><input type="text"
                                id="monSiswaSearchInput" placeholder="Cari nama siswa..." autocomplete="off" value="<?= $escape($monitoringSearch) ?>"></div>
                        <div class="select-input-box"><select id="monSiswaFilterKelas">
                                <option value="Semua Kelas">Semua Kelas</option>
                                <?php foreach ($activeClasses as $class): ?>
                                    <option value="<?= $escape($class['id_kelas']) ?>" <?= $monitoringClassFilter === (string) $class['id_kelas'] ? 'selected' : '' ?>><?= $escape($class['kode_kelas']) ?></option>
                                <?php endforeach; ?>
                            </select></div>
                        <div class="select-input-box"><select id="monSiswaFilterPeriode">
                                <option value="30" <?= $monitoringPeriod === '30' ? 'selected' : '' ?>>30 Hari Terakhir</option>
                                <option value="7" <?= $monitoringPeriod === '7' ? 'selected' : '' ?>>7 Hari Terakhir</option>
                                <option value="semester" <?= $monitoringPeriod === 'semester' ? 'selected' : '' ?>>Semester Ini</option>
                            </select></div>
                    </div>
                    <div class="card mon-siswa-table-card">
                        <div class="table-scroll-wrap">
                            <table class="data-table mon-siswa-table" id="tableMonitoringSiswa">
                                <thead>
                                    <tr>
                                        <th data-sort-type="text">Siswa</th>
                                        <th data-sort-type="text">Nomor Siswa</th>
                                        <th data-sort-type="text">Kelas</th>
                                        <th data-sort-type="number">Total Hari</th>
                                        <th data-sort-type="number">Hadir</th>
                                        <th data-sort-type="number">Terlambat</th>
                                        <th data-sort-type="number">Izin</th>
                                        <th data-sort-type="number">Sakit</th>
                                        <th data-sort-type="number">Tanpa Keterangan</th>
                                        <th data-sort-type="number">Kehadiran</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyMonitoringSiswa">
                                    <?php if (!$monitoringStudents): ?>
                                        <tr data-empty-state>
                                            <td colspan="11" style="text-align:center;padding:40px 20px;color:#94a3b8;font-style:italic;">Belum ada data siswa untuk kriteria filter yang dipilih</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($monitoringStudents as $student): ?>
                                            <tr data-search="<?= $escape(mb_strtolower($student['nama'] . ' ' . $student['nosis'], 'UTF-8')) ?>" data-class-id="<?= $escape($student['id_kelas'] ?? '') ?>">
                                                <td><?= $escape($student['nama']) ?></td>
                                                <td><?= $escape($student['nosis']) ?></td>
                                                <td><?= $escape($student['kode_kelas'] ?? '-') ?></td>
                                                <td><?= (int) $student['total_hari'] ?></td>
                                                <td><?= (int) $student['hadir'] ?></td>
                                                <td><?= (int) $student['terlambat'] ?></td>
                                                <td><?= (int) $student['izin'] ?></td>
                                                <td><?= (int) $student['sakit'] ?></td>
                                                <td><?= (int) $student['tanpa_keterangan'] ?></td>
                                                <td><?= $escape($student['persentase']) ?>%</td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    <?php if ($monitoringStudents): ?>
                                        <tr data-empty-state hidden>
                                            <td colspan="11" style="text-align:center;padding:40px 20px;color:#94a3b8;font-style:italic;">Tidak ada data siswa yang cocok dengan filter</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Monitoring Kelas -->
                <div id="view-mon-kelas" class="view-section">
                    <div class="page-inner-header">
                        <div class="page-inner-title"><i class="fa-solid fa-school page-icon"></i>
                            <h2>Pemantauan Kelas</h2>
                        </div>
                    </div>
                    <div class="mon-kelas-filter-row mb-4">
                        <div class="search-input-box"><i class="fa-solid fa-magnifying-glass search-icon"></i><input type="text" id="searchKelasInput" placeholder="Cari nama kelas..." autocomplete="off"></div>
                        <div class="date-input-box"><input type="date" id="dateFilterKelas" value="<?= $escape($classAttendanceDate) ?>"></div>
                    </div>
                    <div class="card mon-kelas-table-card">
                        <div class="table-card-heading-clean">
                            <h4>Perbandingan Kehadiran per Kelas</h4>
                            <p>Kehadiran kelas pada <?= $escape(date('d-m-Y', strtotime($classAttendanceDate))) ?></p>
                        </div>
                        <div class="table-scroll-wrap">
                            <table class="data-table monitoring-table" id="tableMonitoringKelas">
                                <thead>
                                    <tr>
                                        <th>KELAS</th>
                                        <th>TOTAL SISWA</th>
                                        <th>HADIR</th>
                                        <th>TERLAMBAT</th>
                                        <th>IZIN</th>
                                        <th>SAKIT</th>
                                        <th>TANPA KETERANGAN</th>
                                        <th>PERSENTASE KEHADIRAN</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyMonitoringKelas">
                                    <?php foreach ($monitoringClassStats as $class): ?>
                                        <?php $classPercent = (int) $class['total_siswa'] > 0 ? round((int) $class['hadir'] / (int) $class['total_siswa'] * 100) : 0; ?>
                                        <tr>
                                            <td><?= $escape($class['kode_kelas']) ?></td>
                                            <td><?= (int) $class['total_siswa'] ?></td>
                                            <td><?= (int) $class['hadir'] ?></td>
                                            <td><?= (int) $class['terlambat'] ?></td>
                                            <td><?= (int) $class['izin'] ?></td>
                                            <td><?= (int) $class['sakit'] ?></td>
                                            <td><?= (int) $class['tanpa_keterangan'] ?></td>
                                            <td><?= $escape($classPercent) ?>%</td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr data-empty-state hidden>
                                        <td colspan="8" style="text-align:center;padding:40px 20px;color:#94a3b8;font-style:italic;">Tidak ada kelas yang cocok dengan pencarian</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Absensi Siswa -->
                <div id="view-abs-siswa" class="view-section">
                    <div class="page-inner-header">
                        <div class="page-inner-title">
                            <i class="fa-solid fa-calendar-check page-icon"></i>
                            <h2>Absensi Siswa</h2>
                        </div>
                    </div>
                    <div class="abs-siswa-filter-row mb-4">
                        <div class="search-input-box">
                            <i class="fa-solid fa-magnifying-glass search-icon"></i>
                            <input type="text" id="absSiswaSearchInput" placeholder="Cari nama atau NIS siswa..." autocomplete="off" value="<?= $escape($attendanceSearch) ?>">
                        </div>
                        <div class="date-input-box">
                            <input type="date" id="absSiswaDateInput" value="<?= $escape($attendanceDate) ?>">
                        </div>
                        <div class="select-input-box">
                            <select id="absSiswaFilterKelas">
                                <option value="Semua Kelas">Semua Kelas</option>
                                <?php foreach ($activeClasses as $class): ?>
                                    <option value="<?= $escape($class['id_kelas']) ?>" <?= $attendanceClassFilter === (string) $class['id_kelas'] ? 'selected' : '' ?>><?= $escape($class['kode_kelas']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="select-input-box">
                            <select id="absSiswaFilterStatus">
                                <option value="" <?= $attendanceStatusFilter === '' ? 'selected' : '' ?>>Semua Status</option>
                                <option value="hadir" <?= $attendanceStatusFilter === 'hadir' ? 'selected' : '' ?>>Hadir</option>
                                <option value="terlambat" <?= $attendanceStatusFilter === 'terlambat' ? 'selected' : '' ?>>Terlambat</option>
                                <option value="izin" <?= $attendanceStatusFilter === 'izin' ? 'selected' : '' ?>>Izin</option>
                                <option value="sakit" <?= $attendanceStatusFilter === 'sakit' ? 'selected' : '' ?>>Sakit</option>
                                <option value="tanpa_keterangan" <?= $attendanceStatusFilter === 'tanpa_keterangan' ? 'selected' : '' ?>>Tanpa Keterangan</option>
                            </select>
                        </div>
                    </div>
                    <div class="card abs-siswa-table-card">
                        <div class="table-scroll-wrap">
                            <table class="data-table-clean" id="table-absensi-siswa">
                                <thead>
                                    <tr>
                                        <th>SISWA</th>
                                        <th>NOMOR SISWA</th>
                                        <th>KELAS</th>
                                        <th>TANGGAL</th>

                                        <th>JAM PULANG</th>
                                        <th>STATUS</th>
                                        <th>GURU</th>
                                        <th>METODE</th>
                                    </tr>
                                </thead>
                                <tbody id="tbody-absensi-siswa">
                                    <?php if (!$attendanceRows): ?>
                                        <tr data-empty-state>
                                            <td colspan="9" style="text-align:center;padding:40px 20px;color:#94a3b8;font-style:italic;">Tidak ada data absensi siswa yang sesuai dengan filter</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($attendanceRows as $attendance): ?>
                                            <tr data-search="<?= $escape(mb_strtolower($attendance['nama'] . ' ' . $attendance['nosis'], 'UTF-8')) ?>" data-class-id="<?= $escape($attendance['id_kelas']) ?>" data-status="<?= $escape($attendance['status']) ?>">
                                                <td><?= $escape($attendance['nama']) ?></td>
                                                <td><?= $escape($attendance['nosis']) ?></td>
                                                <td><?= $escape($attendance['kode_kelas'] ?? '-') ?></td>
                                                <td><?= $escape(date('d-m-Y', strtotime($attendance['tanggal']))) ?></td>
                                                <td><?= $escape($attendance['waktu_masuk'] ? date('H:i', strtotime($attendance['waktu_masuk'])) : '-') ?></td>
                                                <td><?= $escape($attendance['waktu_keluar'] ? date('H:i', strtotime($attendance['waktu_keluar'])) : '-') ?></td>
                                                <td><?= $escape($attendanceStatusLabel($attendance['status'])) ?></td>
                                                <td><?= $escape($attendance['nama_guru'] ?? '-') ?></td>
                                                <td><?= $escape($attendance['metode']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    <?php if ($attendanceRows): ?>
                                        <tr data-empty-state hidden>
                                            <td colspan="9" style="text-align:center;padding:40px 20px;color:#94a3b8;font-style:italic;">Tidak ada data absensi siswa yang sesuai dengan filter</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Laporan -->
                <div id="view-laporan" class="view-section">
                    <div class="page-inner-header">
                        <div class="page-inner-title">
                            <i class="fa-solid fa-file-lines page-icon"></i>
                            <h2>Laporan</h2>
                        </div>
                    </div>
                    <div class="card laporan-filter-card mb-4">
                        <div class="laporan-filter-row">
                            <div class="laporan-field">
                                <label for="laporanJenisSelect">Jenis Laporan</label>
                                <div class="select-input-box">
                                    <select id="laporanJenisSelect">
                                        <option value="Rekap Kehadiran Siswa" <?= $reportType === 'Rekap Kehadiran Siswa' ? 'selected' : '' ?>>Rekap Kehadiran Siswa</option>
                                        <option value="Laporan Sekolah" <?= $reportType === 'Laporan Sekolah' ? 'selected' : '' ?>>Laporan Sekolah</option>
                                    </select>
                                </div>
                            </div>
                            <div class="laporan-field">
                                <label for="laporanPeriodeSelect">Periode</label>
                                <div class="select-input-box">
                                    <select id="laporanPeriodeSelect">
                                        <option value="Harian" <?= $reportPeriodSelection === 'Harian' ? 'selected' : '' ?>>Harian</option>
                                        <option value="Mingguan" <?= $reportPeriodSelection === 'Mingguan' ? 'selected' : '' ?>>Mingguan</option>
                                        <option value="Bulanan" <?= $reportPeriodSelection === 'Bulanan' ? 'selected' : '' ?>>Bulanan</option>
                                        <option value="Per Semester" <?= $reportPeriodSelection === 'Per Semester' ? 'selected' : '' ?>>Per Semester</option>
                                    </select>
                                </div>
                            </div>
                            <div class="laporan-field">
                                <label for="laporanKelasSelect">Kelas</label>
                                <div class="select-input-box">
                                    <select id="laporanKelasSelect">
                                        <option value="">Semua Kelas</option>
                                        <?php foreach ($activeClasses as $class): ?>
                                            <option value="<?= $escape($class['id_kelas']) ?>" <?= $reportClassFilter === (string) $class['id_kelas'] ? 'selected' : '' ?>><?= $escape($class['kode_kelas']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="laporan-field">
                                <label for="laporanStatusSelect">Keterangan</label>
                                <div class="select-input-box">
                                    <select id="laporanStatusSelect">
                                        <option value="" <?= $reportStatusFilter === '' ? 'selected' : '' ?>>Semua Keterangan</option>
                                        <option value="hadir" <?= $reportStatusFilter === 'hadir' ? 'selected' : '' ?>>Hadir</option>
                                        <option value="izin" <?= $reportStatusFilter === 'izin' ? 'selected' : '' ?>>Izin</option>
                                        <option value="sakit" <?= $reportStatusFilter === 'sakit' ? 'selected' : '' ?>>Sakit</option>
                                        <option value="tanpa_keterangan" <?= $reportStatusFilter === 'tanpa_keterangan' ? 'selected' : '' ?>>Tanpa Keterangan</option>
                                    </select>
                                </div>
                            </div>
                            <div class="laporan-export-actions">
                                <button type="button" class="btn btn-outline" id="btnExportExcel" title="Export ke Excel">
                                    <i class="fa-solid fa-file-excel text-green"></i> Excel
                                </button>
                                <button type="button" class="btn btn-outline" id="btnExportPdf" title="Cetak atau simpan laporan sebagai PDF">
                                    <i class="fa-solid fa-file-pdf text-red"></i> Simpan PDF
                                </button>
                                <button type="button" class="btn btn-outline" id="btnCetakLaporan" title="Cetak Laporan">
                                    <i class="fa-solid fa-print text-blue"></i> Cetak
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="card abs-laporan-table-card" id="laporan-card-hasil">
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
                            <span><strong>Tahun Ajaran</strong> <?= $escape($tahun_ajaran) ?></span>
                        </div>
                        <div class="table-card-heading-clean">
                            <h4 id="laporanHasilJudul"><?= $escape($reportType) ?></h4>
                            <p id="laporanHasilSubtitle">Periode: <?= $escape($reportPeriodDescription) ?></p>
                        </div>
                        <div class="table-scroll-wrap">
                            <table class="data-table-clean" id="exportTable">
                                <thead id="theadLaporanHasil">
                                    <?php if ($reportType === 'Laporan Sekolah'): ?>
                                        <tr>
                                            <th data-sort-type="text">KELAS</th>
                                            <th data-sort-type="number">TOTAL SISWA</th>
                                            <th data-sort-type="number">HADIR</th>
                                            <th data-sort-type="number">TERLAMBAT</th>
                                            <th data-sort-type="number">IZIN</th>
                                            <th data-sort-type="number">SAKIT</th>
                                            <th data-sort-type="number">TANPA KETERANGAN</th>
                                            <th data-sort-type="number">% KEHADIRAN</th>
                                        </tr>
                                    <?php else: ?>
                                        <tr>
                                            <th data-sort-type="text">NAMA SISWA</th>
                                            <th data-sort-type="text">KELAS</th>
                                            <th data-sort-type="number">HADIR</th>
                                            <th data-sort-type="number">TERLAMBAT</th>
                                            <th data-sort-type="number">IZIN</th>
                                            <th data-sort-type="number">SAKIT</th>
                                            <th data-sort-type="number">TANPA KETERANGAN</th>
                                            <th data-sort-type="number">% KEHADIRAN</th>
                                        </tr>
                                    <?php endif; ?>
                                </thead>
                                <tbody id="tbodyLaporanHasil">
                                    <?php if (!$reportRows): ?>
                                        <tr>
                                            <td colspan="9" style="text-align:center;padding:40px;color:#94a3b8;font-style:italic;">Tidak ada data untuk periode ini</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($reportRows as $report): ?>
                                            <?php
                                            $classId = (string) $report['id_kelas'];
                                            $expectedSchoolDays = $reportSchoolDaysByClass[$classId]
                                                ?? countScheduledSchoolDays($reportPeriodStart, $today, $classScheduledWeekdays[$classId] ?? []);
                                            $expectedAttendanceDays = $expectedSchoolDays
                                                * ($reportType === 'Laporan Sekolah' ? (int) $report['total_siswa'] : 1);
                                            $reportPercent = $expectedAttendanceDays > 0
                                                ? min(100, round((int) $report['hadir'] / $expectedAttendanceDays * 100))
                                                : 0;
                                            ?>
                                            <?php if ($reportType === 'Laporan Sekolah'): ?>
                                                <tr>
                                                    <td><?= $escape($report['kode_kelas']) ?></td>
                                                    <td><?= (int) $report['total_siswa'] ?></td>
                                                    <td><?= (int) $report['hadir'] ?></td>
                                                    <td><?= (int) $report['terlambat'] ?></td>
                                                    <td><?= (int) $report['izin'] ?></td>
                                                    <td><?= (int) $report['sakit'] ?></td>
                                                    <td><?= (int) $report['tanpa_keterangan'] ?></td>
                                                    <td><?= $escape($reportPercent) ?>%</td>
                                                </tr>
                                            <?php else: ?>
                                                <tr>
                                                    <td><?= $escape($report['nama']) ?></td>
                                                    <td><?= $escape($report['kode_kelas'] ?? '-') ?></td>
                                                    <td><?= (int) $report['hadir'] ?></td>
                                                    <td><?= (int) $report['terlambat'] ?></td>
                                                    <td><?= (int) $report['izin'] ?></td>
                                                    <td><?= (int) $report['sakit'] ?></td>
                                                    <td><?= (int) $report['tanpa_keterangan'] ?></td>
                                                    <td><?= $escape($reportPercent) ?>%</td>
                                                </tr>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <section id="view-profile" class="view-section qr-view">
                    <div class="qr-page-toolbar">
                        <div>
                            <div class="page-inner-title">
                                <i class="fa-solid fa-qrcode page-icon" aria-hidden="true"></i>
                                <h2>QR Absensi Sekolah</h2>
                            </div>
                            <p class="qr-page-subtitle">QR aktif bersama untuk kebutuhan presensi sekolah.</p>
                        </div>
                        <div class="qr-page-actions">
                            <button type="button" class="btn btn-outline" id="btnAttendancePrint" title="Cetak QR absensi">
                                <i class="fa-solid fa-print" aria-hidden="true"></i> Cetak
                            </button>
                            <button type="button" class="btn btn-outline" id="btnAttendancePdf" title="Simpan QR absensi sebagai PDF">
                                <i class="fa-solid fa-file-pdf" aria-hidden="true"></i> Simpan PDF
                            </button>
                            <button type="button" class="btn" id="btnRegenerateQr">
                                <i class="fa-solid fa-rotate" aria-hidden="true"></i> Regenerate QR
                            </button>
                        </div>
                    </div>
                    <article class="card qr-print-sheet" id="qrPrintSheet">
                        <header class="qr-school-header">
                            <img src="<?= appUrl('assets/images/Logo-Sekolah.webp') ?>" alt="Logo SMK Dental Asisten Sekesal Jakarta" width="88" height="88">
                            <div class="qr-school-heading">
                                <p class="qr-school-foundation">Yayasan Hang Tuah</p>
                                <h1>SMK Dental Asisten Sekesal Jakarta</h1>
                                <p class="qr-school-label">Lembar QR Presensi Sekolah</p>
                            </div>
                        </header>
                        <div class="qr-school-details" aria-label="Informasi sekolah">
                            <span><strong>NPSN</strong> 20109319</span>
                            <span><strong>Akreditasi</strong> A</span>
                            <span><strong>Tahun Ajaran</strong> <?= $escape($tahun_ajaran) ?></span>
                        </div>
                        <div class="qr-print-content">
                            <div class="qr-attendance-image-wrap">
                                <img id="attendanceQr" src="<?= appUrl('api/attendance/qr.php') ?>" alt="QR code untuk absensi" width="300" height="300">
                            </div>
                            <div class="qr-print-instructions">
                                <span class="qr-print-kicker">PRESENSI DIGITAL</span>
                                <h2>Pindai untuk absensi</h2>
                                <p>Gunakan kamera atau aplikasi pemindai QR untuk melanjutkan proses presensi.</p>
                                <p class="qr-login-address"><strong>Alamat login siswa:</strong> <?= $escape($studentLoginUrl) ?></p>
                            </div>
                        </div>
                        <footer class="qr-school-footer">
                            <span id="attendanceQrStatus" role="status" aria-live="polite">Memuat QR absensi...</span>
                            <span>QR presensi resmi sekolah</span>
                        </footer>
                    </article>
                </section>

                <?php foreach ($settingsSections as $section): ?>
                    <div id="<?= $escape($section['view']) ?>" class="view-section settings-view">
                        <div class="page-inner-header">
                            <div class="page-inner-title">
                                <i class="fa-solid fa-sliders page-icon"></i>
                                <h2><?= $escape($section['title']) ?></h2>
                            </div>
                        </div>
                        <div class="settings-toolbar">
                            <div class="settings-search-controls<?= $section['type'] === 'jadwal' ? ' has-schedule-filters' : '' ?>">
                                <div class="search-input-box settings-search-box">
                                    <i class="fa-solid fa-magnifying-glass search-icon"></i>
                                    <input type="search" id="settings-search-<?= $escape($section['type']) ?>" placeholder="<?= $section['type'] === 'jadwal' ? 'Cari jadwal...' : 'Cari data...' ?>" autocomplete="off">
                                </div>
                                <?php if ($section['type'] === 'jadwal'): ?>
                                    <select class="settings-filter-select" id="settings-filter-jadwal-kelas" aria-label="Filter jadwal berdasarkan kelas">
                                        <option value="">Semua kelas</option>
                                    </select>
                                    <select class="settings-filter-select" id="settings-filter-jadwal-hari" aria-label="Filter jadwal berdasarkan hari">
                                        <option value="">Semua hari</option>
                                        <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] as $day): ?>
                                            <option value="<?= $escape($day) ?>"><?= $escape($day) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>
                            <div class="settings-toolbar-actions">
                                <?php if ($section['type'] === 'siswa'): ?>
                                    <button type="button" class="btn btn-outline settings-template-button" id="settings-promote-all-siswa" disabled>
                                        <i class="fa-solid fa-users" aria-hidden="true"></i>Naikkan Kelas
                                    </button>
                                    <button type="button" class="btn btn-outline settings-template-button" id="settings-template-siswa" title="Unduh template input siswa">
                                        <i class="fa-solid fa-file-excel" aria-hidden="true"></i>Template Siswa
                                    </button>
                                <?php endif; ?>
                                <button type="button" class="btn settings-create-button" id="settings-create-<?= $escape($section['type']) ?>">
                                    <i class="fa-solid fa-plus" aria-hidden="true"></i><?= $escape($section['button']) ?>
                                </button>
                            </div>
                        </div>
                        <?php if (in_array($section['type'], ['mapel', 'mengajar', 'user', 'siswa', 'kelas'], true)): ?>
                            <?php $selectionLabel = ['mapel' => 'mata pelajaran', 'mengajar' => 'pengampu', 'user' => 'pengguna', 'siswa' => 'siswa', 'kelas' => 'kelas'][$section['type']]; ?>
                            <div class="settings-bulk-toolbar" id="settings-bulk-toolbar-<?= $escape($section['type']) ?>">
                                <label class="settings-select-all">
                                    <input type="checkbox" id="settings-select-all-<?= $escape($section['type']) ?>" aria-label="Pilih semua <?= $escape($selectionLabel) ?> yang terlihat">
                                    <span>Pilih semua</span>
                                </label>
                                <span class="settings-selected-count" id="settings-selected-count-<?= $escape($section['type']) ?>" aria-live="polite">0 <?= $escape($selectionLabel) ?> dipilih</span>
                                <div class="settings-bulk-actions">
                                    <button type="button" class="btn btn-outline settings-bulk-disable" id="settings-bulk-disable-<?= $escape($section['type']) ?>" disabled>Nonaktifkan</button>
                                    <?php if ($section['type'] === 'user'): ?>
                                        <button type="button" class="btn settings-bulk-delete" id="settings-bulk-delete-user" disabled>Hapus</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        <div class="modal-overlay settings-modal" id="settings-form-modal-<?= $escape($section['type']) ?>" data-settings-modal="<?= $escape($section['type']) ?>" role="dialog" aria-modal="true" aria-labelledby="settings-form-title-<?= $escape($section['type']) ?>" aria-hidden="true">
                            <div class="modal-content settings-modal-content">
                                <div class="modal-header settings-form-heading">
                                    <div class="modal-title-wrap">
                                        <i class="fa-solid fa-sliders modal-title-icon" aria-hidden="true"></i>
                                        <h3 id="settings-form-title-<?= $escape($section['type']) ?>"></h3>
                                    </div>
                                    <button type="button" class="close-modal" id="settings-close-<?= $escape($section['type']) ?>" aria-label="Tutup form">
                                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <?php if ($section['type'] === 'siswa'): ?>
                                    <div class="settings-input-modes" id="settings-input-modes-siswa" role="group" aria-label="Pilih cara input siswa">
                                        <button type="button" class="settings-input-mode is-active" data-settings-input-mode="manual" aria-pressed="true">Isi Form</button>
                                        <button type="button" class="settings-input-mode" data-settings-input-mode="file" aria-pressed="false">Unggah Excel</button>
                                    </div>
                                <?php endif; ?>
                                <form id="settings-form-<?= $escape($section['type']) ?>">
                                    <div class="settings-form-grid" id="settings-fields-<?= $escape($section['type']) ?>"></div>
                                    <div class="settings-form-actions">
                                        <p id="settings-message-<?= $escape($section['type']) ?>" role="status" aria-live="polite"></p>
                                        <div class="settings-form-buttons">
                                            <button type="button" class="btn btn-outline settings-cancel-button" id="settings-cancel-<?= $escape($section['type']) ?>">Batal</button>
                                            <button type="submit" class="btn settings-save-button" id="settings-save-<?= $escape($section['type']) ?>">Simpan</button>
                                        </div>
                                    </div>
                                </form>
                                <?php if ($section['type'] === 'siswa'): ?>
                                    <div class="settings-import-panel" id="settings-import-panel-siswa" hidden>
                                        <label class="settings-file-label" for="settings-file-siswa">Pilih file template siswa</label>
                                        <input class="settings-file-input" type="file" id="settings-file-siswa" accept=".xlsx,.xls">
                                        <p class="settings-import-message" id="settings-import-message-siswa" role="status" aria-live="polite">Pilih file template siswa yang sudah diisi.</p>
                                        <ul class="settings-import-preview" id="settings-import-preview-siswa" hidden></ul>
                                        <button type="button" class="btn settings-import-button" id="settings-import-button-siswa" disabled>Impor Data Siswa</button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="card settings-table-card">
                            <div class="table-scroll-wrap">
                                <table class="data-table-clean settings-table<?= $section['type'] === 'jadwal' ? ' settings-schedule-table' : '' ?>">
                                    <thead>
                                        <tr>
                                            <?php if (in_array($section['type'], ['mapel', 'mengajar', 'user', 'siswa', 'kelas'], true)): ?>
                                                <th class="settings-selection-column"><span class="sr-only">Pilih <?= $escape(['mapel' => 'mata pelajaran', 'mengajar' => 'pengampu', 'user' => 'pengguna', 'siswa' => 'siswa', 'kelas' => 'kelas'][$section['type']]) ?></span></th>
                                            <?php endif; ?>
                                            <?php foreach ($section['columns'] as $columnIndex => $column): ?>
                                                <th data-settings-sort-index="<?= (int) $columnIndex ?>" tabindex="0" aria-sort="none"><?= $escape($column) ?></th>
                                            <?php endforeach; ?>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="settings-table-body-<?= $escape($section['type']) ?>">
                                        <tr>
                                            <td colspan="<?= count($section['columns']) + 1 + (in_array($section['type'], ['mapel', 'mengajar', 'user', 'siswa', 'kelas'], true) ? 1 : 0) ?>" class="settings-table-state">Memuat data...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

            </div>
        </main>
        <div class="notification-toast-region" id="notificationToasts" aria-live="polite" aria-relevant="additions"></div>
        <div id="feature-modals"></div>
    </div>

    <script type="module" src="<?= appUrl('assets/js/modules/app.js') ?>"></script>
</body>

</html>