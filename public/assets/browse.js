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
})();
