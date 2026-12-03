<?php
require_once __DIR__ . '/../../../config/paths.php';

session_start();
$savedNosis = $_COOKIE['saved_nosis'] ?? '';
$loginError = $_SESSION['login_error'] ?? null;
unset($_SESSION['login_error']);

?>

<!doctype html>
<html lang="id">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="app-base-path" content="<?= htmlspecialchars(appBasePath(), ENT_QUOTES, 'UTF-8') ?>" />
  <title>Dental Presence - Masuk Siswa</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <link rel="icon" type="image/webp" href="<?= appUrl('assets/images/Logo-Sekolah.webp') ?>" />
  <link rel="stylesheet" href="<?= appUrl('assets/css/login.css') ?>" />
</head>

<body>
  <!-- LOGIN PAGE -->
  <div id="login-page">
    <div class="login-card">
      <div class="card-left">
        <div class="decor-circle decor-top"></div>
        <div class="decor-circle decor-bottom"></div>
        <div class="logo-container">
          <img src="<?= appUrl('assets/images/Logo-Sekolah.webp') ?>" alt="Logo SMK Dental Asisten Sekesal Jakarta" class="school-logo" />
        </div>
        <h2>DENTAL PRESENCE</h2>
        <p>Yayasan Hang Tuah<br>SMK Dental Asisten Sekesal Jakarta</p>
      </div>
      <div class="card-right">
        <h2>Masuk ke Dashboard Siswa</h2>
        <p class="subtitle">
          Silakan masuk menggunakan nomor siswa untuk mengakses dashboard presensi.
        </p>
        <form id="loginForm" action="<?= appUrl('api/user/student/login.php') ?>" method="POST">

          <div class="form-group">
            <div class="input-wrapper">
              <i class="fa-regular fa-user icon-left"></i>

              <input
                type="text"
                name="nosis"
                id="nosis"
                value="<?= htmlspecialchars($savedNosis, ENT_QUOTES, 'UTF-8') ?>"
                placeholder="No. siswa"
                required />
            </div>
          </div>

          <div class="form-group">
            <div class="input-wrapper">
              <i class="fa-solid fa-lock icon-left"></i>

              <input
                type="password"
                name="password"
                id="password"
                placeholder="Kata sandi"
                required />

              <i class="fa-regular fa-eye icon-right" id="togglePassword"></i>
            </div>
          </div>

          <div
            id="login-error"
            class="login-error-msg"
            style="<?= $loginError ? 'display: flex;' : 'display: none;' ?>"
            role="alert">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <span><?= htmlspecialchars($loginError ?? '') ?></span>
          </div>

          <div class="form-options">
            <label class="remember-me" for="remember">
              <input
                type="checkbox"
                name="remember"
                id="remember"
                value="1"
                <?= !empty($savedNosis) ? 'checked' : '' ?> />
              <span class="custom-checkbox"></span>
              Ingat saya
            </label>
          </div>

          <button type="submit" class="btn-submit">
            Masuk <i class="fa-solid fa-arrow-right"></i>
          </button>
          <div class="footer">
            <p>
              Hak Cipta © <?= date("Y") ?> Dental Presence - Sistem Presensi Digital<br>
              Dikembangkan oleh <a href="https://instagram.com/pkm.dentall" target="_blank">PKM Dental Universitas Pamulang</a>
            </p>
          </div>
        </form>
      </div>
    </div>
  </div>
  <script type="module" src="<?= appUrl('assets/js/modules/app.js') ?>"></script>
</body>

</html>
