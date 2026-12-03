let nextResponsiveTableId = 1;

function initializeTableScroll(wrapper) {
    if (wrapper.dataset.responsiveTableReady === 'true') return;
    const table = wrapper.querySelector('table');
    if (!table) return;

    wrapper.dataset.responsiveTableReady = 'true';
    if (!table.id) table.id = `responsive-table-${nextResponsiveTableId++}`;
    table.querySelectorAll('tr').forEach(row => {
        const firstCell = row.firstElementChild;
        if (firstCell && !firstCell.hasAttribute('colspan')) {
            firstCell.classList.add('is-sticky-first-column');
        }
    });

    const hint = document.createElement('p');
    hint.className = 'table-scroll-hint';
    hint.textContent = 'Geser tabel ke samping untuk melihat kolom lainnya.';
    hint.hidden = true;

    const scrollbar = document.createElement('div');
    scrollbar.className = 'table-horizontal-scrollbar';
    scrollbar.setAttribute('role', 'scrollbar');
    scrollbar.setAttribute('aria-label', 'Geser tabel secara horizontal');
    scrollbar.setAttribute('aria-orientation', 'horizontal');
    scrollbar.setAttribute('aria-controls', table.id);
    scrollbar.setAttribute('aria-valuemin', '0');
    scrollbar.setAttribute('aria-valuemax', '100');
    scrollbar.setAttribute('aria-valuenow', '0');
    scrollbar.tabIndex = 0;
    scrollbar.hidden = true;

    const scrollbarContent = document.createElement('div');
    scrollbarContent.className = 'table-horizontal-scrollbar-content';
    scrollbarContent.setAttribute('aria-hidden', 'true');
    scrollbar.append(scrollbarContent);
    wrapper.insertAdjacentElement('afterend', scrollbar);
    scrollbar.insertAdjacentElement('beforebegin', hint);

    const updateScrollPosition = source => {
        const maximum = Math.max(0, wrapper.scrollWidth - wrapper.clientWidth);
        const scrollLeft = Math.min(maximum, Math.max(0, source.scrollLeft));
        if (source !== wrapper) wrapper.scrollLeft = scrollLeft;
        if (source !== scrollbar) scrollbar.scrollLeft = scrollLeft;
        scrollbar.setAttribute('aria-valuenow', maximum ? String(Math.round((scrollLeft / maximum) * 100)) : '0');
    };

    wrapper.addEventListener('scroll', () => updateScrollPosition(wrapper), { passive: true });
    scrollbar.addEventListener('scroll', () => updateScrollPosition(scrollbar), { passive: true });
    scrollbar.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const amount = Math.max(40, wrapper.clientWidth * 0.8);
        if (event.key === 'Home') scrollbar.scrollLeft = 0;
        else if (event.key === 'End') scrollbar.scrollLeft = scrollbar.scrollWidth;
        else scrollbar.scrollLeft += event.key === 'ArrowRight' ? amount : -amount;
        updateScrollPosition(scrollbar);
    });

    const measure = () => {
        const hasOverflow = wrapper.clientWidth > 0 && wrapper.scrollWidth > wrapper.clientWidth + 1;
        hint.hidden = !hasOverflow;
        scrollbar.hidden = !hasOverflow;
        scrollbarContent.style.width = `${wrapper.scrollWidth}px`;
        scrollbarContent.style.height = '1px';
        updateScrollPosition(wrapper);
    };

    if ('ResizeObserver' in window) {
        const resizeObserver = new ResizeObserver(measure);
        resizeObserver.observe(wrapper);
        resizeObserver.observe(table);
    } else {
        window.addEventListener('resize', measure, { passive: true });
    }
    const mutationObserver = new MutationObserver(measure);
    mutationObserver.observe(table, { childList: true, subtree: true });
    measure();
}

export function initResponsiveTables(root = document) {
    root.querySelectorAll('.table-scroll-wrap').forEach(initializeTableScroll);
}