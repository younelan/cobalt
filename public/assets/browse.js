(function () {
    'use strict';

    const grid = document.getElementById('data-grid');
    if (!grid) {
        return;
    }

    const csrf = grid.dataset.csrf;
    const cellUrl = grid.dataset.cellUrl;
    const bulkDeleteUrl = grid.dataset.bulkDeleteUrl;
    const bulkDuplicateUrl = grid.dataset.bulkDuplicateUrl;
    const bulkBar = document.getElementById('bulk-bar');
    const bulkCount = document.getElementById('bulk-count');
    const selectAll = document.getElementById('select-all');
    const rowChecks = () => Array.from(grid.querySelectorAll('.row-select'));

    function toast(message, tone) {
        const element = document.createElement('div');
        element.className = 'toast toast--' + (tone || 'ok');
        element.textContent = message;
        document.body.appendChild(element);
        setTimeout(() => element.remove(), 3200);
    }

    function selectedKeys() {
        return rowChecks().filter((checkbox) => checkbox.checked).map((checkbox) => checkbox.value);
    }

    function refreshBulk() {
        const count = selectedKeys().length;
        if (bulkCount) {
            bulkCount.textContent = String(count);
        }
        if (bulkBar) {
            bulkBar.hidden = count === 0;
        }
    }

    async function post(url, data) {
        const body = new URLSearchParams();
        body.set('_token', csrf);
        Object.entries(data).forEach(([key, value]) => {
            if (Array.isArray(value)) {
                value.forEach((item) => body.append(key + '[]', item));
            } else {
                body.set(key, value);
            }
        });

        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'X-Requested-With': 'fetch',
            },
            body,
        });

        try {
            return await response.json();
        } catch (error) {
            return { ok: false, message: __c('Unexpected response from the server.') };
        }
    }

    async function payload(keys, url) {
        const result = await post(url, { keys });
        if (!result.ok) {
            toast(result.message || __c('The operation failed.'), 'error');
            return;
        }
        toast(__c('{count} row(s) updated.', {count: result.count}));
        location.reload();
    }

    if (selectAll) {
        selectAll.addEventListener('change', () => {
            rowChecks().forEach((checkbox) => {
                checkbox.checked = selectAll.checked;
            });
            refreshBulk();
        });
    }

    rowChecks().forEach((checkbox) => checkbox.addEventListener('change', refreshBulk));

    grid.addEventListener('click', (event) => {
        const bulk = event.target.closest('[data-bulk]');
        if (bulk) {
            const action = bulk.dataset.bulk;
            if (action === 'clear') {
                rowChecks().forEach((checkbox) => { checkbox.checked = false; });
                if (selectAll) { selectAll.checked = false; }
                refreshBulk();
                return;
            }
            const keys = selectedKeys();
            if (keys.length === 0) {
                return;
            }
            if (action === 'delete' && !confirm(__c('Delete {count} selected row(s)?', {count: keys.length}))) {
                return;
            }
            payload(keys, action === 'delete' ? bulkDeleteUrl : bulkDuplicateUrl);
            return;
        }

        const duplicate = event.target.closest('.row-duplicate');
        if (duplicate) {
            payload([duplicate.dataset.key], bulkDuplicateUrl);
            return;
        }

        const cell = event.target.closest('td.is-editable');
        if (cell && !cell.classList.contains('is-editing')) {
            startEdit(cell);
        }
    });

    function parseEnum(type) {
        const match = /^enum\((.*)\)$/i.exec(type || '');
        if (!match) {
            return [];
        }
        return match[1].split(',').map((part) => part.trim().replace(/^'(.*)'$/, '$1').replace(/''/g, "'"));
    }

    function updateCell(cell, result) {
        cell.classList.remove('is-editing');
        cell.className = 'grid-cell ' + (result.class || '') + ' is-editable';
        const span = document.createElement('span');
        span.className = 'cell-text';
        span.textContent = result.text;
        cell.replaceChildren(span);
        addCopyButton(cell);
        cell.dataset.value = result.value || '';
        cell.dataset.null = result.is_null ? '1' : '0';
        if (result.title) {
            cell.title = result.title;
        }
    }

    function startEdit(cell) {
        const original = cell.innerHTML;
        const family = cell.dataset.family;
        const type = (cell.dataset.type || '').toLowerCase();
        const value = cell.dataset.value || '';
        cell.classList.add('is-editing');
        cell.replaceChildren();

        const editor = document.createElement('div');
        editor.className = 'cell-editor';
        const field = document.createElement('div');
        field.className = 'cell-editor__field';
        const actions = document.createElement('div');
        actions.className = 'cell-editor__actions';
        const error = document.createElement('div');
        error.className = 'cell-editor__error';
        error.hidden = true;

        let input;

        if (family === 'boolean') {
            input = document.createElement('select');
            input.append(new Option('true', '1'), new Option('false', '0'));
            input.value = value === '1' || value.toLowerCase() === 'true' || value === 't' ? '1' : '0';
        } else if (family === 'enum') {
            input = document.createElement('select');
            parseEnum(cell.dataset.type).forEach((option) => input.append(new Option(option, option)));
            input.value = value;
        } else if (family === 'date' && (type === 'date')) {
            input = document.createElement('input');
            input.type = 'date';
            input.value = value;
        } else if (family === 'date' && (type.includes('timestamp') || type.includes('datetime'))) {
            input = document.createElement('input');
            input.type = 'datetime-local';
            input.value = value.replace(' ', 'T').slice(0, 16);
        } else if (family === 'date' && type === 'time') {
            input = document.createElement('input');
            input.type = 'time';
            input.value = value;
        } else if (family === 'number') {
            input = document.createElement('input');
            input.type = 'number';
            input.step = 'any';
            input.value = value;
        } else if (family === 'text' || family === 'json' || value.length > 70) {
            input = document.createElement('textarea');
            input.rows = 3;
            input.value = value;
        } else {
            input = document.createElement('input');
            input.type = 'text';
            input.value = value;
        }

        input.className = 'cell-editor__input';
        field.append(input);

        const save = async (useNull, useDefault) => {
            error.hidden = true;
            const body = { column: cell.dataset.column, key: cell.dataset.key, value: input.value };
            if (useNull) { body.is_null = '1'; }
            if (useDefault) { body.use_default = '1'; }
            const result = await post(cellUrl, body);
            if (!result.ok) {
                error.textContent = result.message || __c('Could not save.');
                error.hidden = false;
                return;
            }
            updateCell(cell, result);
            toast(__c('Saved.'));
        };

        const makeButton = (label, title, handler, className) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'mini-btn ' + (className || '');
            button.textContent = label;
            button.title = title;
            button.addEventListener('click', handler);
            return button;
        };

        actions.append(
            makeButton('✓', __c('Save'), () => save(false, false), 'mini-btn--primary'),
            makeButton('✕', __c('Cancel'), () => { cell.innerHTML = original; cell.classList.remove('is-editing'); }),
        );

        if (cell.dataset.nullable === '1') {
            actions.append(makeButton(__c('NULL'), __c('Set NULL'), () => save(true, false)));
        }

        if (cell.dataset.hasDefault === '1') {
            actions.append(makeButton(__c('DEF'), __c('Use default'), () => save(false, true)));
        }

        editor.append(field, actions, error);
        cell.append(editor);
        input.focus();
        input.select?.();

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                cell.innerHTML = original;
                cell.classList.remove('is-editing');
            }
            if (event.key === 'Enter' && input.tagName !== 'TEXTAREA') {
                event.preventDefault();
                save(false, false);
            }
        });
    }

    // ---- Grid controls: column visibility, resizing, copy and keyboard nav ----
    const table = grid.querySelector('table.grid');
    const columnsMenu = document.getElementById('grid-columns');
    const storageKey = 'cobalt_grid:' + location.pathname;
    let saved = { hidden: [], widths: {} };

    try {
        const stored = JSON.parse(localStorage.getItem(storageKey) || '{}');
        saved = {
            hidden: Array.isArray(stored.hidden) ? stored.hidden : [],
            widths: stored.widths && typeof stored.widths === 'object' ? stored.widths : {},
        };
    } catch (error) {
        saved = { hidden: [], widths: {} };
    }

    const saveGridState = () => {
        try {
            localStorage.setItem(storageKey, JSON.stringify(saved));
        } catch (error) {}
    };

    const columnCheckboxes = () => Array.from(grid.querySelectorAll('[data-col-toggle]'));

    const applyHiddenColumns = () => {
        const checkboxes = columnCheckboxes();
        let hidden = checkboxes.filter((checkbox) => !checkbox.checked).map((checkbox) => checkbox.dataset.colToggle);

        if (hidden.length >= checkboxes.length && checkboxes.length > 0) {
            checkboxes[0].checked = true;
            hidden = hidden.slice(0, -1);
        }

        grid.querySelectorAll('[data-column]').forEach((element) => {
            element.classList.toggle('is-col-hidden', hidden.includes(element.dataset.column));
        });

        saved.hidden = hidden;
        saveGridState();
    };

    saved.hidden.forEach((name) => {
        const checkbox = grid.querySelector('[data-col-toggle="' + CSS.escape(name) + '"]');
        if (checkbox) {
            checkbox.checked = false;
        }
    });
    applyHiddenColumns();

    columnCheckboxes().forEach((checkbox) => {
        checkbox.addEventListener('change', applyHiddenColumns);
    });

    grid.querySelector('[data-col-reset]')?.addEventListener('click', () => {
        saved = { hidden: [], widths: {} };
        columnCheckboxes().forEach((checkbox) => { checkbox.checked = true; });
        applyHiddenColumns();
        table?.classList.remove('is-resized');
        grid.querySelectorAll('[data-column]').forEach((element) => {
            element.style.width = '';
            element.style.minWidth = '';
        });
        saveGridState();
        toast(__c('Saved.'));
    });

    if (table && Object.keys(saved.widths).length > 0) {
        table.classList.add('is-resized');
        Object.entries(saved.widths).forEach(([name, width]) => {
            const header = grid.querySelector('th[data-column="' + CSS.escape(name) + '"]');
            if (header) {
                header.style.width = width + 'px';
                header.style.minWidth = width + 'px';
            }
        });
    }

    grid.querySelectorAll('.col-resizer').forEach((handle) => {
        handle.addEventListener('pointerdown', (event) => {
            if (window.matchMedia('(max-width: 860px)').matches) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            const header = handle.closest('th');
            const startX = event.clientX;
            const startWidth = header.getBoundingClientRect().width;

            if (table && !table.classList.contains('is-resized')) {
                grid.querySelectorAll('thead th').forEach((cell) => {
                    const width = cell.getBoundingClientRect().width;
                    cell.style.width = width + 'px';
                    cell.style.minWidth = width + 'px';
                });
                table.classList.add('is-resized');
            }

            const move = (moveEvent) => {
                const width = Math.max(80, Math.min(620, startWidth + moveEvent.clientX - startX));
                header.style.width = width + 'px';
                header.style.minWidth = width + 'px';
            };

            const up = () => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', up);
                saved.widths = {};
                grid.querySelectorAll('th[data-column]').forEach((cell) => {
                    saved.widths[cell.dataset.column] = Math.round(cell.getBoundingClientRect().width);
                });
                saveGridState();
            };

            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up, { once: true });
        });
    });

    async function copyCellValue(cell) {
        const text = cell.dataset.null === '1'
            ? 'NULL'
            : (cell.querySelector('.cell-text')?.innerText || cell.innerText || '');

        try {
            await navigator.clipboard.writeText(text);
            toast(__c('Copied.'));
        } catch (error) {
            const helper = document.createElement('textarea');
            helper.value = text;
            document.body.append(helper);
            helper.select();
            document.execCommand('copy');
            helper.remove();
            toast(__c('Copied.'));
        }
    }

    function addCopyButton(cell) {
        if (cell.querySelector('.cell-copy')) {
            return;
        }

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'cell-copy';
        button.textContent = '⧉';
        button.title = __c('Copy');
        button.setAttribute('aria-label', __c('Copy'));
        button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            copyCellValue(cell);
        });
        cell.append(button);
    }

    grid.querySelectorAll('td.grid-cell').forEach((cell) => {
        addCopyButton(cell);
        cell.tabIndex = 0;
        cell.addEventListener('keydown', (event) => {
            if (['INPUT', 'TEXTAREA', 'SELECT', 'BUTTON'].includes(event.target.tagName)) {
                return;
            }

            const row = cell.parentElement;
            const cells = Array.from(row.querySelectorAll('td.grid-cell'));
            const index = cells.indexOf(cell);
            let next = null;

            if (event.key === 'ArrowRight') { next = cells[index + 1]; }
            if (event.key === 'ArrowLeft') { next = cells[index - 1]; }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                const sibling = event.key === 'ArrowDown'
                    ? row.nextElementSibling
                    : row.previousElementSibling;
                const siblingCells = sibling ? Array.from(sibling.querySelectorAll('td.grid-cell')) : [];
                next = siblingCells[index] || null;
            }

            if (next) {
                event.preventDefault();
                next.focus();
                return;
            }

            if (event.key === 'Enter' && cell.classList.contains('is-editable')) {
                event.preventDefault();
                startEdit(cell);
            }
        });
    });

    grid.addEventListener('dblclick', (event) => {
        const cell = event.target.closest('td.grid-cell');
        if (!cell || cell.classList.contains('is-editing') || cell.classList.contains('is-editable')) {
            return;
        }
        copyCellValue(cell);
    });

    document.addEventListener('click', (event) => {
        if (columnsMenu && columnsMenu.open && !event.target.closest('#grid-columns')) {
            columnsMenu.open = false;
        }
    });

})();
