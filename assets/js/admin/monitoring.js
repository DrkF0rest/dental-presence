export function initMonitoring() {
	const classSearch = document.getElementById('searchKelasInput');
	const classDate = document.getElementById('dateFilterKelas');
	const classBody = document.getElementById('tbodyMonitoringKelas');
	if (classSearch && classBody) {
		const classRows = [...classBody.querySelectorAll('tr:not([data-empty-state])')];
		const classEmptyState = classBody.querySelector('[data-empty-state]');
		const filterClasses = () => {
			const query = classSearch.value.trim().toLocaleLowerCase('id-ID');
			let visibleCount = 0;
			classRows.forEach(row => {
				const matchesSearch = (row.cells[0]?.textContent ?? '').trim().toLocaleLowerCase('id-ID').includes(query);
				row.hidden = !matchesSearch;
				if (matchesSearch) visibleCount++;
			});
			if (classEmptyState) classEmptyState.hidden = visibleCount > 0;
		};
		classSearch.addEventListener('input', filterClasses);
		filterClasses();
	}
	classDate?.addEventListener('click', () => {
		if (typeof classDate.showPicker === 'function') {
			try {
				classDate.showPicker();
			} catch {
				classDate.focus();
			}
		}
	});
	classDate?.addEventListener('change', () => {
		const url = new URL(window.location.href);
		url.searchParams.set('kelas_date', classDate.value);
		url.hash = 'view-mon-kelas';
		window.location.assign(url);
	});

	const search = document.getElementById('monSiswaSearchInput');
	const kelas = document.getElementById('monSiswaFilterKelas');
	const period = document.getElementById('monSiswaFilterPeriode');
	const body = document.getElementById('tbodyMonitoringSiswa');
	const emptyState = body?.querySelector('[data-empty-state]');
	const rows = [...(body?.querySelectorAll('tr:not([data-empty-state])') ?? [])];
	const headers = [...(document.querySelectorAll('#tableMonitoringSiswa thead th[data-sort-type]'))];
	if (!search || !kelas || !period || !body) return;

	const updateQuery = (key, value, reload = false) => {
		const url = new URL(window.location.href);
		if (value) url.searchParams.set(key, value);
		else url.searchParams.delete(key);
		if (reload) url.hash = 'view-mon-siswa';
		if (reload) window.location.assign(url);
		else window.history.replaceState(null, '', url);
	};

	const filterRows = () => {
		const query = search.value.trim().toLocaleLowerCase('id-ID');
		const selectedClass = kelas.value === 'Semua Kelas' ? '' : kelas.value;
		let visibleCount = 0;

		rows.forEach(row => {
			const matchesSearch = (row.dataset.search ?? '').includes(query);
			const matchesClass = !selectedClass || row.dataset.classId === selectedClass;
			const visible = matchesSearch && matchesClass;
			row.hidden = !visible;
			if (visible) visibleCount++;
		});

		if (emptyState) emptyState.hidden = visibleCount > 0;
		updateQuery('monitoring_search', search.value.trim());
		updateQuery('monitoring_kelas', selectedClass);
	};

	const sortRows = header => {
		const column = headers.indexOf(header);
		if (column < 0) return;
		const direction = header.dataset.sortDirection === 'ascending' ? 'descending' : 'ascending';
		headers.forEach(item => {
			item.dataset.sortDirection = '';
			item.setAttribute('aria-sort', 'none');
		});
		header.dataset.sortDirection = direction;
		header.setAttribute('aria-sort', direction);

		rows.sort((left, right) => {
			const leftText = left.cells[column]?.textContent.trim() ?? '';
			const rightText = right.cells[column]?.textContent.trim() ?? '';
			const comparison = header.dataset.sortType === 'number'
				? (parseFloat(leftText) || 0) - (parseFloat(rightText) || 0)
				: leftText.localeCompare(rightText, 'id');
			return direction === 'ascending' ? comparison : -comparison;
		});
		rows.forEach(row => body.insertBefore(row, emptyState ?? null));
	};

	search.addEventListener('input', filterRows);
	kelas.addEventListener('change', filterRows);
	period.addEventListener('change', () => updateQuery('monitoring_period', period.value, true));
	headers.forEach(header => {
		header.tabIndex = 0;
		header.title = 'Klik untuk mengurutkan';
		header.style.cursor = 'pointer';
		header.setAttribute('aria-sort', 'none');
		header.addEventListener('click', () => sortRows(header));
		header.addEventListener('keydown', event => {
			if (event.key === 'Enter' || event.key === ' ') {
				event.preventDefault();
				sortRows(header);
			}
		});
	});

	filterRows();
}
