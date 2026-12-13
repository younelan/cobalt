(function () {
    'use strict';

    const input = document.getElementById('table-filter');
    const form = input?.closest('form');
    const rows = Array.from(document.querySelectorAll('tr[data-search]'));
    const empty = document.getElementById('table-filter-empty');
    const count = document.getElementById('table-count');

    if (!input || !form) {
        return;
    }

    function filter() {
        const needle = input.value.trim().toLowerCase();
        let visible = 0;

        rows.forEach((row) => {
            const match = needle === '' || (row.dataset.search || '').includes(needle);
            row.hidden = !match;
            if (match) {
                visible++;
            }
        });

        if (empty) {
            empty.hidden = visible > 0 || needle === '';
        }

        if (count) {
            const total = Number(count.dataset.total || visible);
            const initial = Number(count.dataset.initial || visible);
            const shown = needle === '' ? initial : visible;
            count.textContent = shown + ' ' + (count.dataset.of || 'of') + ' ' + total + ' ' + (count.dataset.tables || 'tables');
        }
    }

    input.addEventListener('input', filter);
    input.addEventListener('search', filter);
})();
