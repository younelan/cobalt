(function () {
    'use strict';

    const editor = document.getElementById('qb-sql-text');

    if (!editor) {
        return;
    }

    const dataNode = document.getElementById('qb-data');
    const schemaUrl = editor.dataset.schemaUrl;
    let tables = [];

    try {
        tables = JSON.parse(dataNode?.textContent || '{"tables":[]}').tables || [];
    } catch (ignored) {
        tables = [];
    }

    async function refreshSchema() {
        if (!schemaUrl) {
            return;
        }

        try {
            const response = await fetch(schemaUrl, {credentials: 'same-origin'});
            const payload = await response.json();

            if (Array.isArray(payload.tables) && payload.tables.length > 0) {
                tables = payload.tables;
            }
        } catch (ignored) {}
    }

    let menu = null;
    let items = [];
    let active = 0;
    let replaceStart = 0;
    let replaceEnd = 0;
    const keywords = [
        'SELECT', 'FROM', 'WHERE', 'JOIN', 'LEFT', 'RIGHT', 'INNER', 'OUTER', 'ON', 'AS',
        'AND', 'OR', 'NOT', 'NULL', 'IS', 'IN', 'LIKE', 'BETWEEN', 'ORDER', 'GROUP', 'BY',
        'HAVING', 'LIMIT', 'OFFSET', 'INSERT', 'INTO', 'VALUES', 'UPDATE', 'SET', 'DELETE',
        'CREATE', 'ALTER', 'DROP', 'TABLE', 'INDEX', 'VIEW', 'DISTINCT', 'UNION', 'CASE',
        'WHEN', 'THEN', 'ELSE', 'END', 'ASC', 'DESC', 'EXISTS', 'COUNT', 'SUM', 'AVG', 'MIN', 'MAX',
    ];
    const tableKeywords = new Set(['FROM', 'JOIN', 'UPDATE', 'INTO', 'TABLE']);
    const columnKeywords = new Set(['SELECT', 'WHERE', 'ON', 'AND', 'OR', 'BY', 'SET', 'HAVING', 'USING', 'VALUES']);
    const sqlWords = new Set(keywords);

    // ---- Syntax highlighting: a transparent textarea over a highlighted <pre> ----
    const wrap = editor ? editor.closest('.sql-editor-wrap') : null;
    const code = wrap ? wrap.querySelector('.sql-highlight code') : null;
    const highlightKeywords = 'ADD|ALL|ALTER|AND|AS|ASC|BETWEEN|BY|CASE|CREATE|CROSS|DELETE|DESC|DISTINCT|DROP|ELSE|END|EXISTS|FALSE|FROM|FULL|GROUP|HAVING|IN|INDEX|INNER|INSERT|INTO|IS|JOIN|LEFT|LIKE|LIMIT|NOT|NULL|OFFSET|ON|OR|ORDER|OUTER|PRIMARY|REFERENCES|RIGHT|SELECT|SET|TABLE|THEN|TRUE|UNION|UNIQUE|UPDATE|USING|VALUES|VIEW|WHEN|WHERE|WITH';

    function escapeHtml(text) {
        return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function highlight(text) {
        const pattern = new RegExp(
            "(--[^\\n]*|#[^\\n]*|\\/\\*[\\s\\S]*?\\*\\/)|('(?:''|\\\\.|[^'])*'|\"(?:\"\"|\\\\.|[^\"])*\")|\\b(" + highlightKeywords + ")\\b|\\b(\\d+(?:\\.\\d+)?)\\b|([=<>!+\\-*\\/%,;().]+)",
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

    function syncHighlight() {
        try {
            highlight(editor.value);
            const rendered = code.textContent || '';
            wrap.classList.toggle('is-highlighted', editor.value.trim() === '' || rendered.trim() !== '');
        } catch (error) {
            wrap.classList.remove('is-highlighted');
        }
    }

    if (editor && wrap && code && pre) {
        syncHighlight();
        editor.addEventListener('input', syncHighlight);
        editor.addEventListener('cobalt-sql-updated', syncHighlight);
        editor.addEventListener('scroll', () => {
            pre.scrollTop = editor.scrollTop;
            pre.scrollLeft = editor.scrollLeft;
        });
        window.addEventListener('resize', syncHighlight);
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
                document.getElementById('qb-run-sql')?.click();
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

    function context() {
        const value = editor.value;
        const caret = editor.selectionStart;

        if (editor.selectionEnd !== caret) {
            return null;
        }

        const before = value.slice(0, caret);
        const scan = scanBefore(before);

        if (scan.inside) {
            return null;
        }

        const prefixMatch = /([A-Za-z0-9_$]*)$/.exec(before);
        let prefix = prefixMatch ? prefixMatch[1] : '';
        let start = caret - prefix.length;
        const dot = /([A-Za-z0-9_$]+)\.\s*([A-Za-z0-9_$]*)$/.exec(before);
        const aliases = aliasMap(scanBefore(editor.value).clean);

        if (dot) {
            const relation = aliases.get(dot[1].toLowerCase()) || dot[1];
            const table = tables.find((candidate) => candidate.name.toLowerCase() === relation.toLowerCase());

            if (table) {
                return {kind: 'column', prefix: dot[2], start: caret - dot[2].length, table};
            }
        }

        const words = scan.clean.match(/[A-Za-z_][A-Za-z0-9_]*/g) || [];
        let lastIndex = words.length - 1;

        if (prefix !== '' && (words[lastIndex] || '').toLowerCase() === prefix.toLowerCase()) {
            lastIndex--;
        }

        const last = (words[lastIndex] || '').toUpperCase();

        if (tableKeywords.has(last)) {
            return {kind: 'table', prefix, start};
        }

        if (columnKeywords.has(last)) {
            return {kind: 'column', prefix, start, aliases};
        }

        return {kind: 'keyword', prefix, start};
    }

    function scanBefore(text) {
        let quote = null;
        let comment = null;
        let clean = '';
        let inside = false;

        for (let index = 0; index < text.length; index++) {
            const character = text[index];
            const next = text[index + 1] || '';

            if (comment === 'line') {
                clean += character === '\n' ? '\n' : ' ';
                if (character === '\n') {
                    comment = null;
                }
                continue;
            }

            if (comment === 'block') {
                clean += character === '\n' ? '\n' : ' ';
                if (character === '*' && next === '/') {
                    clean += ' ';
                    index++;
                    comment = null;
                }
                continue;
            }

            if (quote !== null) {
                clean += character === '\n' ? '\n' : ' ';

                if (character === '\\' && quote !== '`') {
                    if (index + 1 < text.length) {
                        clean += ' ';
                        index++;
                    }
                    continue;
                }

                if (character === quote) {
                    if (next === quote) {
                        clean += ' ';
                        index++;
                    } else {
                        quote = null;
                    }
                }
                continue;
            }

            if (character === '-' && next === '-') {
                comment = 'line';
                clean += '  ';
                index++;
                continue;
            }

            if (character === '#') {
                comment = 'line';
                clean += ' ';
                continue;
            }

            if (character === '/' && next === '*') {
                comment = 'block';
                clean += '  ';
                index++;
                continue;
            }

            if (character === "'" || character === '"' || character === '`') {
                quote = character;
                clean += ' ';
                continue;
            }

            clean += character;
        }

        inside = quote !== null || comment !== null;
        return {clean, inside};
    }

    function aliasMap(clean) {
        const aliases = new Map();
        const pattern = /\b(?:from|join|update|into)\s+([`"\[]?[A-Za-z0-9_.$]+[`"\]]?)(?:\s+(?:as\s+)?([A-Za-z_][A-Za-z0-9_]*))?/gi;
        let match;

        while ((match = pattern.exec(clean)) !== null) {
            const table = match[1].replace(/[`"\[\]]/g, '').split('.').pop();
            const alias = match[2] && !sqlWords.has(match[2].toUpperCase()) ? match[2] : table;
            aliases.set(alias.toLowerCase(), table);
            aliases.set(table.toLowerCase(), table);
        }

        return aliases;
    }

    function collect(kind, prefix, aliases, table) {
        const needle = prefix.toLowerCase();
        const suggestions = [];

        function add(label, insert, detail, type) {
            if (suggestions.some((item) => item.label.toLowerCase() === label.toLowerCase() && item.detail === detail)) {
                return;
            }

            if (needle !== '' && !label.toLowerCase().startsWith(needle)) {
                return;
            }

            suggestions.push({label, insert, detail, type});
        }

        if (kind === 'table') {
            tables.forEach((candidate) => add(candidate.name, candidate.name, '', 'table'));
        } else if (kind === 'column') {
            const chosen = table
                ? [table]
                : [...new Map(
                    [...(aliases ? aliases.values() : [])]
                        .map((name) => tables.find((candidate) => candidate.name.toLowerCase() === name.toLowerCase()))
                        .filter(Boolean)
                        .map((candidate) => [candidate.name, candidate]),
                ).values()];

            const pool = chosen.length > 0 ? chosen : (needle === '' ? [] : tables);

            pool.forEach((candidate) => {
                (candidate.columns || []).forEach((column) => {
                    add(column.name, column.name, candidate.name, 'column');
                });
            });

            if (pool.length === 0) {
                keywords.forEach((keyword) => add(keyword, keyword, '', 'keyword'));
            }
        } else {
            keywords.forEach((keyword) => add(keyword, keyword, '', 'keyword'));
        }

        return suggestions.slice(0, 60);
    }

    function show() {
        const state = context();

        if (!state) {
            hide();
            return;
        }

        items = collect(state.kind, state.prefix, state.aliases || null, state.table || null);

        if (items.length === 0) {
            hide();
            return;
        }

        replaceStart = state.start;
        replaceEnd = editor.selectionStart;
        active = 0;

        if (!menu) {
            menu = document.createElement('div');
            menu.className = 'sql-autocomplete';
            menu.setAttribute('role', 'listbox');
            wrap.append(menu);
            menu.addEventListener('mousedown', (event) => {
                event.preventDefault();
                const item = event.target.closest('[data-suggestion]');
                if (item) {
                    choose(Number(item.dataset.suggestion));
                }
            });
        }

        menu.replaceChildren();

        items.forEach((item, index) => {
            const option = document.createElement('button');
            option.type = 'button';
            option.className = 'sql-autocomplete__item' + (index === active ? ' is-active' : '');
            option.dataset.suggestion = String(index);
            option.setAttribute('role', 'option');
            const kind = document.createElement('span');
            kind.className = 'sql-autocomplete__kind';
            kind.textContent = item.type === 'table' ? 'T' : item.type === 'column' ? 'C' : 'K';
            const label = document.createElement('span');
            label.className = 'sql-autocomplete__label';
            label.textContent = item.label;
            const detail = document.createElement('span');
            detail.className = 'sql-autocomplete__detail';
            detail.textContent = item.detail;
            option.append(kind, label, detail);
            menu.append(option);
        });

        menu.hidden = false;
        position();
    }

    function hide() {
        if (menu) {
            menu.hidden = true;
        }
    }

    function choose(index) {
        const item = items[index];

        if (!item) {
            return;
        }

        editor.setRangeText(item.insert, replaceStart, replaceEnd, 'end');
        editor.dispatchEvent(new Event('input'));
        editor.focus();
        hide();
    }

    function position() {
        if (!menu) {
            return;
        }

        const style = getComputedStyle(editor);
        const before = editor.value.slice(0, replaceEnd);
        const lines = before.split('\n');
        const line = lines.length - 1;
        const column = lines[line].length;
        const lineHeight = parseFloat(style.lineHeight) || 21;
        const paddingTop = parseFloat(style.paddingTop) || 16;
        const paddingLeft = parseFloat(style.paddingLeft) || 18;
        const character = parseFloat(style.fontSize) * 0.61;
        const left = Math.max(4, paddingLeft + column * character - editor.scrollLeft);
        const top = paddingTop + (line + 1) * lineHeight - editor.scrollTop + 4;
        menu.style.left = Math.min(left, Math.max(4, editor.clientWidth - 260)) + 'px';
        menu.style.top = Math.max(4, top) + 'px';
    }

    function move(delta) {
        if (items.length === 0) {
            return;
        }

        active = (active + delta + items.length) % items.length;
        menu.querySelectorAll('.sql-autocomplete__item').forEach((item, index) => {
            item.classList.toggle('is-active', index === active);
        });
        menu.querySelector('.is-active')?.scrollIntoView({block: 'nearest'});
    }

    editor.addEventListener('input', show, true);
    editor.addEventListener('click', () => { if (menu && !menu.hidden) position(); });
    editor.addEventListener('scroll', () => { if (menu && !menu.hidden) position(); });
    editor.addEventListener('blur', () => setTimeout(hide, 120));
    editor.addEventListener('keydown', (event) => {
        if (event.ctrlKey && event.code === 'Space') {
            event.preventDefault();
            show();
            return;
        }

        if (!menu || menu.hidden) {
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            event.stopPropagation();
            move(1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            event.stopPropagation();
            move(-1);
        } else if (event.key === 'Enter' || event.key === 'Tab') {
            event.preventDefault();
            event.stopPropagation();
            choose(active);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            hide();
        }
    }, true);


    document.querySelectorAll('[data-qb-view="sql"]').forEach((tab) => {
        tab.addEventListener('click', refreshSchema);
    });
    refreshSchema();
})();
