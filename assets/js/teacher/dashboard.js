import { appUrl } from '../shared/app-url.js';
import { initNotifications } from '../admin/notifications.js';
import { initProfile } from '../admin/profile.js';
import { initTableSorting } from '../modules/table-sorting.js';
import { initResponsiveTables } from '../shared/responsive-tables.js';

const subtitles = {
    'view-dashboard': 'Ringkasan kegiatan mengajar dan kehadiran siswa hari ini',
    'view-jadwal': 'Jadwal mata pelajaran dan kelas yang Anda ajar',
    'view-data-kelas': 'Pilih kelas untuk mengelola absensi siswa',
    'view-absensi-siswa': 'Catatan kehadiran siswa pada kelas yang Anda ajar',
    'view-laporan': 'Rekap kehadiran siswa berdasarkan periode'
};

function initNavigation() {
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.querySelector('.sidebar-backdrop');
    const main = document.querySelector('.main-content');
    const menuButton = document.getElementById('mobile-menu-btn');
    const menuIcon = menuButton?.querySelector('i');
    const sections = [...document.querySelectorAll('.view-section')];
    const links = [...document.querySelectorAll('.sidebar-menu a[href^="#"], .mobile-bottom-nav a[href^="#"], .mobile-more-links a[href^="#"]')];
    const moreButton = document.getElementById('mobile-more-btn');
    const moreSheet = document.getElementById('mobile-more-sheet');
    const moreBackdrop = document.getElementById('mobile-more-backdrop');
    const title = document.getElementById('page-title');
    const subtitle = document.getElementById('page-subtitle');
    if (!sidebar) return;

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
    const isMenuOpen = () => isMobile()
        ? sidebar.classList.contains('mobile-open')
        : !sidebar.classList.contains('teacher-sidebar-closed');
    const setMenuOpen = open => {
        if (isMobile()) {
            sidebar.classList.remove('teacher-sidebar-closed');
            sidebar.classList.toggle('mobile-open', open);
        } else {
            sidebar.classList.remove('mobile-open');
            sidebar.classList.toggle('teacher-sidebar-closed', !open);
        }
        const mobileOpen = isMobile() && open;
        backdrop?.classList.toggle('show', mobileOpen);
        if (main) main.inert = mobileOpen;
        document.body.classList.toggle('sidebar-open', mobileOpen);
        menuButton?.setAttribute('aria-expanded', String(open));
        menuButton?.setAttribute('aria-label', open ? 'Tutup Menu' : 'Buka Menu');
        menuIcon?.classList.toggle('fa-chevron-left', open);
        menuIcon?.classList.toggle('fa-chevron-right', !open);
    };
    const activate = id => {
        if (!sections.some(section => section.id === id)) id = 'view-dashboard';
        sections.forEach(section => section.classList.toggle('active', section.id === id));
        links.forEach(link => {
            const active = link.hash.slice(1) === id;
            link.closest('li')?.classList.toggle('active', active);
            link.classList.toggle('active', active);
            if (active) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        const isPrimaryMobileView = document.querySelector(`.mobile-bottom-nav a[href="#${id}"]`);
        moreButton?.classList.toggle('active', !isPrimaryMobileView);
        const activeLink = links.find(link => link.hash.slice(1) === id);
        if (activeLink && title) title.textContent = activeLink.textContent.trim();
        if (subtitle) subtitle.textContent = subtitles[id] || '';
        if (isMobile()) {
            setMenuOpen(false);
            closeMoreMenu();
        }
    };

    setMenuOpen(!isMobile());
    activate(window.location.hash.slice(1) || 'view-dashboard');
    links.forEach(link => link.addEventListener('click', event => {
        event.preventDefault();
        history.pushState(null, '', link.hash);
        activate(link.hash.slice(1));
    }));
    window.addEventListener('popstate', () => activate(window.location.hash.slice(1)));
    window.addEventListener('hashchange', () => activate(window.location.hash.slice(1)));
    menuButton?.addEventListener('click', () => setMenuOpen(!isMenuOpen()));
    backdrop?.addEventListener('click', () => setMenuOpen(false));
    moreButton?.addEventListener('click', () => toggleMoreMenu());
    moreBackdrop?.addEventListener('click', closeMoreMenu);
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            if (moreButton?.getAttribute('aria-expanded') === 'true') closeMoreMenu();
            else if (isMenuOpen()) setMenuOpen(false);
        }
    });
    document.getElementById('btnLogout')?.addEventListener('click', () => {
        window.location.href = appUrl('api/auth/logout.php');
    });
    document.getElementById('mobile-logout-btn')?.addEventListener('click', () => {
        window.location.href = appUrl('api/auth/logout.php');
    });
    document.getElementById('mobile-profile-btn')?.addEventListener('click', () => {
        closeMoreMenu();
        document.getElementById('profileTrigger')?.click();
    });
    let wasMobile = isMobile();
    window.addEventListener('resize', () => {
        const nowMobile = isMobile();
        if (nowMobile !== wasMobile) {
            wasMobile = nowMobile;
            setMenuOpen(!nowMobile);
        }
    });
}

