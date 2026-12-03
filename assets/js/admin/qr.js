import { appUrl } from '../shared/app-url.js';

export function initAttendanceQr() {
    const image = document.getElementById('attendanceQr');
    const regenerateButton = document.getElementById('btnRegenerateQr');
    const status = document.getElementById('attendanceQrStatus');
    if (!image || !regenerateButton || !status) return;
    let currentToken = '';

    document.getElementById('btnAttendancePrint')?.addEventListener('click', () => window.print());
    document.getElementById('btnAttendancePdf')?.addEventListener('click', () => window.print());

    image.addEventListener('load', () => {
        status.textContent = 'QR absensi siap digunakan.';
    });
    image.addEventListener('error', () => {
        status.textContent = 'QR absensi gagal dimuat. Coba muat ulang halaman.';
    });
    if (image.complete) {
        status.textContent = image.naturalWidth > 0
            ? 'QR absensi siap digunakan.'
            : 'QR absensi gagal dimuat. Coba muat ulang halaman.';
    }

    regenerateButton.addEventListener('click', async () => {
        regenerateButton.disabled = true;
        status.textContent = 'Membuat QR baru...';

        try {
            const response = await fetch(appUrl('api/attendance/token.php'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            const result = await response.json();
            if (!response.ok || !result.success || typeof result.token !== 'string') {
                throw new Error(result.message || 'QR tidak dapat diperbarui.');
            }

            currentToken = result.token;
            image.src = appUrl(`api/attendance/qr.php?refresh=${Date.now()}`);
            status.textContent = 'Token baru tersimpan. QR diperbarui untuk seluruh pengguna.';
        } catch (error) {
            status.textContent = error.message || 'QR tidak dapat diperbarui.';
        } finally {
            regenerateButton.disabled = false;
        }
    });

    const syncToken = async () => {
        if (document.visibilityState !== 'visible' || !document.getElementById('view-profile')?.classList.contains('active')) return;

        try {
            const response = await fetch(appUrl('api/attendance/token.php'), {
                headers: { Accept: 'application/json' }
            });
            const result = await response.json();
            if (!response.ok || !result.success || typeof result.token !== 'string') return;

            if (currentToken && currentToken !== result.token) {
                image.src = appUrl(`api/attendance/qr.php?refresh=${Date.now()}`);
                status.textContent = 'QR diperbarui dengan token terbaru.';
            }
            currentToken = result.token;
        } catch {
            return;
        }
    };

    syncToken();
    window.setInterval(syncToken, 10000);
}