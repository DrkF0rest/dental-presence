import { appUrl } from '../shared/app-url.js';

const endpoint = appUrl('api/user/admin/management.php');
import { notify, requestConfirmation } from './notifications.js';

const settings = {
    mapel: {
        id: 'id_mapel',
        fields: [
            { key: 'kode_mapel', label: 'Kode Mata Pelajaran', required: true, maxLength: 50 },
            { key: 'nama_mapel', label: 'Nama Mata Pelajaran', required: true, maxLength: 255 },
            { key: 'status', label: 'Status', type: 'select', required: true, options: ['Aktif', 'Nonaktif'] }
        ],
        columns: ['kode_mapel', 'nama_mapel', 'status']
    },
    mengajar: {
        id: 'id_mengajar',
        fields: [
            { key: 'id_mapel', label: 'Mata Pelajaran', type: 'mapel', required: true },
            { key: 'id_user', label: 'Guru Pengampu', type: 'teachers', required: true },
            { key: 'id_kelas', label: 'Kelas', type: 'classes', required: true },
            { key: 'status', label: 'Status', type: 'select', required: true, options: ['Aktif', 'Nonaktif'] }
        ],
        columns: ['nama_mapel', 'nama_guru', 'kode_kelas', 'status']
    },
    user: {
        id: 'id_user',
        fields: [
            { key: 'nama', label: 'Nama', required: true, maxLength: 255 },
            { key: 'jabatan', label: 'Jabatan', required: true, maxLength: 150 },
            { key: 'role', label: 'Peran', type: 'select', required: true, options: ['Admin', 'Staff', 'Guru'] },
            { key: 'status', label: 'Status', type: 'select', required: true, options: ['Aktif', 'Nonaktif'] }
        ],
        columns: ['username_id', 'nama', 'jabatan', 'role', 'status']
    },
    siswa: {
        id: 'id_siswa',
        fields: [
            { key: 'nosis', label: 'Nomor Siswa', required: true, maxLength: 30 },
            { key: 'nama', label: 'Nama', required: true, maxLength: 255 },
            { key: 'gender', label: 'Jenis Kelamin', type: 'select', required: true, options: ['Laki-Laki', 'Perempuan'] },
            { key: 'id_kelas', label: 'Kode Kelas', type: 'classes', required: true },
            { key: 'status', label: 'Status', type: 'select', required: true, options: ['Aktif', 'Nonaktif'] }
        ],
        columns: ['nosis', 'nama', 'gender', 'kode_kelas', 'status']
    },
    kelas: {
        id: 'id_kelas',
        fields: [
            { key: 'kode_kelas', label: 'Kode Kelas', type: 'select', required: true, options: ['XA', 'XB', 'XIA', 'XIB', 'XII'] },
            { key: 'id_user', label: 'Penanggung Jawab', type: 'users', required: true },
            { key: 'status', label: 'Status', type: 'select', required: true, options: ['Aktif', 'Nonaktif'] }
        ],
        columns: ['kode_kelas', 'nama_user', 'status']
    },
    jadwal: {
        id: 'id_jadwal',
        fields: [
            { key: 'id_mapel', label: 'Mata Pelajaran', type: 'mapel', required: true },
            { key: 'id_user', label: 'Guru Pengampu', type: 'teachers', required: true },
            { key: 'id_kelas', label: 'Kelas', type: 'classes', required: true },
            { key: 'hari', label: 'Hari', type: 'select', required: true, options: ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'] },
            { key: 'durasi', label: 'Durasi (menit)', type: 'number', required: true, min: 1, max: 600, step: 5 }
        ],
        columns: ['hari', 'nama_mapel', 'nama_guru', 'kode_kelas', 'durasi']
    }
};

const data = { mapel: [], mengajar: [], user: [], siswa: [], kelas: [], jadwal: [], classes: [], users: [], teachingAssignments: [] };
const formTriggers = new Map();
const sortStates = new Map();
let pendingStudentImport = [];
const statusEntities = ['mapel', 'mengajar', 'user', 'siswa', 'kelas'];
const statusEntityLabels = {
    mapel: 'mata pelajaran',
    mengajar: 'pengampu',
    user: 'pengguna',
    siswa: 'siswa',
    kelas: 'kelas'
};
const selectedRecordIds = new Map(statusEntities.map(entity => [entity, new Set()]));

function entityLabel(entity) {
    return { mapel: 'Mata Pelajaran', mengajar: 'Pengampu', user: 'Pengguna', siswa: 'Siswa', kelas: 'Kelas', jadwal: 'Jadwal' }[entity] ?? entity;
}

function roleLabel(role) {
    return role === 'Staff' ? 'Staf' : role;
}

function makeOption(value, label, selectedValue) {
    const option = document.createElement('option');
    option.value = value;
    option.textContent = label;
    option.selected = String(value) === String(selectedValue ?? '');
    return option;
}

function createField(entity, field, record) {
    const wrapper = document.createElement('div');
    wrapper.className = 'settings-field';
    const label = document.createElement('label');
    const controlId = `settings-${entity}-${field.key}`;
    label.htmlFor = controlId;
    label.textContent = field.label;
    wrapper.append(label);

    let control;
    if (field.type === 'select' || field.type === 'classes' || field.type === 'users' || field.type === 'teachers' || field.type === 'mapel' || field.type === 'teaching') {
        control = document.createElement('select');
        control.append(makeOption('', `Pilih ${field.label.toLocaleLowerCase('id-ID')}`, ''));
        let options = field.options ?? [];
        if (field.type === 'classes') {
            options = data.classes.map(item => ({ value: item.id_kelas, label: `${item.kode_kelas} - ${item.nama_user}${item.status === 'Nonaktif' ? ' (Nonaktif)' : ''}` }));
        } else if (field.type === 'users') {
            options = data.users.map(item => ({ value: item.id_user, label: `${item.nama} (${roleLabel(item.role)})${item.status === 'Nonaktif' ? ' - Nonaktif' : ''}` }));
        } else if (field.type === 'teachers') {
            options = data.users.filter(item => item.role === 'Guru').map(item => ({ value: item.id_user, label: `${item.nama}${item.status === 'Nonaktif' ? ' (Nonaktif)' : ''}` }));
        } else if (field.type === 'mapel') {
            options = data.mapel.map(item => ({ value: item.id_mapel, label: `${item.kode_mapel} - ${item.nama_mapel}${item.status === 'Nonaktif' ? ' (Nonaktif)' : ''}` }));
        } else if (field.type === 'teaching') {
            options = data.teachingAssignments.map(item => ({
                value: item.id_mengajar,
                label: `${item.nama_mapel} - ${item.nama_guru} - ${item.kode_kelas}${item.status === 'Nonaktif' ? ' (Nonaktif)' : ''}`
            }));
        }
        options.forEach(option => {
            if (typeof option === 'string') control.append(makeOption(option, field.key === 'role' ? roleLabel(option) : option, record?.[field.key]));
            else control.append(makeOption(option.value, option.label, record?.[field.key]));
        });
    } else {
        control = document.createElement('input');
        control.type = field.type ?? 'text';
        if (field.maxLength) control.maxLength = field.maxLength;
        if (field.minLength) control.minLength = field.minLength;
        if (field.min !== undefined) control.min = field.min;
        if (field.max !== undefined) control.max = field.max;
        if (field.step !== undefined) control.step = field.step;
        if (field.type === 'password') {
            control.autocomplete = 'new-password';
            control.required = !record;
            control.placeholder = record ? 'Kosongkan jika tidak diganti' : 'Minimal 8 karakter';
        } else {
            control.value = record?.[field.key] ?? '';
            control.required = Boolean(field.required);
        }
    }
    control.id = controlId;
    control.name = field.key;
    if (field.type === 'select' || field.type === 'classes' || field.type === 'users' || field.type === 'teachers' || field.type === 'mapel' || field.type === 'teaching') control.required = Boolean(field.required);
    wrapper.append(control);
    if (field.help) {
        const help = document.createElement('small');
        help.textContent = field.help;
        wrapper.append(help);
    }
    return wrapper;
}

function showForm(entity, record = null) {
    const panel = document.getElementById(`settings-form-modal-${entity}`);
    const form = document.getElementById(`settings-form-${entity}`);
    const title = document.getElementById(`settings-form-title-${entity}`);
    const fields = document.getElementById(`settings-fields-${entity}`);
    const message = document.getElementById(`settings-message-${entity}`);
    const modeTabs = document.getElementById('settings-input-modes-siswa');
    formTriggers.set(entity, document.activeElement);
    fields.replaceChildren();
    form.reset();
    if (entity === 'siswa') clearStudentImportState();
    if (modeTabs) modeTabs.hidden = entity !== 'siswa' || Boolean(record);
    if (entity === 'siswa') setStudentInputMode('manual');
    form.dataset.recordId = record ? String(record[settings[entity].id]) : '';
    title.textContent = `${record ? 'Ubah' : 'Tambah'} ${entityLabel(entity)}`;
    message.textContent = '';
    message.classList.remove('is-error');
    settings[entity].fields.forEach(field => fields.append(createField(entity, field, record)));
    panel.classList.add('show');
    panel.setAttribute('aria-hidden', 'false');
    document.body.classList.add('profile-modal-open');
    fields.querySelector('input, select')?.focus();
}

function closeForm(entity) {
    const panel = document.getElementById(`settings-form-modal-${entity}`);
    panel.classList.remove('show');
    panel.setAttribute('aria-hidden', 'true');
    document.getElementById(`settings-form-${entity}`).reset();
    if (entity === 'siswa') clearStudentImportState();
    if (!document.querySelector('.modal-overlay.show')) document.body.classList.remove('profile-modal-open');
    const trigger = formTriggers.get(entity);
    const fallback = document.getElementById(`settings-create-${entity}`);
    (trigger?.isConnected ? trigger : fallback)?.focus();
}

function renderTable(entity, searchValue = '') {
    const body = document.getElementById(`settings-table-body-${entity}`);
    const config = settings[entity];
    const query = searchValue.trim().toLocaleLowerCase('id-ID');
    const selectedClass = entity === 'jadwal' ? document.getElementById('settings-filter-jadwal-kelas').value : '';
    const selectedDay = entity === 'jadwal' ? document.getElementById('settings-filter-jadwal-hari').value : '';
    const rows = data[entity].filter(record => config.columns
        .map(key => record[key] ?? '')
        .join(' ')
        .toLocaleLowerCase('id-ID')
        .includes(query)
        && (!selectedClass || record.kode_kelas === selectedClass)
        && (!selectedDay || record.hari === selectedDay));
    const sort = sortStates.get(entity);
    if (sort) {
        rows.sort((left, right) => {
            const comparison = String(left[sort.key] ?? '').localeCompare(String(right[sort.key] ?? ''), 'id', { numeric: true, sensitivity: 'base' });
            return sort.direction === 'ascending' ? comparison : -comparison;
        });
    }
    body.replaceChildren();

    if (!rows.length) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = config.columns.length + 1 + (statusEntities.includes(entity) ? 1 : 0);
        cell.className = 'settings-table-state';
        cell.textContent = data[entity].length ? 'Tidak ada data yang cocok dengan pencarian.' : 'Belum ada data.';
        row.append(cell);
        body.append(row);
        if (statusEntities.includes(entity)) updateBulkSelection(entity);
        return;
    }

    rows.forEach(record => {
        const row = document.createElement('tr');
        if (statusEntities.includes(entity)) {
            const selectedIds = selectedRecordIds.get(entity);
            const idKey = settings[entity].id;
            const selectionCell = document.createElement('td');
            selectionCell.className = 'settings-selection-column';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = `settings-${entity}-checkbox`;
            checkbox.value = String(record[idKey]);
            checkbox.checked = selectedIds.has(checkbox.value);
            checkbox.disabled = entity === 'user' && checkbox.value === document.getElementById('app-layout').dataset.userId;
            checkbox.setAttribute('aria-label', `Pilih ${record.nama}`);
            checkbox.title = checkbox.disabled ? 'Akun yang sedang digunakan tidak dapat dinonaktifkan atau dihapus.' : '';
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) selectedIds.add(checkbox.value);
                else selectedIds.delete(checkbox.value);
                updateBulkSelection(entity);
            });
            selectionCell.append(checkbox);
            row.append(selectionCell);
        }
        config.columns.forEach(key => {
            const cell = document.createElement('td');
            cell.textContent = key === 'role' ? roleLabel(record[key]) : (record[key] ?? '-');
            row.append(cell);
        });
        const actions = document.createElement('td');
        actions.className = 'settings-row-actions';
        const edit = document.createElement('button');
        edit.type = 'button';
        edit.className = 'btn btn-outline settings-edit-button';
        edit.textContent = 'Ubah';
        edit.addEventListener('click', () => showForm(entity, record));
        if (entity === 'user' || entity === 'siswa') {
            const resetPassword = document.createElement('button');
            resetPassword.type = 'button';
            resetPassword.className = 'btn btn-outline settings-edit-button';
            resetPassword.textContent = 'Atur Ulang Kata Sandi';
            resetPassword.addEventListener('click', () => resetUserPassword(entity, record));
            actions.append(resetPassword);
        }
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn settings-delete-button';
        remove.textContent = 'Hapus';
        remove.addEventListener('click', () => deleteRecord(entity, record));
        actions.append(edit, remove);
        row.append(actions);
        body.append(row);
    });
    if (statusEntities.includes(entity)) updateBulkSelection(entity);
}