function initBulkAttendance() {
    const form = document.querySelector('.teacher-attendance-form');
    const selectAll = document.getElementById('selectAllStudents');
    const status = document.getElementById('bulkAttendanceStatus');
    const saveButton = document.getElementById('saveSelectedAttendance');
    const selectedCount = document.getElementById('selectedStudentCount');
    const studentCheckboxes = [...(form?.querySelectorAll('.teacher-student-checkbox') ?? [])];
    if (!form || !selectAll || !status || !saveButton || !selectedCount || !studentCheckboxes.length) return;

    const updateSelection = () => {
        const available = studentCheckboxes.filter(checkbox => !checkbox.disabled);
        const selected = available.filter(checkbox => checkbox.checked);
        selectAll.checked = available.length > 0 && selected.length === available.length;
        selectAll.indeterminate = selected.length > 0 && selected.length < available.length;
        selectedCount.textContent = `${selected.length} siswa dipilih`;
        saveButton.disabled = available.length === 0 || selected.length === 0 || !status.value;
    };

    selectAll.addEventListener('change', () => {
        studentCheckboxes.forEach(checkbox => {
            if (!checkbox.disabled) checkbox.checked = selectAll.checked;
        });
        updateSelection();
    });
    studentCheckboxes.forEach(checkbox => checkbox.addEventListener('change', updateSelection));
    status.addEventListener('change', updateSelection);
    updateSelection();
}

function initReports() {
    initTableSorting(document.getElementById('exportTable'));
    const reportFilterForm = document.querySelector('.teacher-report-filters');
    reportFilterForm?.querySelectorAll('select[name="laporan_periode"], select[name="laporan_kelas"], select[name="laporan_status"]')
        .forEach(select => select.addEventListener('change', () => reportFilterForm.requestSubmit()));
    document.getElementById('btnCetakLaporan')?.addEventListener('click', () => window.print());
    document.getElementById('btnExportExcel')?.addEventListener('click', async event => {
        const button = event.currentTarget;
        const table = document.getElementById('exportTable');
        if (!table || button.disabled) return;
        button.disabled = true;
        try {
            const XLSX = await import('https://cdn.sheetjs.com/xlsx-0.20.3/package/xlsx.mjs');
            const headers = [...table.tHead.rows[0].cells].map(cell => cell.textContent.trim());
            const rows = [...table.tBodies[0].rows]
                .filter(row => row.cells.length === headers.length)
                .map(row => [...row.cells].map(cell => cell.textContent.trim()));
            const sheet = XLSX.utils.aoa_to_sheet([
                [document.getElementById('laporanHasilJudul')?.textContent.trim() || 'Rekap Kehadiran Siswa'],
                [document.getElementById('laporanHasilSubtitle')?.textContent.trim() || ''],
                [], headers, ...rows
            ]);
            sheet['!cols'] = headers.map(header => ({ wch: Math.max(header.length + 2, 14) }));
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, sheet, 'Rekap Kehadiran');
            XLSX.writeFile(workbook, 'Rekap_Kehadiran_Siswa.xlsx');
        } catch (error) {
            console.error('Ekspor laporan gagal:', error);
            window.alert('Ekspor Excel gagal. Periksa koneksi internet lalu coba lagi.');
        } finally {
            button.disabled = false;
        }
    });
}

function initAttendanceDateFilter() {
    const dateInput = document.querySelector('.teacher-filter-card input[name="attendance_date"]');
    dateInput?.addEventListener('change', () => dateInput.form?.requestSubmit());
}

document.addEventListener('DOMContentLoaded', () => {
    initResponsiveTables();
    initNavigation();
    initAttendanceDateFilter();
    initBulkAttendance();
    initNotifications();
    initProfile();
    initReports();
});