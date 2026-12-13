(function () {
    'use strict';

    // ---- Syntax highlighting: a transparent textarea over a highlighted <pre> ----
    const editor = document.getElementById('sql');
    const wrap = editor ? editor.closest('.sql-editor-wrap') : null;
    const code = wrap ? wrap.querySelector('.sql-highlight code') : null;
    const keywords = 'ADD|ALL|ALTER|AND|AS|ASC|BETWEEN|BY|CASE|CREATE|CROSS|DELETE|DESC|DISTINCT|DROP|ELSE|END|EXISTS|FALSE|FROM|FULL|GROUP|HAVING|IN|INDEX|INNER|INSERT|INTO|IS|JOIN|LEFT|LIKE|LIMIT|NOT|NULL|OFFSET|ON|OR|ORDER|OUTER|PRIMARY|REFERENCES|RIGHT|SELECT|SET|TABLE|THEN|TRUE|UNION|UNIQUE|UPDATE|USING|VALUES|VIEW|WHEN|WHERE|WITH';

    function escapeHtml(text) {
        return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function highlight(text) {
        const pattern = new RegExp(
            "(--[^\\n]*|#[^\\n]*|\\/\\*[\\s\\S]*?\\*\\/)|('(?:''|\\\\.|[^'])*'|\"(?:\"\"|\\\\.|[^\"])*\")|\\b(" + keywords + ")\\b|\\b(\\d+(?:\\.\\d+)?)\\b|([=<>!+\\-*\\/%,;().]+)",
            'gi',
        );
        let output = '';
        let last = 0;
        let match;

        while ((match = pattern.exec(text)) !== null) {
            output += escapeHtml(text.slice(last, match.index));

            if (match[1]) {
                output += '<span class="tok-com">' + escapeHtml(match[1]) + '</span>';
            } else if (match[2]) {
                output += '<span class="tok-str">' + escapeHtml(match[2]) + '</span>';
            } else if (match[3]) {
                output += '<span class="tok-kw">' + escapeHtml(match[3]) + '</span>';
            } else if (match[4]) {
                output += '<span class="tok-num">' + escapeHtml(match[4]) + '</span>';
            } else {
                output += '<span class="tok-op">' + escapeHtml(match[5]) + '</span>';
            }

            last = pattern.lastIndex;
        }

        output += escapeHtml(text.slice(last));
        code.innerHTML = output + '\n';
        pre.scrollTop = editor.scrollTop;
        pre.scrollLeft = editor.scrollLeft;
    }

    const pre = wrap ? wrap.querySelector('.sql-highlight') : null;

    if (editor && wrap && code && pre) {
        wrap.classList.add('is-highlighted');
        highlight(editor.value);
        editor.addEventListener('input', () => highlight(editor.value));
        editor.addEventListener('scroll', () => {
            pre.scrollTop = editor.scrollTop;
            pre.scrollLeft = editor.scrollLeft;
        });
        window.addEventListener('resize', () => highlight(editor.value));
        editor.addEventListener('keydown', (event) => {
            if (event.key === 'Tab') {
                event.preventDefault();
                const start = editor.selectionStart;
                const end = editor.selectionEnd;
                editor.setRangeText('  ', start, end, 'end');
                editor.dispatchEvent(new Event('input'));
                return;
            }

            if ((event.metaKey || event.ctrlKey) && event.key === 'Enter') {
                event.preventDefault();
                editor.form.requestSubmit();
            }
        });
    }

    const builder = document.getElementById('sql-builder');
    if (builder && editor) {
        builder.addEventListener('click', (event) => {
            const sql = editor.value.trim();

            if (sql !== '') {
                event.preventDefault();
                location.href = builder.dataset.base + '?sql=' + encodeURIComponent(sql);
            }
        });
    }

    const last = document.getElementById('sql-last');
    if (last && editor) {
        last.addEventListener('click', () => {
            editor.value = last.dataset.last || '';
            editor.dispatchEvent(new Event('input'));
            editor.focus();
        });
    }

    // ---- Inline editing of simple single-table SELECT results ----
    const results = document.getElementById('sql-results');
    if (!results || !editor) {
        return;
    }

    const cellUrl = results.dataset.cellUrl;
    const csrf = results.dataset.csrf;

    if (!cellUrl) {
        return;
    }

    function toast(message, tone) {
        const element = document.createElement('div');
        element.className = 'toast toast--' + (tone || 'ok');
        element.textContent = message;
        document.body.appendChild(element);
        setTimeout(() => element.remove(), 3200);
    }

    async function post(url, data) {
        const body = new URLSearchParams();
        body.set('_token', csrf);
        Object.entries(data).forEach(([key, value]) => body.set(key, value));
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

        const editorBox = document.createElement('div');
        editorBox.className = 'cell-editor';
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
        } else if (family === 'date' && type === 'date') {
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

        const button = (label, title, handler, className) => {
            const element = document.createElement('button');
            element.type = 'button';
            element.className = 'mini-btn ' + (className || '');
            element.textContent = label;
            element.title = title;
            element.addEventListener('click', handler);
            return element;
        };

        actions.append(
            button('✓', __c('Save'), () => save(false, false), 'mini-btn--primary'),
            button('✕', __c('Cancel'), () => { cell.innerHTML = original; cell.classList.remove('is-editing'); }),
        );

        if (cell.dataset.nullable === '1') {
            actions.append(button(__c('NULL'), __c('Set NULL'), () => save(true, false)));
        }

        if (cell.dataset.hasDefault === '1') {
            actions.append(button(__c('DEF'), __c('Use default'), () => save(false, true)));
        }

        editorBox.append(field, actions, error);
        cell.append(editorBox);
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

    results.addEventListener('click', (event) => {
        const cell = event.target.closest('td.is-editable');
        if (cell && !cell.classList.contains('is-editing')) {
            startEdit(cell);
        }
    });
})();