function bindTableSorting(entity) {
    const table = document.getElementById(`settings-table-body-${entity}`).closest('table');
    const headers = [...table.querySelectorAll('[data-settings-sort-index]')];
    headers.forEach(header => {
        const sort = () => {
            const key = settings[entity].columns[Number(header.dataset.settingsSortIndex)];
            const previous = sortStates.get(entity);
            const direction = previous?.key === key && previous.direction === 'ascending' ? 'descending' : 'ascending';
            sortStates.set(entity, { key, direction });
            headers.forEach(item => item.setAttribute('aria-sort', 'none'));
            header.setAttribute('aria-sort', direction);
            renderTable(entity, document.getElementById(`settings-search-${entity}`).value);
        };
        header.title = `Urutkan berdasarkan ${header.textContent.trim()}`;
        header.addEventListener('click', sort);
        header.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                sort();
            }
        });
    });
}

async function requestApi(options = {}) {
    const csrfToken = document.getElementById('app-layout')?.dataset.csrfToken ?? '';
    const response = await fetch(endpoint, {
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...(options.method === 'POST' ? { 'X-CSRF-Token': csrfToken } : {})
        },
        ...options
    });
    const result = await response.json();
    if (!response.ok || !result.success) throw new Error(result.message || 'Permintaan gagal.');
    return result;
}

