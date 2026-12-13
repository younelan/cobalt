(function () {
    'use strict';

    const container = document.getElementById('compare-results');
    const left = document.getElementById('left');
    const right = document.getElementById('right');

    if (!container || !left || !right) {
        return;
    }

    const enc = encodeURIComponent;
    const resultsUrl = () => container.dataset.resultsTemplate
        .replace('__LEFT__', enc(left.value))
        .replace('__RIGHT__', enc(right.value));
    const pageUrl = () => container.dataset.pageTemplate
        .replace('__LEFT__', enc(left.value))
        .replace('__RIGHT__', enc(right.value));
    const rowUrl = (table, withName, view) => container.dataset.rowTemplate
        .replace('__LEFT__', enc(left.value))
        .replace('__RIGHT__', enc(right.value))
        .replace('__TABLE__', enc(table))
        + '?' + new URLSearchParams({ with: withName || '', view: view }).toString();

    async function reloadResults() {
        if (!left.value || !right.value) {
            return;
        }

        container.innerHTML = '<div class="empty">' + (container.dataset.loading || __c('Loading…')) + '</div>';

        try {
            const response = await fetch(resultsUrl(), { headers: { 'X-Requested-With': 'fetch' } });
            container.innerHTML = await response.text();
            history.replaceState({}, '', pageUrl());
            try {
                localStorage.setItem('cobalt_compare_left', left.value);
                localStorage.setItem('cobalt_compare_right', right.value);
            } catch (ignored) {}
        } catch (error) {
            container.innerHTML = '<p class="alert alert--error">' + (container.dataset.error || __c('Could not load the comparison.')) + '</p>';
        }
    }

    async function reloadRow(row, view) {
        const table = row.dataset.table;
        const select = row.querySelector('.compare-with');

        try {
            const response = await fetch(rowUrl(table, select ? select.value : '', view), {
                headers: { 'X-Requested-With': 'fetch' },
            });
            const temp = document.createElement('div');
            temp.innerHTML = await response.text();
            const replacement = temp.firstElementChild;
            if (replacement) {
                row.replaceWith(replacement);
            }
        } catch (error) {
            // Keep the current row; the full page remains usable.
        }
    }

    left.addEventListener('change', reloadResults);
    right.addEventListener('change', reloadResults);

    container.addEventListener('change', (event) => {
        if (event.target.id === 'select-all') {
            const checked = event.target.checked;
            container.querySelectorAll('.table-select').forEach((checkbox) => {
                checkbox.checked = checked;
            });
            return;
        }

        if (event.target.classList.contains('compare-with')) {
            const row = event.target.closest('.table-entry');
            if (row) {
                reloadRow(row, 'summary');
            }
        }
    });

    container.addEventListener('click', (event) => {
        const link = event.target.closest('.view-summary, .view-details');
        if (!link) {
            return;
        }

        event.preventDefault();
        const row = link.closest('.table-entry');
        if (row) {
            reloadRow(row, link.classList.contains('view-details') ? 'details' : 'summary');
        }
    });

    try {
        const storedLeft = localStorage.getItem('cobalt_compare_left');
        const storedRight = localStorage.getItem('cobalt_compare_right');
        const hasOption = (select, value) => Array.from(select.options).some((option) => option.value === value);

        if (storedLeft && storedRight
            && (storedLeft !== left.value || storedRight !== right.value)
            && hasOption(left, storedLeft) && hasOption(right, storedRight)) {
            left.value = storedLeft;
            right.value = storedRight;
            reloadResults();
        }
    } catch (ignored) {}
})();
