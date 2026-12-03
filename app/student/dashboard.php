<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../api/auth/session.php';

requireStudent();

$studentId = $_SESSION['student_id'] ?? $_SESSION['user_id'];

// Retrieve student profile
$stmt = $pdo->prepare("
    SELECT s.id_siswa, s.nosis, s.nama, s.gender, s.id_kelas, k.kode_kelas
    FROM siswa s
    JOIN kelas k ON k.id_kelas = s.id_kelas
    WHERE s.id_siswa = ?
    LIMIT 1
");
$stmt->execute([$studentId]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    exit('Profil tidak ditemukan.');
}

$name = mb_strtoupper(mb_substr($profile['nama'], 0, 1, 'UTF-8'), 'UTF-8');
$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$attendanceCsrfToken = $_SESSION['student_attendance_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['student_attendance_csrf'] = $attendanceCsrfToken;
$attendanceStatusLabel = static fn($status) => in_array(strtolower((string) $status), ['alpa', 'tanpa_keterangan'], true)
    ? 'Tanpa Keterangan'
    : ucfirst((string) $status);

$today = date('Y-m-d');
$hariIniLengkap = date('l, d F Y');

// Determine current semester
$year = date('Y');
$month = date('m');
$semester = ($month >= 1 && $month <= 6) ? 'Semester 1' : 'Semester 2';
$tahun_ajaran = $semester === 'Semester 1' ? ($year - 1) . '/' . $year : $year . '/' . ($year + 1);
$reportPeriodStart = $semester === 'Semester 1' ? sprintf('%s-01-01', $year) : sprintf('%s-07-01', $year);
$reportPeriodEnd = $today;

// Absen hari ini
$stmt = $pdo->prepare("
    SELECT id_absen, waktu_masuk, waktu_keluar, status,
        CASE
            WHEN status = 'terlambat' OR (status = 'hadir' AND TIME(waktu_masuk) > '06:30:00') THEN 'terlambat'
            WHEN status = 'alpa' THEN 'tanpa_keterangan'
            ELSE status
        END AS status_tampilan
    FROM absen
    WHERE id_siswa = ? AND tanggal = ?
    LIMIT 1
");
$stmt->execute([$studentId, $today]);
$absenHariIni = $stmt->fetch(PDO::FETCH_ASSOC);
$scannerStage = !$absenHariIni || !$absenHariIni['waktu_masuk']
    ? 'masuk'
    : (!$absenHariIni['waktu_keluar'] ? 'pulang' : 'selesai');
if ($absenHariIni && $absenHariIni['status'] !== 'hadir') {
    $scannerStage = 'tercatat';
}
$checkoutCooldownRemaining = 0;
if ($scannerStage === 'pulang' && $absenHariIni['waktu_masuk']) {
    $cooldownQuery = $pdo->prepare('
        SELECT GREATEST(0, 60 - TIMESTAMPDIFF(SECOND, waktu_masuk, CURRENT_TIMESTAMP))
        FROM absen
        WHERE id_absen = ?
    ');
    $cooldownQuery->execute([$absenHariIni['id_absen']]);
    $checkoutCooldownRemaining = (int) $cooldownQuery->fetchColumn();
}

$absenMasuk = $absenHariIni && $absenHariIni['waktu_masuk'] ? date('H:i', strtotime($absenHariIni['waktu_masuk'])) : '--:--';
$absenKeluar = $absenHariIni && $absenHariIni['waktu_keluar'] ? date('H:i', strtotime($absenHariIni['waktu_keluar'])) : '--:--';

// Statistik semester ini
$stmt = $pdo->prepare("
    SELECT 
        COALESCE(SUM(status IN ('hadir', 'terlambat')), 0) AS hadir,
        COALESCE(SUM(status = 'izin'), 0) AS izin,
        COALESCE(SUM(status = 'sakit'), 0) AS sakit,
        COALESCE(SUM(status IN ('alpa', 'tanpa_keterangan')), 0) AS tanpa_keterangan,
        COUNT(id_absen) AS total_hari
    FROM absen 
    WHERE id_siswa = ? AND tanggal >= ? AND tanggal <= ?
");
$stmt->execute([$studentId, $reportPeriodStart, $reportPeriodEnd]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$hadir = (int)$stats['hadir'];
$izin = (int)$stats['izin'];
$sakit = (int)$stats['sakit'];
$tanpa_keterangan = (int)$stats['tanpa_keterangan'];
$total_hari = (int)$stats['total_hari'];

// Rekap absensi siswa (semua atau per bulan)
$stmt = $pdo->prepare("
    SELECT a.id_user, a.tanggal, a.waktu_masuk, a.waktu_keluar, a.status,
        CASE
            WHEN a.status = 'terlambat' OR (a.status = 'hadir' AND TIME(a.waktu_masuk) > '06:30:00') THEN 'terlambat'
            WHEN a.status = 'alpa' THEN 'tanpa_keterangan'
            ELSE a.status
        END AS status_tampilan,
        a.metode,
        CASE WHEN a.metode = 'QR' THEN '' ELSE COALESCE(u.nama, '') END AS nama_guru
    FROM absen a
    LEFT JOIN user u ON u.id_user = a.id_user
    WHERE a.id_siswa = ?
    ORDER BY a.tanggal DESC
");
$stmt->execute([$studentId]);
$riwayatAbsen = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Jadwal Pelajaran sesuai kelas
$jadwalMingguan = [];
$days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
if ($profile['id_kelas']) {
    $stmt = $pdo->prepare("
        SELECT j.hari, j.durasi, mp.nama_mapel, u.nama AS nama_guru
        FROM jadwal j
        JOIN mengajar m ON m.id_mengajar = j.id_mengajar
        JOIN mapel mp ON mp.id_mapel = m.id_mapel
        JOIN user u ON u.id_user = m.id_user
        WHERE m.id_kelas = ? AND m.status = 'Aktif'
        ORDER BY FIELD(j.hari, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'), mp.nama_mapel
    ");
    $stmt->execute([$profile['id_kelas']]);
    $jadwalRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($days as $day) {
        $jadwalMingguan[$day] = [];
    }
    foreach ($jadwalRows as $j) {
        $jadwalMingguan[$j['hari']][] = $j;
    }
}

$semesterEnd = $semester === 'Semester 1'
    ? sprintf('%s-06-30', $year)
    : sprintf('%s-12-31', $year);
$scheduledWeekdays = array_keys(array_filter($jadwalMingguan));
if (!$scheduledWeekdays) {
    $scheduledWeekdays = $days;
}
$scheduledDayNumbers = [];
foreach ($days as $index => $day) {
    if (in_array($day, $scheduledWeekdays, true)) {
        $scheduledDayNumbers[] = $index + 1;
    }
}

$totalSemesterDays = 0;
$semesterDate = new DateTimeImmutable($reportPeriodStart);
$semesterEndDate = new DateTimeImmutable($semesterEnd);
while ($semesterDate <= $semesterEndDate) {
    if (in_array((int) $semesterDate->format('N'), $scheduledDayNumbers, true)) {
        $totalSemesterDays++;
    }
    $semesterDate = $semesterDate->modify('+1 day');
}
$remainingSemesterDays = max(0, $totalSemesterDays - $total_hari);
$persentase = $totalSemesterDays > 0
    ? min(100, (int) round(($hadir / $totalSemesterDays) * 100))
    : 0;
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="app-base-path" content="<?= htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Dental Presence - Dashboard Siswa</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/webp" href="<?= appUrl('assets/images/Logo-Sekolah.webp') ?>">
    <link rel="stylesheet" href="<?= appUrl('assets/css/admin/admin.css') ?>">
    <link rel="stylesheet" href="<?= appUrl('assets/css/admin/admin-settings.css') ?>">
    <link rel="stylesheet" href="<?= appUrl('assets/css/student/student.css') ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://unpkg.com/html5-qrcode"></script>
</head>

<body>
    <div id="app-layout" style="display: none" data-user-id="<?= $escape($studentId) ?>" data-user-role="Siswa">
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
                <li class="sidebar-menu-header">Menu Utama</li>
                <li class="active">
                    <a href="#view-dashboard"><i class="fa-solid fa-border-all"></i><span class="menu-text">Dashboard</span></a>
                </li>
                <li>
                    <a href="#view-absensi"><i class="fa-solid fa-calendar-check"></i><span class="menu-text">Absensi</span></a>
                </li>
                <li>
                    <a href="#view-jadwal"><i class="fa-solid fa-book"></i><span class="menu-text">Jadwal Pelajaran</span></a>
                </li>
                <li>
                    <a href="#view-scan-qr"><i class="fa-solid fa-qrcode"></i><span class="menu-text">Pindai QR Absensi</span></a>
                </li>
            </ul>
            <div class="sidebar-bottom">
                <li id="btnLogoutStudent">
                    <i class="fa-solid fa-sign-out-alt"></i><span class="menu-text">Keluar</span>
                </li>
            </div>
        </nav>
        <div class="sidebar-backdrop" aria-hidden="true"></div>
        <nav class="mobile-bottom-nav" aria-label="Navigasi utama siswa">
            <a href="#view-dashboard" class="mobile-nav-item" aria-label="Dashboard">
                <i class="fa-solid fa-border-all" aria-hidden="true"></i>
                <span>Beranda</span>
            </a>
            <a href="#view-absensi" class="mobile-nav-item" aria-label="Absensi">
                <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
                <span>Absensi</span>
            </a>
            <a href="#view-scan-qr" class="mobile-nav-item mobile-nav-qr" aria-label="Pindai QR Absensi">
                <span class="mobile-nav-qr-icon"><i class="fa-solid fa-qrcode" aria-hidden="true"></i></span>
                <span>Pindai QR</span>
            </a>
            <a href="#view-jadwal" class="mobile-nav-item" aria-label="Jadwal Pelajaran">
                <i class="fa-solid fa-book" aria-hidden="true"></i>
                <span>Jadwal</span>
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
                    <button id="mobile-menu-btn" class="hamburger-btn" aria-label="Buka Menu" aria-controls="sidebar" aria-expanded="false">
                        <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                    </button>
                    <div class="topbar-header-info">
                        <h2 id="page-title">Dashboard Siswa</h2>
                        <p class="page-subtitle" id="page-subtitle">Selamat datang kembali, <?= $escape($profile['nama']) ?></p>
                    </div>
                </div>
                <div class="topbar-right">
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

                <!-- View Dashboard -->
                <div id="view-dashboard" class="view-section active">
                    <div class="dashboard-header-flex">
                        <h4>Status Presensi Hari Ini</h4>
                        <button type="button" class="btn btn-primary" id="btnBukaScanner" style="padding: 0.4rem 1rem; border-radius: 6px; font-weight: 500;">
                            Buka Pemindai QR Absensi
                        </button>
                    </div>

                    <div class="presensi-cards-grid">
                        <div class="card presensi-card">
                            <div class="presensi-label">Absen Masuk</div>
                            <?php if ($absenHariIni && $absenHariIni['waktu_masuk']): ?>
                                <div class="presensi-time text-green" id="attendanceEntryTime"><?= date('H:i', strtotime($absenHariIni['waktu_masuk'])) ?></div>
                                <div class="presensi-status" id="attendanceEntryStatus"><?= $absenHariIni['status_tampilan'] === 'terlambat' ? 'Terlambat' : 'Sudah dilakukan' ?></div>
                            <?php else: ?>
                                <div class="presensi-time text-green" id="attendanceEntryTime">-</div>
                                <div class="presensi-status" id="attendanceEntryStatus">Belum dilakukan</div>
                            <?php endif; ?>
                        </div>
                        <div class="card presensi-card">
                            <div class="presensi-label">Absen Selesai</div>
                            <?php if ($absenHariIni && $absenHariIni['waktu_keluar']): ?>
                                <div class="presensi-time text-orange" id="attendanceExitTime"><?= date('H:i', strtotime($absenHariIni['waktu_keluar'])) ?></div>
                                <div class="presensi-status" id="attendanceExitStatus">Sudah dilakukan</div>
                            <?php else: ?>
                                <div class="presensi-time text-green" id="attendanceExitTime">-</div>
                                <div class="presensi-status" id="attendanceExitStatus">Belum dilakukan</div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="dashboard-header-flex mt-6">
                        <h4>Kehadiran Semester Ini</h4>
                        <span class="font-semibold"><?= $tahun_ajaran ?></span>
                    </div>
                    <div class="card kehadiran-card">
                        <div class="kehadiran-chart-wrap">
                            <canvas id="attendanceDonutChart"
                                data-hadir="<?= $hadir ?>"
                                data-sakit="<?= $sakit ?>"
                                data-izin="<?= $izin ?>"
                                data-alpa="<?= $tanpa_keterangan ?>"
                                data-sisa-semester="<?= $remainingSemesterDays ?>"
                                data-total-hari-semester="<?= $totalSemesterDays ?>"
                                data-persentase="<?= $persentase ?>">
                            </canvas>
                            <div class="chart-center-text">
                                <span class="percent-val">0%</span>
                                <span class="percent-label">Hadir</span>
                            </div>
                        </div>
                        <div class="kehadiran-list">
                            <div class="kehadiran-item">
                                <span class="k-label">Hadir</span>
                                <span class="k-val"><?= $hadir ?> hari</span>
                            </div>
                            <div class="kehadiran-item">
                                <span class="k-label">Sakit</span>
                                <span class="k-val"><?= $sakit ?> hari</span>
                            </div>
                            <div class="kehadiran-item">
                                <span class="k-label">Izin</span>
                                <span class="k-val"><?= $izin ?> hari</span>
                            </div>
                            <div class="kehadiran-item">
                                <span class="k-label">Tanpa Keterangan</span>
                                <span class="k-val"><?= $tanpa_keterangan ?> hari</span>
                            </div>
                        </div>
                    </div>

                    <div class="dashboard-header-flex mt-6">
                        <h4>Jadwal Hari Ini</h4>
                        <button type="button" id="btnLihatSemua" class="btn-outline-small">Lihat semua</button>
                    </div>
                    <div class="card jadwal-card">
                        <?php
                        $hariTeks = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
                        $hariIniIndo = $hariTeks[date('l')];
                        if (empty($jadwalMingguan[$hariIniIndo])):
                        ?>
                            <div class="activity-empty">Tidak ada jadwal hari ini.</div>
                        <?php else: ?>
                            <div class="table-scroll-wrap">
                                <table class="data-table-clean table-bordered" style="border-collapse: collapse;">
                                    <thead style="background-color: #f1f5f9;">
                                        <tr>
                                            <th style="padding: 12px 16px; color: #475569;">WAKTU</th>
                                            <th style="padding: 12px 16px; color: #475569;">MATA PELAJARAN</th>
                                            <th style="padding: 12px 16px; color: #475569;">GURU PENGAMPU</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $startTime = strtotime('07:00');
                                        foreach ($jadwalMingguan[$hariIniIndo] as $j):
                                            $endTime = $startTime + ($j['durasi'] * 60);
                                            $timeStr = date('H:i', $startTime) . ' - ' . date('H:i', $endTime);
                                            $startTime = $endTime;
                                        ?>
                                            <tr>
                                                <td style="font-weight:600; color:#3b82f6; white-space:nowrap; width: 20%;"><i class="fa-regular fa-clock" style="margin-right: 6px;"></i><?= $timeStr ?></td>
                                                <td style="font-weight:600; color:#0f172a;"><?= $escape($j['nama_mapel']) ?></td>
                                                <td><?= $escape($j['nama_guru']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- View Absensi -->
                <div id="view-absensi" class="view-section">
                    <div class="page-inner-header">
                        <div class="page-inner-title"><i class="fa-solid fa-calendar-check page-icon"></i>
                            <h2>Rekap Presensi Siswa</h2>
                        </div>
                    </div>
                    <div class="card abs-siswa-table-card">
                        <div class="table-scroll-wrap">
                            <table class="data-table-clean">
                                <thead>
                                    <tr>
                                        <th>TANGGAL</th>
                                        <th>JAM MASUK</th>
                                        <th>JAM PULANG</th>
                                        <th>GURU</th>
                                        <th>STATUS</th>
                                        <th>METODE</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$riwayatAbsen): ?>
                                        <tr>
                                            <td colspan="5" style="text-align:center;padding:40px 20px;color:#94a3b8;font-style:italic;">Belum ada data presensi</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($riwayatAbsen as $absen): ?>
                                            <tr>
                                                <td><?= $escape(date('d-m-Y', strtotime($absen['tanggal']))) ?></td>
                                                <td><?= $escape($absen['waktu_masuk'] ? date('H:i', strtotime($absen['waktu_masuk'])) : '-') ?></td>
                                                <td><?= $escape($absen['waktu_keluar'] ? date('H:i', strtotime($absen['waktu_keluar'])) : '-') ?></td>
                                                <td><?= $escape($absen['nama_guru']) ?></td>
                                                <td><span class="badge badge-<?= $escape(strtolower($absen['status_tampilan'])) ?>"><?= $escape($attendanceStatusLabel($absen['status_tampilan'])) ?></span></td>
                                                <td><?= $escape($absen['metode']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- View Jadwal Pelajaran -->
                <div id="view-jadwal" class="view-section">
                    <div class="page-inner-header" style="display:flex; justify-content:space-between; align-items:center;">
                        <div class="page-inner-title"><i class="fa-solid fa-book page-icon"></i>
                            <h2>Jadwal Pelajaran Kelas <?= $escape($profile['kode_kelas']) ?></h2>
                        </div>
                        <button type="button" class="btn btn-outline" id="btnPrintJadwal" title="Cetak Jadwal">
                            <i class="fa-solid fa-print text-blue"></i> Cetak
                        </button>
                    </div>
                    <div class="card" id="printable-jadwal">
                        <header class="qr-school-header print-only-header">
                            <img src="<?= appUrl('assets/images/Logo-Sekolah.webp') ?>" alt="Logo SMK Dental Asisten Sekesal Jakarta" width="88" height="88">
                            <div class="qr-school-heading">
                                <p class="qr-school-foundation">Yayasan Hang Tuah</p>
                                <h1>SMK Dental Asisten Sekesal Jakarta</h1>
                                <p class="qr-school-label">Lembar Jadwal Pelajaran</p>
                            </div>
                        </header>
                        <div class="qr-school-details print-only-header">
                            <span><strong>NPSN</strong> 20109319</span>
                            <span><strong>Akreditasi</strong> A</span>
                            <span><strong>Tahun Ajaran</strong> <?= $escape($tahun_ajaran) ?></span>
                            <span><strong>Kelas</strong> <?= $escape($profile['kode_kelas']) ?></span>
                        </div>
                        <div class="table-scroll-wrap schedule-table-wrap">
                            <table class="data-table-clean table-bordered schedule-table" style="border-collapse: collapse;">
                                <thead style="background-color: #f1f5f9;">
                                    <tr>
                                        <th style="padding: 12px 16px; color: #475569;">HARI</th>
                                        <th style="padding: 12px 16px; color: #475569;">WAKTU</th>
                                        <th style="padding: 12px 16px; color: #475569;">MATA PELAJARAN</th>
                                        <th style="padding: 12px 16px; color: #475569;">GURU PENGAMPU</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($jadwalRows)): ?>
                                        <tr>
                                            <td colspan="4" style="text-align:center;padding:40px 20px;color:#94a3b8;font-style:italic;">Belum ada jadwal untuk kelas ini</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($days as $day): ?>
                                            <?php if (!empty($jadwalMingguan[$day])): ?>
                                                <?php
                                                $first = true;
                                                $startTime = strtotime('07:00');
                                                foreach ($jadwalMingguan[$day] as $j):
                                                    $endTime = $startTime + ($j['durasi'] * 60);
                                                    $timeStr = date('H:i', $startTime) . ' - ' . date('H:i', $endTime);
                                                    $startTime = $endTime;
                                                ?>
                                                    <tr data-day="<?= $escape($day) ?>"<?= $first ? ' data-day-start="true" style="border-top: 2px solid #cbd5e1;"' : '' ?>>
                                                        <?php if ($first): ?>
                                                            <td rowspan="<?= count($jadwalMingguan[$day]) ?>" style="vertical-align:middle; text-align:center; font-weight:700; text-transform:uppercase; background-color:#f8fafc; border-right:2px solid #e2e8f0; width: 15%;"><?= $escape($day) ?></td>
                                                            <?php $first = false; ?>
                                                        <?php endif; ?>
                                                        <td data-label="Waktu" style="font-weight:600; color:#3b82f6; white-space:nowrap; width: 20%;"><i class="fa-regular fa-clock" style="margin-right: 6px;"></i><?= $timeStr ?></td>
                                                        <td data-label="Mata pelajaran" style="font-weight:600; color:#0f172a;"><?= $escape($j['nama_mapel']) ?></td>
                                                        <td data-label="Guru pengampu"><?= $escape($j['nama_guru']) ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <!-- QR Scanner -->
                <div class="view-section" id="view-scan-qr">
                    <div class="page-inner-header">
                        <div class="page-iner-title"><i class="fa-solid fa-qrcode page-icon"></i>
                            <h2>Pindai QR Absensi</h2>
                        </div>
                    </div>
                    <section class="card student-qr-scanner-card" id="attendanceScanner"
                        data-stage="<?= $escape($scannerStage) ?>"
                        data-checkout-cooldown="<?= $checkoutCooldownRemaining ?>"
                        data-csrf-token="<?= $escape($attendanceCsrfToken) ?>">
                        <div class="student-qr-layout" id="attendanceScannerLayout"<?= in_array($scannerStage, ['selesai', 'tercatat'], true) ? ' hidden' : '' ?>>
                            <div class="student-qr-camera-column">
                                <div id="reader" class="student-qr-reader" aria-label="Kamera pemindai QR"></div>
                            </div>
                            <div class="student-qr-details">
                                <span class="student-qr-eyebrow">Absensi hari ini</span>
                                <h3 id="attendanceScanHeading"></h3>
                                <p class="student-qr-instruction" id="attendanceScanInstruction"></p>
                                <ol class="student-qr-steps" aria-label="Tahap absensi">
                                    <li id="attendanceEntryStep"><span>01</span> Masuk</li>
                                    <li id="attendanceExitStep"><span>02</span> Pulang</li>
                                </ol>
                                <p class="student-qr-status" id="attendanceScanStatus" role="status" aria-live="polite">
                                    <span class="student-qr-status-dot" aria-hidden="true"></span>
                                    <span id="attendanceScanStatusText">Menghubungkan kamera...</span>
                                </p>
                            </div>
                        </div>
                        <div class="student-qr-complete" id="attendanceCompleteCard"
                            data-state="<?= $escape($scannerStage) ?>"<?= in_array($scannerStage, ['selesai', 'tercatat'], true) ? '' : ' hidden' ?>>
                            <div class="student-qr-complete-icon" aria-hidden="true">
                                <i class="fa-solid <?= $scannerStage === 'tercatat' ? 'fa-clipboard-check' : 'fa-circle-check' ?>"></i>
                            </div>
                            <div class="student-qr-complete-copy">
                                <span class="student-qr-eyebrow" id="attendanceCompleteEyebrow"><?= $scannerStage === 'tercatat' ? 'Status presensi' : 'Presensi tercatat' ?></span>
                                <h3 id="attendanceCompleteHeading"><?= $scannerStage === 'tercatat' ? 'Absensi Sudah Dicatat' : 'Absensi Hari Ini Selesai' ?></h3>
                                <p id="attendanceCompleteMessage">
                                    <?php if ($scannerStage === 'tercatat'): ?>
                                        Status hari ini: <?= $escape($attendanceStatusLabel($absenHariIni['status'])) ?>.
                                    <?php else: ?>
                                        Waktu masuk dan pulang hari ini sudah tercatat.
                                    <?php endif; ?>
                                </p>
                            </div>
                            <dl class="student-qr-completion-times" id="attendanceCompletedTimes"<?= $scannerStage === 'selesai' ? '' : ' hidden' ?>>
                                <div><dt>Absen masuk</dt><dd id="completedEntryTime"><?= $escape($absenMasuk) ?></dd></div>
                                <div><dt>Absen pulang</dt><dd id="completedExitTime"><?= $escape($absenKeluar) ?></dd></div>
                            </dl>
                        </div>
                    </section>
                </div>
                <!-- Profile Modal -->
                <div class="modal-overlay" id="profileModal" role="dialog" aria-modal="true" aria-labelledby="profileModalTitle" aria-hidden="true">
                    <div class="modal-content modal-profil-container">
                        <div class="modal-header profile-modal-header">
                            <div class="modal-title-wrap"><i class="fa-regular fa-user modal-title-icon"></i>
                                <h3 id="profileModalTitle">Profil Siswa</h3>
                            </div><button class="close-modal" id="btnCloseProfileModal" aria-label="Tutup Modal"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                        <div class="profil-cards-grid" style="grid-template-columns: 1fr;">
                            <div class="profil-card profil-card-personal">
                                <div class="profil-card-personal-top">
                                    <div class="profil-personal-centered">
                                        <div class="avatar-large avatar-purple-solid" id="profileAvatarModal"><?= htmlspecialchars($name) ?></div>
                                        <div id="profilIdentityDisplay" class="profil-identity-center">
                                            <h3 class="profil-fullname" id="profilNamaDisplay"><?= htmlspecialchars($profile['nama']) ?></h3>
                                            <p id="profilRoleDisplay" class="profil-position">Siswa - <?= htmlspecialchars($profile['kode_kelas']) ?></p>
                                        </div>
                                    </div>
                                </div>
                                <div class="profil-card-divider"></div>
                                <div class="profil-info-list">
                                    <div class="profil-info-row"><span class="profil-info-label">Nama Lengkap</span>
                                        <div class="profil-info-value"><?= htmlspecialchars($profile['nama']) ?></div>
                                    </div>
                                    <div class="profil-info-row"><span class="profil-info-label">Nomor Siswa</span>
                                        <div class="profil-info-value"><?= htmlspecialchars($profile['nosis']) ?></div>
                                    </div>
                                    <div class="profil-info-row"><span class="profil-info-label">Jenis Kelamin</span>
                                        <div class="profil-info-value"><?= htmlspecialchars($profile['gender']) ?></div>
                                    </div>
                                    <div class="profil-info-row"><span class="profil-info-label">Kelas</span>
                                        <div class="profil-info-value"><?= htmlspecialchars($profile['kode_kelas']) ?></div>
                                    </div>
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
                        <form id="changePasswordForm" data-endpoint="<?= appUrl('api/user/student/change-password.php') ?>" novalidate>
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
            </div>
        </main>
        <div class="notification-toast-region" id="notificationToasts" aria-live="polite" aria-relevant="additions"></div>
    </div>

    <!-- Scripts -->
    <script type="module" src="<?= appUrl('assets/js/modules/app.js') ?>"></script>
    <script type="module" src="<?= appUrl('assets/js/student/student.js') ?>"></script>
</body>

</html>