function updateBulkSelection(entity) {
    const selectedIds = selectedRecordIds.get(entity);
    const label = statusEntityLabels[entity];
    const visibleCheckboxes = [...document.querySelectorAll(`#settings-table-body-${entity} .settings-${entity}-checkbox`)];
    const availableCheckboxes = visibleCheckboxes.filter(checkbox => !checkbox.disabled);
    const selectedVisibleCount = availableCheckboxes.filter(checkbox => checkbox.checked).length;
    const selectedCount = document.getElementById(`settings-selected-count-${entity}`);
    const selectAll = document.getElementById(`settings-select-all-${entity}`);
    const disableButton = document.getElementById(`settings-bulk-disable-${entity}`);
    const deleteButton = entity === 'user' ? document.getElementById('settings-bulk-delete-user') : null;
    if (!selectedCount || !selectAll || !disableButton || (entity === 'user' && !deleteButton)) return;

    const idKey = settings[entity].id;
    const selectedRecords = data[entity].filter(record => selectedIds.has(String(record[idKey])));
    const activateRecords = selectedRecords.length > 0 && selectedRecords.every(record => record.status === 'Nonaktif');
    disableButton.textContent = activateRecords ? 'Aktifkan' : 'Nonaktifkan';
    disableButton.dataset.action = activateRecords ? 'bulk_enable' : 'bulk_disable';
    disableButton.classList.toggle('settings-bulk-enable', activateRecords);
    selectedCount.textContent = `${selectedIds.size} ${label} dipilih`;
    selectAll.checked = availableCheckboxes.length > 0 && selectedVisibleCount === availableCheckboxes.length;
    selectAll.indeterminate = selectedVisibleCount > 0 && selectedVisibleCount < availableCheckboxes.length;
    disableButton.disabled = selectedIds.size === 0;
    if (deleteButton) deleteButton.disabled = selectedIds.size === 0;
}

