<?php
// handle login Siswa
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../../../config/config.php';

$nosis = trim($_POST['nosis'] ?? '');
$password = $_POST['password'] ?? '';

if ($nosis === '' || $password === '') {
    $_SESSION['login_error'] = 'No. Siswa dan Kata Sandi tidak boleh kosong.';
    header('Location: ' . getLoginPage());
    exit;
}

$stmt = $pdo->prepare(
    "SELECT id_siswa, nosis, nama, password, status
    FROM siswa
    WHERE nosis = ?
    LIMIT 1"
);
$stmt->execute([$nosis]);

$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student || !password_verify($password, $student['password'])) {
    $_SESSION['login_error'] = 'No. Siswa atau Kata Sandi salah.';
    header('Location: ' . getLoginPage());
    exit;
}

if ($student['status'] !== 'Aktif') {
    $_SESSION['login_error'] = 'Akun siswa Anda tidak aktif. Silakan hubungi administrator.';
    header('Location: ' . getLoginPage());
    exit;
}

$rememberMe = isset($_POST['remember']) || isset($_POST['remember_me']);
$cookieSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && $_SERVER['HTTPS'] !== '';

if ($rememberMe) {
    setcookie(
        'saved_nosis',
        $student['nosis'],
        time() + (30 * 24 * 60 * 60),
        '/',
        '',
        $cookieSecure,
        true
    );
} else {
    setcookie(
        'saved_nosis',
        '',
        time() - 3600,
        '/',
        '',
        $cookieSecure,
        true
    );
}

session_regenerate_id(true);

$_SESSION['user_id']    = (int) $student['id_siswa'];
$_SESSION['student_id'] = (int) $student['id_siswa'];
$_SESSION['nosis']      = $student['nosis'];
$_SESSION['nama']       = $student['nama'];
$_SESSION['role']       = 'Siswa';

header('Location: ' . getDashboardPage());
exit;
