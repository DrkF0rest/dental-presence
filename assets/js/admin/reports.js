import { notify } from './notifications.js';
import { initTableSorting } from '../modules/table-sorting.js';

export function initReports() {
    initTableSorting(document.getElementById('exportTable'));
    const reportType = document.getElementById('laporanJenisSelect');
    const reportPeriod = document.getElementById('laporanPeriodeSelect');
    const reportClass = document.getElementById('laporanKelasSelect');
    const reportStatus = document.getElementById('laporanStatusSelect');
    const applyReportFilters = () => {
        if (!reportType || !reportPeriod || !reportClass || !reportStatus) return;

        const url = new URL(window.location.href);
        url.searchParams.set('laporan_jenis', reportType.value);
        url.searchParams.set('laporan_periode', reportPeriod.value);
        if (reportClass.value) url.searchParams.set('laporan_kelas', reportClass.value);
        else url.searchParams.delete('laporan_kelas');
        if (reportStatus.value) url.searchParams.set('laporan_status', reportStatus.value);
        else url.searchParams.delete('laporan_status');
        url.hash = 'view-laporan';
        window.location.assign(url);
    };

    reportType?.addEventListener('change', applyReportFilters);
    reportPeriod?.addEventListener('change', applyReportFilters);
    reportClass?.addEventListener('change', applyReportFilters);
    reportStatus?.addEventListener('change', applyReportFilters);

    const printReport = () => window.print();
    document.getElementById('btnExportPdf')?.addEventListener('click', printReport);
    document.getElementById('btnCetakLaporan')?.addEventListener('click', printReport);
    document.getElementById('btnExportExcel')?.addEventListener('click', async event => {
        const button = event.currentTarget;
        const table = document.getElementById('exportTable');
        if (!table || button.disabled) return;

        button.disabled = true;
        try {
            const XLSX = await import('https://cdn.sheetjs.com/xlsx-0.20.3/package/xlsx.mjs');
            const title = document.getElementById('laporanHasilJudul')?.textContent.trim() || 'Laporan Kehadiran';
            const subtitle = document.getElementById('laporanHasilSubtitle')?.textContent.trim() || '';
            const headers = [...table.tHead.rows[0].cells].map(cell => cell.textContent.trim());
            const rows = [...table.tBodies[0].rows]
                .filter(row => row.cells.length === headers.length)
                .map(row => [...row.cells].map(cell => cell.textContent.trim()));
            const sheet = XLSX.utils.aoa_to_sheet([[title], [subtitle], [], headers, ...rows]);
            sheet['!cols'] = headers.map(header => ({ wch: Math.max(header.length + 2, 14) }));
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, sheet, 'Laporan');
            XLSX.writeFile(workbook, 'Laporan_Kehadiran.xlsx');
            notify('Ekspor laporan berhasil', 'Laporan_Kehadiran.xlsx telah diunduh.', 'success');
        } catch (error) {
            console.error('Gagal mengekspor laporan ke XLSX:', error);
            notify('Ekspor laporan gagal', 'Periksa koneksi internet lalu coba lagi.', 'error');
        } finally {
            button.disabled = false;
        }
    });
}