async function runBulkAction(entity, action) {
    const selectedIds = selectedRecordIds.get(entity);
    const label = statusEntityLabels[entity];
    const ids = [...selectedIds];
    if (!ids.length) return;
    const deleting = action === 'bulk_delete';
    const activating = action === 'bulk_enable';
    const actionLabel = deleting ? 'dihapus' : activating ? 'diaktifkan' : 'dinonaktifkan';
    const isAccount = entity === 'user' || entity === 'siswa';
    const consequence = deleting
        ? '. Data yang masih terhubung mungkin tidak dapat dihapus.'
        : isAccount
            ? activating ? ' dan dapat login kembali.' : ' dan tidak dapat login.'
            : '.';
    const confirmed = await requestConfirmation(
        deleting ? `Konfirmasi hapus ${label}` : activating ? `Konfirmasi aktifkan ${label}` : `Konfirmasi nonaktifkan ${label}`,
        `${ids.length} ${label} akan ${actionLabel}${consequence}`,
        deleting ? 'Hapus' : activating ? 'Aktifkan' : 'Nonaktifkan'
    );
    if (!confirmed) return;

    try {
        const result = await requestApi({ method: 'POST', body: JSON.stringify({ action, type: entity, ids }) });
        selectedIds.clear();
        await loadData();
        notify(`Aksi ${label} berhasil`, result.message, 'success');
    } catch (error) {
        notify(`Aksi ${label} gagal`, error.message, 'error');
    }
}

