export function initAttendance() {
    const date = document.getElementById('absSiswaDateInput');
    const search = document.getElementById('absSiswaSearchInput');
    const kelas = document.getElementById('absSiswaFilterKelas');
    const status = document.getElementById('absSiswaFilterStatus');
    const body = document.getElementById('tbody-absensi-siswa');
    const emptyState = body?.querySelector('[data-empty-state]');
    const rows = [...(body?.querySelectorAll('tr:not([data-empty-state])') ?? [])];
    if (!date || !search || !kelas || !status || !body) return;

    const updateQuery = (reload = false) => {
        const url = new URL(window.location.href);
        url.searchParams.set('attendance_date', date.value);
        const query = search.value.trim();
        const selectedClass = kelas.value === 'Semua Kelas' ? '' : kelas.value;
        if (query) url.searchParams.set('attendance_search', query);
        else url.searchParams.delete('attendance_search');
        if (selectedClass) url.searchParams.set('attendance_kelas', selectedClass);
        else url.searchParams.delete('attendance_kelas');
        if (status.value) url.searchParams.set('attendance_status', status.value);
        else url.searchParams.delete('attendance_status');
        if (reload) url.hash = 'view-abs-siswa';
        if (reload) window.location.assign(url);
        else window.history.replaceState(null, '', url);
    };

    const filterRows = () => {
        const query = search.value.trim().toLocaleLowerCase('id-ID');
        const selectedClass = kelas.value === 'Semua Kelas' ? '' : kelas.value;
        const selectedStatus = status.value.toLowerCase();
        let visibleCount = 0;

        rows.forEach(row => {
            const matchesSearch = (row.dataset.search ?? '').includes(query);
            const matchesClass = !selectedClass || row.dataset.classId === selectedClass;
            const matchesStatus = !selectedStatus || row.dataset.status === selectedStatus;
            const visible = matchesSearch && matchesClass && matchesStatus;
            row.hidden = !visible;
            if (visible) visibleCount++;
        });

        if (emptyState) emptyState.hidden = visibleCount > 0;
        updateQuery();
    };

    search.addEventListener('input', filterRows);
    kelas.addEventListener('change', filterRows);
    status.addEventListener('change', filterRows);
    date.addEventListener('change', () => updateQuery(true));
    filterRows();
}
