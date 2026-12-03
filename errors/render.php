<?php

require_once __DIR__ . '/../config/paths.php';

function renderErrorPage(int $status): void
{
    $pages = [
        403 => [
            'title' => 'Akses ditolak',
            'eyebrow' => 'AKSES TERBATAS',
            'heading' => 'Halaman ini tidak dapat diakses',
            'description' => 'Akun Anda tidak memiliki izin untuk membuka halaman ini. Kembali ke halaman utama atau masuk dengan akun yang sesuai.',
            'action' => 'Kembali ke Beranda',
            'url' => appUrl('index.php'),
        ],
        404 => [
            'title' => 'Halaman tidak ditemukan',
            'eyebrow' => 'HALAMAN TIDAK DITEMUKAN',
            'heading' => 'Sepertinya halaman ini tidak ada',
            'description' => 'Alamat yang Anda buka mungkin salah atau halamannya sudah dipindahkan. Periksa kembali alamat, atau kembali ke beranda.',
            'action' => 'Kembali ke Beranda',
            'url' => appUrl('index.php'),
        ],
        503 => [
            'title' => 'Layanan sedang tidak tersedia',
            'eyebrow' => 'LAYANAN SEMENTARA TIDAK TERSEDIA',
            'heading' => 'Kami sedang melakukan pemeliharaan',
            'description' => 'Layanan Dental Presence sedang tidak tersedia untuk sementara. Silakan coba lagi beberapa saat lagi.',
            'action' => 'Coba Lagi',
            'url' => $_SERVER['REQUEST_URI'] ?? appUrl('index.php'),
        ],
    ];

    if (!isset($pages[$status])) {
        throw new InvalidArgumentException('Status halaman error tidak didukung.');
    }

    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');

    $page = $pages[$status];
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    ?>
    <!doctype html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="app-base-path" content="<?= $escape(appBasePath()) ?>">
        <title><?= $status ?> — <?= $escape($page['title']) ?> | Dental Presence</title>
        <link rel="icon" type="image/webp" href="<?= $escape(appUrl('assets/images/Logo-Sekolah.webp')) ?>">
        <link rel="stylesheet" href="<?= $escape(appUrl('assets/css/error-pages.css')) ?>">
    </head>
    <body>
        <main class="error-page">
            <section class="error-card" aria-labelledby="error-heading">
                <a class="school-brand" href="<?= $escape(appUrl('index.php')) ?>" aria-label="Dental Presence — Beranda">
                    <img src="<?= $escape(appUrl('assets/images/Logo-Sekolah.webp')) ?>" alt="">
                    <span>Dental Presence</span>
                </a>
                <div class="error-content">
                    <p class="error-code"><?= $status ?></p>
                    <p class="error-eyebrow"><?= $escape($page['eyebrow']) ?></p>
                    <h1 id="error-heading"><?= $escape($page['heading']) ?></h1>
                    <p class="error-description"><?= $escape($page['description']) ?></p>
                    <a class="error-action" href="<?= $escape($page['url']) ?>"><?= $escape($page['action']) ?></a>
                </div>
                <p class="error-footer">SMK Dental Asisten Sekesal Jakarta</p>
            </section>
        </main>
    </body>
    </html>
    <?php
}