async function resetUserPassword(entity, record) {
    const id = record[settings[entity].id];
    const loginId = entity === 'user' ? record.username_id : record.nosis;
    const role = entity === 'user' ? record.role : 'Siswa';
    const confirmed = await requestConfirmation(
        'Atur ulang kata sandi pengguna',
        `Kata sandi ${loginId} (${record.nama}) akan dikembalikan ke kata sandi bawaan peran ${role}.`,
        'Atur Ulang Kata Sandi'
    );
    if (!confirmed) return;
    try {
        const result = await requestApi({
            method: 'POST',
            body: JSON.stringify({ action: 'reset_password', type: entity, id })
        });
        notify('Kata sandi berhasil diatur ulang', result.message, 'success');
    } catch (error) {
        notify('Kata sandi gagal diatur ulang', error.message, 'error');
    }
}

async function loadData() {
    const result = await requestApi();
    Object.assign(data, result.data);
    statusEntities.forEach(entity => {
        const idKey = settings[entity].id;
        const existingIds = new Set(data[entity].map(record => String(record[idKey])));
        const selectedIds = selectedRecordIds.get(entity);
        selectedIds.forEach(id => {
            if (!existingIds.has(id)) selectedIds.delete(id);
        });
    });
    syncPromotionControl();
    const classFilter = document.getElementById('settings-filter-jadwal-kelas');
    if (classFilter) {
        const selectedClass = classFilter.value;
        const classCodes = [...new Set(data.classes.map(item => item.kode_kelas))].sort((left, right) => left.localeCompare(right, 'id'));
        classFilter.replaceChildren(makeOption('', 'Semua kelas', selectedClass));
        classCodes.forEach(code => classFilter.append(makeOption(code, code, selectedClass)));
    }
    Object.keys(settings).forEach(entity => {
        renderTable(entity, document.getElementById(`settings-search-${entity}`).value);
    });
}

function syncPromotionControl() {
    const promoteAllButton = document.getElementById('settings-promote-all-siswa');
    if (promoteAllButton) {
        const activeClassIds = new Set(data.classes.filter(item => item.status === 'Aktif').map(item => String(item.id_kelas)));
        promoteAllButton.disabled = !data.siswa.some(student => activeClassIds.has(String(student.id_kelas)));
    }
}

async function promoteAllStudents(button) {
    const activeClassIds = new Set(data.classes.filter(item => item.status === 'Aktif').map(item => String(item.id_kelas)));
    const studentCount = data.siswa.filter(student => activeClassIds.has(String(student.id_kelas))).length;
    if (studentCount === 0) return;
    const confirmed = await requestConfirmation(
        'Konfirmasi kenaikan semua siswa',
        `Proses kenaikan kelas untuk ${studentCount} siswa di semua kelas aktif? Seluruh riwayat absensi siswa akan dihapus, dan data siswa kelas XII juga akan dihapus permanen.`,
        'Naikkan kelas'
    );
    if (!confirmed) return;

    button.disabled = true;
    try {
        const result = await requestApi({
            method: 'POST',
            body: JSON.stringify({ action: 'promote_all', type: 'siswa' })
        });
        await loadData();
        notify('Kenaikan semua kelas berhasil', result.message, 'success');
    } catch (error) {
        notify('Kenaikan semua kelas gagal diproses', error.message, 'error');
        button.disabled = false;
    }
}

