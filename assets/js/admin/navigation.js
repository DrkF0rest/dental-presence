import { appUrl } from '../shared/app-url.js';

export function initNavigation() {
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.querySelector('.sidebar-backdrop');
    const mainContent = document.querySelector('.main-content');
    const menuButton = document.getElementById('mobile-menu-btn');
    const menuIcon = menuButton?.querySelector('i');
    const sections = document.querySelectorAll('.view-section');
    const links = [...document.querySelectorAll('.sidebar-menu a[href^="#"], .mobile-bottom-nav a[href^="#"], .mobile-more-links a[href^="#"]')];
    const moreButton = document.getElementById('mobile-more-btn');
    const moreSheet = document.getElementById('mobile-more-sheet');
    const moreBackdrop = document.getElementById('mobile-more-backdrop');
    const title = document.getElementById('page-title');
    const subtitle = document.getElementById('page-subtitle');
    const subtitles = {
        'view-dashboard': 'Ringkasan kehadiran sekolah hari ini',
        'view-jadwal': 'Kelola jadwal mata pelajaran sekolah',
        'view-absensi': 'Riwayat kehadiran dan rekap presensi Anda',
        'view-scan-qr': 'Pindai QR untuk mencatat presensi masuk dan pulang',
        'view-mon-siswa': 'Pemantauan kehadiran dan catatan pelanggaran siswa',
        'view-mon-kelas': 'Pemantauan tingkat kehadiran di setiap kelas',
        'view-abs-siswa': 'Catatan kehadiran harian siswa hari ini',
        'view-laporan': 'Rekapitulasi dan ekspor data laporan kehadiran',
        'view-profile': 'Kode QR absensi bersama untuk seluruh pengguna',
        'view-user-settings': 'Kelola akun dan hak akses pengguna',
        'view-data-siswa': 'Kelola identitas, kelas, dan status siswa',
        'view-data-kelas': 'Kelola kelas dan penanggung jawabnya'
    };
    if (!sidebar) return;
    window.addEventListener('pageshow', event => {
        if (event.persisted) window.location.reload();
    });

    const isMobile = () => window.innerWidth <= 1024;
    const closeMoreMenu = () => {
        moreButton?.setAttribute('aria-expanded', 'false');
        moreSheet?.setAttribute('aria-hidden', 'true');
        moreBackdrop?.classList.remove('show');
        moreBackdrop?.setAttribute('aria-hidden', 'true');
    };
    const toggleMoreMenu = (value = moreButton?.getAttribute('aria-expanded') !== 'true') => {
        moreButton?.setAttribute('aria-expanded', String(value));
        moreSheet?.setAttribute('aria-hidden', String(!value));
        moreBackdrop?.classList.toggle('show', value);
        moreBackdrop?.setAttribute('aria-hidden', String(!value));
    };
    const isOpen = () => isMobile()
        ? sidebar.classList.contains('mobile-open')
        : !sidebar.classList.contains('sidebar-closed');
    const open = (value, moveFocus = true) => {
        const wasOpen = isOpen();
        if (isMobile()) {
            sidebar.classList.remove('sidebar-closed');
            sidebar.classList.toggle('mobile-open', value);
        } else {
            sidebar.classList.remove('mobile-open');
            sidebar.classList.toggle('sidebar-closed', !value);
        }
        const mobileOpen = isMobile() && value;
        if (backdrop) backdrop.classList.toggle('show', mobileOpen);
        if (backdrop) backdrop.setAttribute('aria-hidden', String(!mobileOpen));
        if (mainContent) mainContent.inert = mobileOpen;
        document.body.classList.toggle('sidebar-open', mobileOpen);
        menuButton?.setAttribute('aria-expanded', String(value));
        menuButton?.setAttribute('aria-label', value ? 'Tutup Menu' : 'Buka Menu');
        menuIcon?.classList.toggle('fa-chevron-left', value);
        menuIcon?.classList.toggle('fa-chevron-right', !value);
        if (value && isMobile() && moveFocus) {
            links[0]?.focus();
        } else if (!value && wasOpen && isMobile()) {
            menuButton?.focus();
        }
    };
    const activate = targetId => {
        if (!document.getElementById(targetId)) return;
        sections.forEach(section => section.classList.toggle('active', section.id === targetId));
        links.forEach(link => {
            const active = link.hash.slice(1) === targetId;
            link.closest('li')?.classList.toggle('active', active);
            link.classList.toggle('active', active);
            if (active) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        const isPrimaryMobileView = document.querySelector(`.mobile-bottom-nav a[href="#${targetId}"]`);
        moreButton?.classList.toggle('active', !isPrimaryMobileView);
        const link = links.find(entry => entry.hash.slice(1) === targetId);
        if (link && title) title.textContent = link.querySelector('.menu-text')?.textContent.trim() || link.textContent.trim();
        if (subtitle) subtitle.textContent = subtitles[targetId] || '';
        if (isMobile()) {
            open(false);
            closeMoreMenu();
        }
    };

    open(!isMobile(), false);
    activate(window.location.hash.slice(1) || 'view-dashboard');

    links.forEach(link => link.addEventListener('click', event => {
        event.preventDefault();
        history.pushState(null, '', link.hash);
        activate(link.hash.slice(1));
    }));
    window.addEventListener('popstate', () => activate(window.location.hash.slice(1) || 'view-dashboard'));
    window.addEventListener('hashchange', () => activate(window.location.hash.slice(1) || 'view-dashboard'));
    document.getElementById('btnOpenModalKelas')?.addEventListener('click', () => activate('view-mon-kelas'));
    menuButton?.addEventListener('click', () => open(!isOpen()));
    backdrop?.addEventListener('click', () => open(false));
    moreButton?.addEventListener('click', () => toggleMoreMenu());
    moreBackdrop?.addEventListener('click', closeMoreMenu);
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            if (moreButton?.getAttribute('aria-expanded') === 'true') closeMoreMenu();
            else if (isOpen()) open(false);
        }
    });
    document.getElementById('btnLogout')?.addEventListener('click', () => {
        window.location.href = appUrl('api/auth/logout.php');
    });
    document.getElementById('mobile-logout-btn')?.addEventListener('click', () => {
        const logoutPath = document.getElementById('btnLogoutStudent')
            ? 'api/user/student/logout.php'
            : 'api/auth/logout.php';
        window.location.href = appUrl(logoutPath);
    });
    document.getElementById('mobile-profile-btn')?.addEventListener('click', () => {
        closeMoreMenu();
        document.getElementById('profileTrigger')?.click();
    });
    document.getElementById('btnLogoutStudent')?.addEventListener('click', () => {
        window.location.href = appUrl('api/user/student/logout.php');
    });
    let wasMobile = isMobile();
    window.addEventListener('resize', () => {
        const nowMobile = isMobile();
        if (nowMobile !== wasMobile) {
            wasMobile = nowMobile;
            open(!nowMobile, false);
        }
    });
}
