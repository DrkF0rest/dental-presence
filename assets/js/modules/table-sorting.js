export function initTableSorting(table) {
    const body = table?.tBodies[0];
    const headerRow = table?.tHead?.rows[0];
    const headers = [...(headerRow?.querySelectorAll('th[data-sort-type]') ?? [])];
    if (!body || !headerRow || !headers.length) return;

    const parseDateTime = value => {
        const match = value.match(/^(\d{2})-(\d{2})-(\d{4})(?:\s+(\d{2}):(\d{2}))?$/);
        if (!match) return null;
        return new Date(
            Number(match[3]),
            Number(match[2]) - 1,
            Number(match[1]),
            Number(match[4] || 0),
            Number(match[5] || 0)
        ).getTime();
    };

    const sortRows = header => {
        const column = [...headerRow.cells].indexOf(header);
        if (column < 0) return;

        const direction = header.dataset.sortDirection === 'ascending' ? 'descending' : 'ascending';
        headers.forEach(item => {
            item.dataset.sortDirection = '';
            item.setAttribute('aria-sort', 'none');
        });
        header.dataset.sortDirection = direction;
        header.setAttribute('aria-sort', direction);

        const rows = [...body.rows];
        const sortableRows = rows.filter(row => row.cells.length === headerRow.cells.length);
        const otherRows = rows.filter(row => row.cells.length !== headerRow.cells.length);
        const type = header.dataset.sortType;

        sortableRows.sort((left, right) => {
            const leftText = left.cells[column]?.textContent.trim() ?? '';
            const rightText = right.cells[column]?.textContent.trim() ?? '';
            const leftValue = type === 'number'
                ? Number(leftText.replace(/[^\d.-]/g, ''))
                : type === 'datetime'
                    ? parseDateTime(leftText)
                    : leftText;
            const rightValue = type === 'number'
                ? Number(rightText.replace(/[^\d.-]/g, ''))
                : type === 'datetime'
                    ? parseDateTime(rightText)
                    : rightText;

            const leftMissing = leftText === '' || leftText === '-' || leftValue === null || Number.isNaN(leftValue);
            const rightMissing = rightText === '' || rightText === '-' || rightValue === null || Number.isNaN(rightValue);
            if (leftMissing || rightMissing) {
                if (leftMissing === rightMissing) return 0;
                return leftMissing ? 1 : -1;
            }

            const comparison = type === 'text'
                ? leftValue.localeCompare(rightValue, 'id-ID', { numeric: true, sensitivity: 'base' })
                : leftValue - rightValue;
            return direction === 'ascending' ? comparison : -comparison;
        });

        [...sortableRows, ...otherRows].forEach(row => body.append(row));
    };

    headers.forEach(header => {
        header.tabIndex = 0;
        header.title = 'Klik untuk mengurutkan';
        header.setAttribute('aria-sort', 'none');
        header.addEventListener('click', () => sortRows(header));
        header.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                sortRows(header);
            }
        });
    });
}