async function downloadStudentTemplate(button) {
    button.disabled = true;
    try {
        const XLSX = await import('https://cdn.sheetjs.com/xlsx-0.20.3/package/xlsx.mjs');
        const workbook = XLSX.utils.book_new();
        const headers = [['Nomor Siswa', 'Nama Siswa', 'Jenis Kelamin', 'Kode Kelas', 'Status Siswa']];
        const inputSheet = XLSX.utils.aoa_to_sheet(headers);
        inputSheet['!cols'] = [{ wch: 18 }, { wch: 32 }, { wch: 20 }, { wch: 18 }, { wch: 18 }];
        inputSheet['!ref'] = XLSX.utils.encode_range({ s: { r: 0, c: 0 }, e: { r: 100, c: headers[0].length - 1 } });
        inputSheet['!autofilter'] = { ref: inputSheet['!ref'] };
        XLSX.utils.book_append_sheet(workbook, inputSheet, 'Input Siswa');

        const instructions = XLSX.utils.aoa_to_sheet([
            ['Petunjuk Template Input Siswa'],
            ['Isi satu baris untuk setiap siswa. Jangan ubah judul kolom pada sheet Input Siswa.'],
            ['Nomor Siswa harus unik. Format kolom sebagai Teks jika menggunakan angka nol di depan.'],
            ['Jenis Kelamin: Laki-Laki atau Perempuan.'],
            ['Kode Kelas: salin kode dari sheet Pilihan Kelas. Jika kode muncul lebih dari sekali, gunakan form manual.'],
            ['Status Siswa: Aktif atau Nonaktif.'],
            ['Kata sandi siswa baru otomatis menggunakan kata sandi bawaan.'],
            ['Setelah diisi, pilih Unggah Excel pada modal Tambah Siswa.']
        ]);
        instructions['!cols'] = [{ wch: 100 }];
        XLSX.utils.book_append_sheet(workbook, instructions, 'Petunjuk');

        const classRows = [
            ['Kode Kelas', 'Penanggung Jawab', 'Status'],
            ...data.classes.map(item => [item.kode_kelas, item.nama_user, item.status])
        ];
        const classReference = XLSX.utils.aoa_to_sheet(classRows);
        classReference['!cols'] = [{ wch: 18 }, { wch: 36 }, { wch: 18 }];
        classReference['!autofilter'] = { ref: classReference['!ref'] };
        XLSX.utils.book_append_sheet(workbook, classReference, 'Pilihan Kelas');
        XLSX.writeFile(workbook, 'Template_Input_Siswa.xlsx');
        notify('Template siswa diunduh', 'Template_Input_Siswa.xlsx siap diisi.', 'success');
    } catch (error) {
        console.error('Gagal membuat template siswa:', error);
        notify('Template siswa gagal dibuat', 'Periksa koneksi internet, lalu coba lagi.', 'error');
    } finally {
        button.disabled = false;
    }
}

function setStudentInputMode(mode) {
    const form = document.getElementById('settings-form-siswa');
    const importPanel = document.getElementById('settings-import-panel-siswa');
    if (!form || !importPanel) return;
    form.hidden = mode !== 'manual';
    importPanel.hidden = mode !== 'file';
    document.querySelectorAll('#settings-input-modes-siswa [data-settings-input-mode]').forEach(button => {
        const active = button.dataset.settingsInputMode === mode;
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-pressed', String(active));
    });
}

function clearStudentImportState() {
    pendingStudentImport = [];
    const file = document.getElementById('settings-file-siswa');
    const message = document.getElementById('settings-import-message-siswa');
    const preview = document.getElementById('settings-import-preview-siswa');
    const button = document.getElementById('settings-import-button-siswa');
    if (!file || !message || !preview || !button) return;
    file.value = '';
    message.textContent = 'Pilih file template siswa yang sudah diisi.';
    message.classList.remove('is-error');
    preview.replaceChildren();
    preview.hidden = true;
    button.textContent = 'Impor Data Siswa';
    button.disabled = true;
}

async function readStudentImportRows(file) {
    if (file.size > 5 * 1024 * 1024) throw new Error('Ukuran file maksimal 5 MB.');
    const XLSX = await import('https://cdn.sheetjs.com/xlsx-0.20.3/package/xlsx.mjs');
    const workbook = XLSX.read(await file.arrayBuffer(), { type: 'array' });
    const sheet = workbook.Sheets['Input Siswa'];
    if (!sheet) throw new Error('Sheet Input Siswa tidak ditemukan. Unduh template siswa resmi.');
    const matrix = XLSX.utils.sheet_to_json(sheet, { header: 1, defval: '', raw: false, blankrows: false });
    const columns = [
        ['Nomor Siswa', 'nosis'],
        ['Nama Siswa', 'nama'],
        ['Jenis Kelamin', 'gender'],
        ['Kode Kelas', 'kode_kelas'],
        ['Status Siswa', 'status']
    ];
    const header = (matrix[0] ?? []).map(value => String(value).trim());
    const positions = new Map(columns.map(([label, key]) => [key, header.indexOf(label)]));
    const missing = columns.filter(([label, key]) => positions.get(key) < 0).map(([label]) => label);
    if (missing.length) throw new Error(`Kolom tidak cocok: ${missing.join(', ')}. Gunakan template siswa resmi.`);

    const rows = matrix.slice(1)
        .map((cells, index) => ({ cells, rowNumber: index + 2 }))
        .filter(({ cells }) => cells.some(value => String(value).trim() !== ''))
        .map(({ cells, rowNumber }) => {
            const fields = Object.fromEntries(columns.map(([, key]) => [key, String(cells[positions.get(key)] ?? '').trim()]));
            const code = fields.kode_kelas.toLocaleUpperCase('id-ID');
            const matches = data.classes.filter(item => item.kode_kelas.toLocaleUpperCase('id-ID') === code);
            if (matches.length !== 1) {
                const reason = matches.length ? 'kode digunakan oleh beberapa kelas' : 'kode tidak ditemukan';
                throw new Error(`Baris ${rowNumber}: Kode Kelas ${fields.kode_kelas || '(kosong)'} ${reason}. Gunakan form manual.`);
            }
            return { fields, rowNumber };
        });
    if (!rows.length) throw new Error('Tidak ada baris siswa pada sheet input.');
    if (rows.length > 500) throw new Error('Maksimal 500 siswa untuk satu kali impor.');
    return rows;
}

