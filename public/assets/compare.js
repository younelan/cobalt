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
            updateFixButton();
            const sourceName = document.getElementById('compare-source-name');
            const targetName = document.getElementById('compare-target-name');
            if (sourceName) {
                sourceName.textContent = left.value;
            }
            if (targetName) {
                targetName.textContent = right.value;
            }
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

    let fixAllSteps = [];
    let fixSteps = [];
    let fixStep = -1;

    const fixDialog = () => document.getElementById('compare-fix-dialog');

    function openFixDialog() {
        const selected = Array.from(document.querySelectorAll('.table-select:checked')).map((box) => box.value);
        const allSteps = Array.from(document.querySelectorAll('.compare-fix-step:not(.compare-fix-intro)'));
        fixAllSteps = allSteps.filter((step) => selected.includes(step.dataset.table));
        fixSteps = [];
        document.querySelectorAll('.fix-category').forEach((box) => { box.checked = true; });

        const dialog = fixDialog();
        const error = document.getElementById('compare-fix-error');

        if (!dialog) {
            return;
        }

        if (selected.length === 0) {
            error.textContent = __c('Select at least one table with differences.');
            error.hidden = false;
            dialog.hidden = false;
            return;
        }

        if (fixAllSteps.length === 0) {
            error.textContent = __c('The selected tables have no differences.');
            error.hidden = false;
            dialog.hidden = false;
            return;
        }

        refreshFixCategories();
        error.hidden = true;
        fixStep = -1;
        if (dialog.parentElement !== document.body) {
            document.body.appendChild(dialog);
        }
        dialog.hidden = false;
        const card = dialog.querySelector('.compare-fix-card');
        if (card) {
            card.scrollTop = 0;
        }
        showFixStep();
    }

    function refreshFixCategories() {
        const counts = {};

        fixAllSteps.forEach((step) => {
            if (step.dataset.category === 'missing_tables') {
                counts.missing_tables = (counts.missing_tables || 0) + 1;
                return;
            }

            step.querySelectorAll('.fix-item').forEach((item) => {
                const category = item.dataset.category;
                counts[category] = (counts[category] || 0) + 1;
            });
        });

        document.querySelectorAll('.fix-category-row').forEach((row) => {
            const count = counts[row.dataset.category] || 0;
            const box = row.querySelector('.fix-category');
            row.hidden = count === 0;
            if (box) {
                box.disabled = count === 0;
            }
            const label = row.querySelector('.fix-category-count');
            if (label) {
                label.textContent = count > 0 ? __c('({count})', { count }) : '';
            }
        });
    }

    function filterFixSteps() {
        const selected = new Set(
            Array.from(document.querySelectorAll('.fix-category:checked')).map((box) => box.value),
        );
        const error = document.getElementById('compare-fix-error');

        if (selected.size === 0) {
            error.textContent = __c('Choose at least one kind of difference.');
            error.hidden = false;
            return false;
        }

        fixSteps = [];

        fixAllSteps.forEach((step) => {
            if (step.dataset.category === 'missing_tables') {
                if (selected.has('missing_tables')) {
                    fixSteps.push(step);
                }
                return;
            }

            let hasVisibleItem = false;

            step.querySelectorAll('.fix-item').forEach((item) => {
                const visible = selected.has(item.dataset.category);
                item.hidden = !visible;
                if (visible) {
                    hasVisibleItem = true;
                }
            });

            if (hasVisibleItem) {
                fixSteps.push(step);
            }
        });

        if (fixSteps.length === 0) {
            error.textContent = __c('The selected tables have no differences of the chosen types.');
            error.hidden = false;
            return false;
        }

        error.hidden = true;
        return true;
    }

    function showFixStep() {
        const dialog = fixDialog();
        if (!dialog) {
            return;
        }

        const intro = document.getElementById('compare-fix-intro');
        const meta = document.getElementById('compare-fix-meta');
        const back = document.getElementById('compare-fix-back');
        const next = document.getElementById('compare-fix-next');

        dialog.classList.toggle('is-intro', fixStep === -1);

        if (fixStep === -1) {
            if (intro) {
                intro.hidden = false;
            }
            fixAllSteps.forEach((step) => { step.hidden = true; });
            if (meta) {
                meta.textContent = __c('What to fix');
            }
            if (back) {
                back.disabled = true;
            }
            if (next) {
                next.textContent = __c('Next');
            }
            return;
        }

        if (intro) {
            intro.hidden = true;
        }
        fixSteps.forEach((step, index) => { step.hidden = index !== fixStep; });
        const step = fixSteps[fixStep];

        if (meta && step) {
            meta.textContent = __c('Table {current} of {total}', { current: fixStep + 1, total: fixSteps.length }) + ' · ' + step.dataset.table;
        }
        if (back) {
            back.disabled = false;
        }
        if (next) {
            next.textContent = fixStep === fixSteps.length - 1 ? __c('Review changes') : __c('Next');
        }
    }

    function closeFixDialog() {
        const dialog = fixDialog();
        if (dialog) {
            dialog.hidden = true;
        }
    }

    function reviewFix() {
        const actions = [];

        fixSteps.forEach((step) => {
            const table = step.dataset.table;

            if (step.dataset.status === 'missing_left' || step.dataset.status === 'missing_right') {
                const select = step.querySelector('.fix-table-action');
                if (select && select.value !== '') {
                    actions.push({ table, kind: 'table', action: select.value });
                }
                return;
            }

            step.querySelectorAll('.fix-item').forEach((item) => {
                if (item.hidden) {
                    return;
                }
                const checked = item.querySelector('input[type="radio"]:checked');
                if (checked && checked.value !== '') {
                    actions.push({
                        table,
                        kind: item.dataset.kind,
                        name: item.dataset.name,
                        action: checked.value,
                    });
                }
            });
        });

        const error = document.getElementById('compare-fix-error');
        if (actions.length === 0) {
            error.textContent = __c('Choose at least one fix before reviewing.');
            error.hidden = false;
            return;
        }

        error.hidden = true;
        document.getElementById('compare-fix-actions').value = JSON.stringify(actions);
        document.getElementById('compare-fix-form').submit();
    }

    document.addEventListener('click', (event) => {
        if (event.target.closest('#compare-fix-open')) {
            openFixDialog();
            return;
        }

        if (event.target.closest('#compare-fix-close, #compare-fix-cancel')) {
            closeFixDialog();
            return;
        }

        if (event.target.closest('#compare-fix-back')) {
            if (fixStep > 0) {
                fixStep--;
                showFixStep();
            } else if (fixStep === 0) {
                fixStep = -1;
                showFixStep();
            }
            return;
        }

        if (event.target.closest('#compare-fix-next')) {
            if (fixStep === -1) {
                if (filterFixSteps()) {
                    fixStep = 0;
                    showFixStep();
                }
            } else if (fixStep < fixSteps.length - 1) {
                fixStep++;
                showFixStep();
            } else {
                reviewFix();
            }
            return;
        }

        const dialog = fixDialog();
        if (dialog && event.target === dialog) {
            closeFixDialog();
        }
    });

    function updateFixButton() {
        const button = document.getElementById('compare-fix-open');
        if (!button) {
            return;
        }
        button.disabled = document.querySelectorAll('.table-select:checked').length === 0;
    }

    document.addEventListener('change', (event) => {
        if (event.target.classList.contains('table-select') || event.target.id === 'select-all') {
            updateFixButton();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            const dialog = document.getElementById('compare-fix-dialog');
            if (dialog) {
                dialog.hidden = true;
            }
        }
    });

    updateFixButton();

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
