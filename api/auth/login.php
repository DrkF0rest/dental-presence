<?php

require_once __DIR__ . '/session.php';

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/UsernameIdHelper.php';

$loginId = trim($_POST['username_id'] ?? '');
$password = $_POST['password'] ?? '';

if ($loginId === '' || $password === '') {
    $_SESSION['login_error'] = 'ID Login dan Kata Sandi tidak boleh kosong.';
    header('Location: ' . appUrl('app/login/admin/login.php'));
    exit;
}

if (!UsernameIdHelper::validate($loginId)) {
    $_SESSION['login_error'] = 'ID Login atau Kata Sandi salah.';
    header('Location: ' . appUrl('app/login/admin/login.php'));
    exit;
}

$stmt = $pdo->prepare(
    "SELECT id_user, username_id, password, role
    FROM user
    WHERE username_id = ? AND status = 'Aktif'
    LIMIT 1"
);
$stmt->execute([$loginId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user && UsernameIdHelper::extractRole($loginId) !== $user['role']) {
    $user = null;
}

if ($user && !password_verify($password, $user['password'])) {
    $user = null;
}

if (!$user) {
    $_SESSION['login_error'] = 'ID Login atau Kata Sandi salah.';
    header('Location: ' . appUrl('app/login/admin/login.php'));
    exit;
}

$rememberMe = isset($_POST['remember_me']);

if ($rememberMe) {
    setcookie(
        'saved_username_id',
        $user['username_id'],
        time() + (30 * 24 * 60 * 60),
        '/',
        '',
        true, // true kalau sudah HTTPS
        true
    );
} else {
    setcookie(
        'saved_username_id',
        '',
        time() - 3600,
        '/',
        '',
        true,
        true
    );
}

session_regenerate_id(true);

$role = $user['role'] === 'Kepsek' ? 'Admin' : $user['role'];
$_SESSION['user_id'] = (int) $user['id_user'];
$_SESSION['username_id'] = $user['username_id'];
$_SESSION['role'] = $role;
$_SESSION['active_mode'] = $role;

header('Location: ' . getDashboardPage($role));
exit;