function renderStudentImportPreview(rows) {
    const preview = document.getElementById('settings-import-preview-siswa');
    preview.replaceChildren();
    rows.slice(0, 5).forEach(({ fields }) => {
        const item = document.createElement('li');
        item.textContent = `${fields.nosis} · ${fields.nama} · ${data.classes.find(row => String(row.id_kelas) === fields.id_kelas)?.kode_kelas ?? ''}`;
        preview.append(item);
    });
    if (rows.length > 5) {
        const remainder = document.createElement('li');
        remainder.textContent = `dan ${rows.length - 5} siswa lainnya`;
        preview.append(remainder);
    }
    preview.hidden = false;
}

async function prepareStudentImport(file) {
    const message = document.getElementById('settings-import-message-siswa');
    const button = document.getElementById('settings-import-button-siswa');
    const preview = document.getElementById('settings-import-preview-siswa');
    pendingStudentImport = [];
    button.disabled = true;
    button.textContent = 'Impor Data Siswa';
    preview.replaceChildren();
    preview.hidden = true;
    message.classList.remove('is-error');
    if (!file) {
        clearStudentImportState();
        return;
    }
    message.textContent = 'Memeriksa file...';
    try {
        pendingStudentImport = await readStudentImportRows(file);
        renderStudentImportPreview(pendingStudentImport);
        message.textContent = `${pendingStudentImport.length} siswa siap diimpor. Pastikan pratinjau sudah benar.`;
        button.textContent = `Impor ${pendingStudentImport.length} Siswa`;
        button.disabled = false;
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('is-error');
    }
}

async function importStudents(button) {
    if (!pendingStudentImport.length) return;
    button.disabled = true;
    const message = document.getElementById('settings-import-message-siswa');
    message.classList.remove('is-error');
    message.textContent = 'Menyimpan data siswa. Mohon tunggu...';
    try {
        const result = await requestApi({
            method: 'POST',
            body: JSON.stringify({ action: 'bulk_create', type: 'siswa', rows: pendingStudentImport.map(row => row.fields) })
        });
        closeForm('siswa');
        await loadData();
        notify('Impor siswa berhasil', result.message, 'success');
    } catch (error) {
        message.textContent = error.message;
        message.classList.add('is-error');
        notify('Impor siswa gagal', error.message, 'error');
        button.disabled = false;
    }
}

async function deleteRecord(entity, record) {
    const label = entity === 'mapel'
        ? `${record.nama_mapel} (${record.kode_mapel})`
        : entity === 'mengajar'
            ? `${record.nama_mapel} - ${record.nama_guru} - ${record.kode_kelas}`
            : record.nama || record.username_id || record.kode_kelas || record.nosis
                || (record.nama_mapel ? `${record.nama_mapel} - ${record.kode_kelas} (${record.hari})` : 'jadwal');
    const confirmed = await requestConfirmation('Konfirmasi hapus', `Hapus data ${label}? Tindakan ini tidak dapat dibatalkan.`, 'Hapus');
    if (!confirmed) return;
    try {
        await requestApi({ method: 'POST', body: JSON.stringify({ action: 'delete', type: entity, id: record[settings[entity].id] }) });
        await loadData();
        notify('Data berhasil dihapus', `${label} telah dihapus.`, 'success');
    } catch (error) {
        notify('Data tidak dapat dihapus', error.message, 'error');
    }
}

