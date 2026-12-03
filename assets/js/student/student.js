import { notify } from '../admin/notifications.js';
import { appUrl } from '../shared/app-url.js';
import { initResponsiveTables } from '../shared/responsive-tables.js';

const studentScanRoute = '#view-scan-qr';
const studentRouteStorageKey = 'student-dashboard-active-route';
const rememberStudentRoute = () => {
    try {
        sessionStorage.setItem(studentRouteStorageKey, studentScanRoute);
    } catch {}
};
const clearStudentRoute = () => {
    try {
        sessionStorage.removeItem(studentRouteStorageKey);
    } catch {}
};

try {
    if (window.location.hash === studentScanRoute) {
        rememberStudentRoute();
    } else if (window.location.hash) {
        clearStudentRoute();
    } else if (sessionStorage.getItem(studentRouteStorageKey) === studentScanRoute) {
        window.history.replaceState(null, '', `${window.location.pathname}${window.location.search}${studentScanRoute}`);
    }
} catch {}

document.addEventListener('DOMContentLoaded', () => {
    initResponsiveTables();
    const scannerPanel = document.getElementById('attendanceScanner');
    const scannerLayout = document.getElementById('attendanceScannerLayout');
    const completeCard = document.getElementById('attendanceCompleteCard');
    const completedTimes = document.getElementById('attendanceCompletedTimes');
    const scanView = document.getElementById('view-scan-qr');
    const scannerElement = document.getElementById('reader');
    const scanStatus = document.getElementById('attendanceScanStatus');
    const scanStatusText = document.getElementById('attendanceScanStatusText');
    const scanHeading = document.getElementById('attendanceScanHeading');
    const scanInstruction = document.getElementById('attendanceScanInstruction');
    let qrScanner = null;
    let scannerRunning = false;
    let scannerStarting = false;
    let scanPending = false;

    if (scannerPanel && scannerLayout && completeCard && scanView && scannerElement && scanStatus && scanStatusText && scanHeading && scanInstruction) {
        let stage = scannerPanel.dataset.stage;
        let requiresQrRemoval = stage === 'pulang';
        let noQrSince = 0;
        let checkoutAvailableAt = Date.now() + (Number(scannerPanel.dataset.checkoutCooldown) || 0) * 1000;
        let checkoutCooldownTimer = null;
        const stages = {
            masuk: ['Absen Masuk', 'Posisikan QR absensi di dalam bingkai kamera.'],
            pulang: ['Absen Pulang', 'Waktu masuk tercatat. Angkat QR sejenak, lalu pindai kembali saat pulang.'],
            selesai: ['Absensi Selesai', 'Waktu masuk dan pulang hari ini sudah tercatat.'],
            tercatat: ['Sudah Tercatat', 'Status kehadiran hari ini sudah ditetapkan oleh petugas.']
        };

        const renderStage = (message, statusState = '') => {
            const [title, description] = stages[stage] || stages.masuk;
            scanHeading.textContent = title;
            scanInstruction.textContent = description;
            scannerPanel.dataset.stage = stage;
            document.getElementById('attendanceEntryStep')?.classList.toggle('is-complete', stage !== 'masuk');
            document.getElementById('attendanceEntryStep')?.classList.toggle('is-current', stage === 'masuk');
            document.getElementById('attendanceExitStep')?.classList.toggle('is-current', stage === 'pulang');
            document.getElementById('attendanceExitStep')?.classList.toggle('is-complete', stage === 'selesai');
            if (message) setScanStatus(message, statusState);
        };

        const setScanStatus = (message, state = '') => {
            scanStatus.dataset.state = state;
            scanStatusText.textContent = message;
        };

        const startCheckoutCooldown = seconds => {
            checkoutAvailableAt = Date.now() + Math.max(0, seconds) * 1000;
            window.clearInterval(checkoutCooldownTimer);

            const updateCooldownStatus = () => {
                const remaining = Math.ceil((checkoutAvailableAt - Date.now()) / 1000);
                if (remaining <= 0) {
                    window.clearInterval(checkoutCooldownTimer);
                    checkoutCooldownTimer = null;
                    setScanStatus(requiresQrRemoval
                        ? 'Waktu tunggu selesai. Angkat QR dari kamera, lalu pindai kembali untuk absen pulang.'
                        : 'Siap memindai QR untuk absen pulang.');
                    return;
                }
                setScanStatus(`Scan pulang tersedia dalam ${remaining} detik.`, 'working');
            };

            updateCooldownStatus();
            if (seconds > 0) checkoutCooldownTimer = window.setInterval(updateCooldownStatus, 1000);
        };

        const stopScanner = async () => {
            if (!qrScanner || !scannerRunning) return;
            scannerRunning = false;
            try {
                await qrScanner.stop();
                qrScanner.clear();
                qrScanner = null;
            } catch {
                setScanStatus('Kamera tidak dapat dihentikan dengan normal.', 'error');
            }
        };

        const submitScannedToken = async token => {
            if (scanPending || requiresQrRemoval || (stage !== 'masuk' && stage !== 'pulang')) return;
            if (stage === 'pulang' && Date.now() < checkoutAvailableAt) {
                requiresQrRemoval = true;
                noQrSince = 0;
                return;
            }
            requiresQrRemoval = true;
            noQrSince = 0;
            scanPending = true;
            setScanStatus('QR terbaca. Menyimpan absensi...', 'working');
            try {
                const response = await fetch(appUrl('api/attendance/scan.php'), {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: new URLSearchParams({
                        token,
                        csrf_token: scannerPanel.dataset.csrfToken
                    })
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    if (response.status === 429 && Number.isFinite(Number(result.retryAfter))) {
                        startCheckoutCooldown(Number(result.retryAfter));
                    }
                    throw new Error(result.message || 'Absensi tidak dapat disimpan.');
                }

                if (result.action === 'masuk') {
                    stage = 'pulang';
                    scannerPanel.dataset.stage = stage;
                    notify(
                        result.terlambat ? 'Anda terlambat' : 'Absen masuk berhasil',
                        result.terlambat
                            ? 'Absen masuk berhasil, tetapi tercatat setelah pukul 06.30.'
                            : 'Absensi masuk berhasil dicatat.',
                        result.terlambat ? 'warning' : 'success'
                    );
                    const entryTime = document.getElementById('attendanceEntryTime');
                    const entryStatus = document.getElementById('attendanceEntryStatus');
                    if (entryTime) entryTime.textContent = result.waktuMasuk;
                    if (entryStatus) entryStatus.textContent = result.terlambat ? 'Terlambat' : 'Sudah dilakukan';
                    renderStage(result.message, 'success');
                    startCheckoutCooldown(Number(result.checkoutCooldownSeconds) || 60);
                } else {
                    stage = 'selesai';
                    notify('Absen keluar berhasil', 'Absensi keluar berhasil dicatat.', 'success');
                    const exitTime = document.getElementById('attendanceExitTime');
                    const exitStatus = document.getElementById('attendanceExitStatus');
                    if (exitTime) exitTime.textContent = result.waktuKeluar;
                    if (exitStatus) exitStatus.textContent = 'Sudah dilakukan';
                    const completedEntryTime = document.getElementById('completedEntryTime');
                    const completedExitTime = document.getElementById('completedExitTime');
                    if (completedEntryTime) completedEntryTime.textContent = result.waktuMasuk;
                    if (completedExitTime) completedExitTime.textContent = result.waktuKeluar;
                    await stopScanner();
                    scannerLayout.hidden = true;
                    completeCard.hidden = false;
                    completeCard.dataset.state = 'selesai';
                    if (completedTimes) completedTimes.hidden = false;
                    document.getElementById('attendanceCompleteEyebrow').textContent = 'Presensi tercatat';
                    document.getElementById('attendanceCompleteHeading').textContent = 'Absensi Hari Ini Selesai';
                    document.getElementById('attendanceCompleteMessage').textContent = 'Waktu masuk dan pulang hari ini sudah tercatat.';
                    renderStage(result.message, 'success');
                }
            } catch (error) {
                setScanStatus(error.message || 'Absensi gagal disimpan. Coba pindai kembali.', 'error');
            } finally {
                requiresQrRemoval = true;
                noQrSince = 0;
                scanPending = false;
            }
        };

        const startScanner = async () => {
            if (scannerRunning || scannerStarting || !scanView.classList.contains('active') || (stage !== 'masuk' && stage !== 'pulang')) return;
            if (typeof Html5Qrcode === 'undefined') {
                setScanStatus('Fitur kamera tidak dapat dimuat. Periksa koneksi internet.', 'error');
                return;
            }
            scannerStarting = true;
            qrScanner = new Html5Qrcode('reader');
            setScanStatus('Meminta akses kamera...', 'working');
            try {
                await qrScanner.start(
                    { facingMode: 'environment' },
                    {
                        fps: 10,
                        qrbox: (viewfinderWidth, viewfinderHeight) => {
                            const size = Math.floor(Math.min(viewfinderWidth, viewfinderHeight) * 0.9);
                            return { width: size, height: size };
                        }
                    },
                    decodedText => {
                        if (requiresQrRemoval) {
                            noQrSince = 0;
                            return;
                        }
                        submitScannedToken(decodedText);
                    },
                    () => {
                        if (!requiresQrRemoval) return;
                        if (!noQrSince) noQrSince = Date.now();
                        if (Date.now() - noQrSince >= 900) {
                            requiresQrRemoval = false;
                            noQrSince = 0;
                            if (stage === 'pulang') setScanStatus('Siap memindai QR untuk absen pulang.');
                        }
                    }
                );
                scannerRunning = true;
                if (document.hidden || !scanView.classList.contains('active')) {
                    await stopScanner();
                    return;
                }
                setScanStatus('Kamera aktif. Arahkan QR ke dalam bingkai.', 'ready');
            } catch (error) {
                qrScanner = null;
                setScanStatus(error?.message || 'Kamera tidak dapat dibuka. Izinkan akses kamera dan gunakan koneksi HTTPS.', 'error');
            } finally {
                scannerStarting = false;
            }
        };

        document.getElementById('btnBukaScanner')?.addEventListener('click', () => {
            document.querySelector('a[href="#view-scan-qr"]')?.click();
        });
        document.querySelectorAll('.sidebar-menu a[href^="#"], .mobile-bottom-nav a[href^="#"]').forEach(link => {
            link.addEventListener('click', () => {
                if (link.hash === '#view-scan-qr') {
                    rememberStudentRoute();
                    window.setTimeout(startScanner, 0);
                } else {
                    clearStudentRoute();
                    stopScanner();
                }
            });
        });
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                stopScanner();
            } else {
                startScanner();
            }
        });
        window.addEventListener('pageshow', startScanner);
        renderStage(stage === 'selesai'
            ? 'Absensi masuk dan pulang hari ini sudah lengkap.'
            : stage === 'tercatat'
                ? 'Silakan hubungi petugas jika status absensi perlu diperiksa.'
                : 'Menghubungkan kamera...');
        if (stage === 'pulang' && Number(scannerPanel.dataset.checkoutCooldown) > 0) {
            startCheckoutCooldown(Number(scannerPanel.dataset.checkoutCooldown));
        }
        if (scanView.classList.contains('active')) window.setTimeout(startScanner, 0);
    }

    // Setup Donut Chart
    const canvas = document.getElementById('attendanceDonutChart');
    if (canvas && typeof Chart !== 'undefined') {
        const hadir = parseInt(canvas.getAttribute('data-hadir'), 10) || 0;
        const sakit = parseInt(canvas.getAttribute('data-sakit'), 10) || 0;
        const izin = parseInt(canvas.getAttribute('data-izin'), 10) || 0;
        const alpa = parseInt(canvas.getAttribute('data-alpa'), 10) || 0;
        const sisaSemester = parseInt(canvas.getAttribute('data-sisa-semester'), 10) || 0;
        const totalHariSemester = parseInt(canvas.getAttribute('data-total-hari-semester'), 10) || 0;
        const persentase = parseInt(canvas.getAttribute('data-persentase'), 10) || 0;

        const isEmpty = totalHariSemester === 0;

        const dataValues = isEmpty ? [1] : [hadir, sakit, izin, alpa, sisaSemester];
        const bgColors = isEmpty
            ? ['#e2e8f0']
            : ['#22c55e', '#3b82f6', '#f59e0b', '#ef4444', '#e2e8f0'];

        // Animated percent counter in center text
        const percentEl = document.querySelector('.chart-center-text .percent-val');
        const targetPct = persentase;

        if (percentEl) {
            let current = 0;
            const duration = 1000;
            const steps = 50;
            const stepVal = targetPct / steps;
            const interval = duration / steps;
            const timer = setInterval(() => {
                current += stepVal;
                if (current >= targetPct) {
                    current = targetPct;
                    clearInterval(timer);
                }
                percentEl.textContent = Math.round(current) + '%';
            }, interval);
        }

        new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: ['Hadir', 'Sakit', 'Izin', 'Tanpa Keterangan', 'Sisa Hari Semester'],
                datasets: [{
                    data: dataValues,
                    backgroundColor: bgColors,
                    borderWidth: 0,
                    hoverOffset: 6
                }]
            },
            options: {
                cutout: '75%',
                responsive: true,
                maintainAspectRatio: false,
                animation: {
                    animateRotate: true,
                    animateScale: false,
                    duration: 1000,
                    easing: 'easeInOutQuart'
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                if (isEmpty) return 'Belum ada data';
                                const val = context.raw;
                                const pct = totalHariSemester > 0 ? Math.round((val / totalHariSemester) * 100) : 0;
                                return ` ${context.label}: ${val} hari (${pct}%)`;
                            }
                        }
                    }
                }
            }
        });
    }

    // "Lihat semua" button — navigate to jadwal view properly
    const btnLihatSemua = document.getElementById('btnLihatSemua');
    if (btnLihatSemua) {
        btnLihatSemua.addEventListener('click', (e) => {
            e.preventDefault();
            const jadwalLink = document.querySelector('a[href="#view-jadwal"]');
            if (jadwalLink) jadwalLink.click();
        });
    }

    // Setup Print Button for Schedule
    const btnPrintJadwal = document.getElementById('btnPrintJadwal');
    if (btnPrintJadwal) {
        btnPrintJadwal.addEventListener('click', () => {
            window.print();
        });
    }
});