export function initSettings() {
    if (!document.getElementById('settings-form-user')) return;

    Object.keys(settings).forEach(entity => {
        const search = document.getElementById(`settings-search-${entity}`);
        const form = document.getElementById(`settings-form-${entity}`);
        const panel = document.getElementById(`settings-form-modal-${entity}`);
        const message = document.getElementById(`settings-message-${entity}`);
        const createButton = document.getElementById(`settings-create-${entity}`);
        createButton.disabled = true;
        if (entity === 'jadwal') {
            ['kelas', 'hari'].forEach(filter => {
                document.getElementById(`settings-filter-jadwal-${filter}`).addEventListener('change', () => {
                    renderTable(entity, search.value);
                });
            });
        }

        if (entity === 'siswa') {
            const promoteAllButton = document.getElementById('settings-promote-all-siswa');
            promoteAllButton.addEventListener('click', () => promoteAllStudents(promoteAllButton));
            const templateButton = document.getElementById('settings-template-siswa');
            templateButton.disabled = true;
            templateButton.addEventListener('click', () => downloadStudentTemplate(templateButton));
            document.querySelectorAll('#settings-input-modes-siswa [data-settings-input-mode]').forEach(button => {
                button.addEventListener('click', () => setStudentInputMode(button.dataset.settingsInputMode));
            });
            document.getElementById('settings-file-siswa').addEventListener('change', event => {
                prepareStudentImport(event.currentTarget.files?.[0]);
            });
            document.getElementById('settings-import-button-siswa').addEventListener('click', event => {
                importStudents(event.currentTarget);
            });
        }

        createButton.addEventListener('click', () => showForm(entity));
        const cancelForm = () => {
            closeForm(entity);
            form.reset();
        };
        document.getElementById(`settings-cancel-${entity}`).addEventListener('click', cancelForm);
        document.getElementById(`settings-close-${entity}`).addEventListener('click', cancelForm);
        panel.addEventListener('click', event => {
            if (event.target === panel) cancelForm();
        });
        search.addEventListener('input', () => renderTable(entity, search.value));
        bindTableSorting(entity);
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const recordId = form.dataset.recordId;
            const fields = Object.fromEntries(new FormData(form).entries());
            if (recordId && !fields.password) delete fields.password;
            const saveButton = document.getElementById(`settings-save-${entity}`);
            saveButton.disabled = true;
            message.textContent = '';
            message.classList.remove('is-error');
            try {
                const result = await requestApi({
                    method: 'POST',
                    body: JSON.stringify({ action: recordId ? 'update' : 'create', type: entity, id: recordId || null, fields })
                });
                closeForm(entity);
                form.reset();
                await loadData();
                notify(recordId ? 'Perubahan berhasil disimpan' : 'Data berhasil ditambahkan', result.message, 'success');
            } catch (error) {
                message.textContent = error.message;
                message.classList.add('is-error');
                notify('Data gagal disimpan', error.message, 'error');
            } finally {
                saveButton.disabled = false;
            }
        });
    });

    statusEntities.forEach(entity => {
        const selectedIds = selectedRecordIds.get(entity);
        document.getElementById(`settings-select-all-${entity}`).addEventListener('change', event => {
            document.querySelectorAll(`#settings-table-body-${entity} .settings-${entity}-checkbox`).forEach(checkbox => {
                if (checkbox.disabled) return;
                checkbox.checked = event.currentTarget.checked;
                if (checkbox.checked) selectedIds.add(checkbox.value);
                else selectedIds.delete(checkbox.value);
            });
            updateBulkSelection(entity);
        });
        document.getElementById(`settings-bulk-disable-${entity}`).addEventListener('click', event => {
            runBulkAction(entity, event.currentTarget.dataset.action || 'bulk_disable');
        });
    });
    document.getElementById('settings-bulk-delete-user').addEventListener('click', () => runBulkAction('user', 'bulk_delete'));

    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const openModal = document.querySelector('.settings-modal.show');
        if (openModal) closeForm(openModal.dataset.settingsModal);
    });

    loadData().then(() => {
        Object.keys(settings).forEach(entity => {
            document.getElementById(`settings-create-${entity}`).disabled = false;
        });
        document.getElementById('settings-template-siswa').disabled = false;
    }).catch(error => {
        Object.keys(settings).forEach(entity => {
            const body = document.getElementById(`settings-table-body-${entity}`);
            const cell = body.querySelector('td');
            if (cell) cell.textContent = error.message;
        });
    });
}
