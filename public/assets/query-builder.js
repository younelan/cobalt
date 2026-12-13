(function () {
    'use strict';

    const root = document.getElementById('qb');
    const dataNode = document.getElementById('qb-data');

    if (!root || !dataNode) {
        return;
    }

    const data = JSON.parse(dataNode.textContent || '{"tables":[]}');
    const tables = data.tables || [];
    const selected = new Set();
    const fields = [];
    const list = document.getElementById('qb-table-list');
    const cards = document.getElementById('qb-cards');
    const edges = document.getElementById('qb-edges');
    const rows = document.getElementById('qb-rows');
    const empty = document.getElementById('qb-empty');
    const designView = document.getElementById('qb-design-view');
    const sqlView = document.getElementById('qb-sql-view');
    const datasheetView = document.getElementById('qb-datasheet-view');
    const sqlText = document.getElementById('qb-sql-text');
    const sqlError = document.getElementById('qb-sql-error');
    const errorBox = document.getElementById('qb-error');
    const results = document.getElementById('qb-results');
    const rowCount = document.getElementById('qb-row-count');
    const viewTabs = Array.from(document.querySelectorAll('[data-qb-view]'));
    const cardWidth = 210;
    const joinTypes = {};
    const savedKey = 'cobalt_query_builder_saved';
    let lastPayload = null;
    let currentView = 'design';
    let sqlDirty = false;
    let buildVersion = 0;

    const tableMap = {};
    tables.forEach((table) => { tableMap[table.name] = table; });

    function columnOptions() {
        const options = [];
        selected.forEach((name) => {
            const table = tableMap[name];
            (table?.columns || []).forEach((column) => {
                options.push({ table: name, column: column.name, label: name + '.' + column.name, type: column.type });
            });
        });
        return options;
    }

    function renderTables() {
        list.innerHTML = '';
        tables.forEach((table) => {
            const li = document.createElement('li');
            const label = document.createElement('label');
            label.className = 'checkline';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'checkbox';
            checkbox.checked = selected.has(table.name);
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) {
                    selected.add(table.name);
                } else {
                    selected.delete(table.name);
                    for (let i = fields.length - 1; i >= 0; i--) {
                        if (fields[i].table === table.name) {
                            fields.splice(i, 1);
                        }
                    }
                }
                renderAll();
            });
            const name = document.createElement('span');
            name.className = 'mono';
            name.textContent = table.name;
            const count = document.createElement('span');
            count.className = 'muted';
            count.textContent = (table.columns || []).length + ' ' + __c('columns');
            label.append(checkbox, name, count);
            li.append(label);
            list.append(li);
        });
    }

    function renderCanvas() {
        cards.innerHTML = '';
        empty.hidden = selected.size > 0;
        const positions = {};
        let index = 0;

        selected.forEach((name) => {
            const table = tableMap[name];
            const card = document.createElement('div');
            card.className = 'qb-card';
            card.style.left = (index * (cardWidth + 50)) + 'px';
            card.style.top = '20px';
            positions[name] = { x: index * (cardWidth + 50), y: 20 };

            const head = document.createElement('div');
            head.className = 'qb-card__head';
            head.textContent = name;
            card.append(head);

            (table?.columns || []).forEach((column) => {
                const row = document.createElement('button');
                row.type = 'button';
                row.className = 'qb-column' + (column.pk ? ' is-pk' : '');
                const label = document.createElement('span');
                label.className = 'mono';
                label.textContent = column.name;
                const type = document.createElement('span');
                type.className = 'qb-column__type';
                type.textContent = column.type;
                const add = document.createElement('span');
                add.className = 'qb-column__add';
                add.textContent = '＋';
                row.append(label, type, add);
                row.addEventListener('click', () => addField({ table: name, column: column.name, sort: '', show: true, criteria: '' }));
                row.draggable = true;
                row.addEventListener('dragstart', (event) => {
                    event.dataTransfer.effectAllowed = 'copy';
                    event.dataTransfer.setData('application/x-cobalt-field', JSON.stringify({ table: name, column: column.name }));
                });
                card.append(row);
            });

            cards.append(card);
            index++;
        });

        const canvas = document.getElementById('qb-canvas');
        canvas.style.height = (selected.size > 0 ? Math.max(220, cards.offsetHeight + 40) : 120) + 'px';
        drawJoins(positions);
    }

    function drawJoins(positions) {
        edges.innerHTML = '';
        edges.setAttribute('width', String(Math.max(600, selected.size * (cardWidth + 50) + 200)));
        edges.setAttribute('height', '240');
        selected.forEach((name) => {
            const table = tableMap[name];

            (table?.fks || []).forEach((fk) => {
                if (!selected.has(fk.to) || !positions[name] || !positions[fk.to]) {
                    return;
                }
                const from = positions[name];
                const to = positions[fk.to];
                const x1 = from.x + cardWidth;
                const y1 = from.y + 40;
                const x2 = to.x;
                const y2 = to.y + 40;
                const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                path.setAttribute('d', 'M ' + x1 + ' ' + y1 + ' C ' + (x1 + 70) + ' ' + y1 + ', ' + (x2 - 70) + ' ' + y2 + ', ' + x2 + ' ' + y2);
                path.setAttribute('class', 'qb-edge');
                edges.append(path);
            });
        });
    }

    function addField(field) {
        fields.push(field);
        renderRows();
    }

    function renderRows() {
        rows.innerHTML = '';
        const options = columnOptions();

        fields.forEach((field, index) => {
            const tr = document.createElement('tr');

            const fieldCell = document.createElement('td');
            const select = document.createElement('select');
            select.className = 'select select--sm';
            options.forEach((option) => {
                const choice = document.createElement('option');
                choice.value = option.table + '.' + option.column;
                choice.textContent = option.label;
                choice.selected = option.table === field.table && option.column === field.column;
                select.append(choice);
            });
            select.addEventListener('change', () => {
                const [tableName, ...rest] = select.value.split('.');
                field.table = tableName;
                field.column = rest.join('.');
            });
            fieldCell.append(select);

            const aggregateCell = document.createElement('td');
            const aggregate = document.createElement('select');
            aggregate.className = 'select select--sm';
            [['', '—'], ['COUNT', 'COUNT'], ['SUM', 'SUM'], ['AVG', 'AVG'], ['MIN', 'MIN'], ['MAX', 'MAX']].forEach(([value, label]) => {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = label;
                option.selected = (field.aggregate || '') === value;
                aggregate.append(option);
            });
            aggregate.addEventListener('change', () => { field.aggregate = aggregate.value; });
            aggregateCell.append(aggregate);

            const sortCell = document.createElement('td');
            const sort = document.createElement('select');
            sort.className = 'select select--sm';
            [['', '—'], ['asc', 'ASC'], ['desc', 'DESC']].forEach(([value, label]) => {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = label;
                option.selected = field.sort === value;
                sort.append(option);
            });
            sort.addEventListener('change', () => { field.sort = sort.value; });
            sortCell.append(sort);

            const showCell = document.createElement('td');
            const show = document.createElement('input');
            show.type = 'checkbox';
            show.className = 'checkbox';
            show.checked = field.show;
            show.addEventListener('change', () => { field.show = show.checked; });
            showCell.append(show);

            const criteriaCell = document.createElement('td');
            const criteria = document.createElement('input');
            criteria.className = 'input input--sm';
            criteria.placeholder = "> 5 or LIKE '%x%'";
            criteria.value = field.criteria;
            criteria.addEventListener('input', () => { field.criteria = criteria.value; });
            criteriaCell.append(criteria);

            const removeCell = document.createElement('td');
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'icon-btn icon-btn--danger';
            remove.textContent = '✕';
            remove.addEventListener('click', () => { fields.splice(index, 1); renderRows(); });
            removeCell.append(remove);

            tr.append(fieldCell, aggregateCell, sortCell, showCell, criteriaCell, removeCell);
            rows.append(tr);
        });

        if (fields.length === 0) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 6;
            td.className = 'empty';
            td.textContent = __c('Click a column in a table above, or press Add field.');
            tr.append(td);
            rows.append(tr);
        }
    }

    function computeJoins() {
        const joins = [];

        selected.forEach((name) => {
            const table = tableMap[name];

            (table?.fks || []).forEach((fk) => {
                if (!selected.has(fk.to)) {
                    return;
                }

                const key = name + '|' + fk.name + '|' + fk.to;
                joins.push({
                    key: key,
                    from: name,
                    columns: fk.columns,
                    to: fk.to,
                    toColumns: fk.toColumns,
                    type: joinTypes[key] || 'INNER',
                });
            });
        });

        return joins;
    }

    function renderJoins() {
        const container = document.getElementById('qb-joins');
        if (!container) {
            return;
        }

        container.innerHTML = '';
        const joins = computeJoins();

        if (joins.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'empty';
            empty.textContent = selected.size > 1
                ? __c('No foreign key between the selected tables: they will be combined with CROSS JOIN.')
                : __c('Select more than one related table to see joins.');
            container.append(empty);
            return;
        }

        joins.forEach((join) => {
            const row = document.createElement('div');
            row.className = 'qb-join';
            const label = document.createElement('span');
            label.className = 'mono';
            label.textContent = join.from + ' (' + join.columns.join(', ') + ') → ' + join.to + ' (' + join.toColumns.join(', ') + ')';
            const type = document.createElement('select');
            type.className = 'select select--sm';
            ['INNER', 'LEFT', 'RIGHT'].forEach((value) => {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = value + ' JOIN';
                option.selected = join.type === value;
                type.append(option);
            });
            type.addEventListener('change', () => {
                joinTypes[join.key] = type.value;
            });
            row.append(label, type);
            container.append(row);
        });
    }

    function renderAll() {
        renderTables();
        renderCanvas();
        renderJoins();
        renderRows();
    }

    function buildPayload() {
        const body = new URLSearchParams();
        body.set('_token', root.dataset.csrf);
        selected.forEach((name) => body.append('tables[]', name));
        fields.forEach((field, index) => {
            body.set('fields[' + index + '][table]', field.table);
            body.set('fields[' + index + '][column]', field.column);
            body.set('fields[' + index + '][sort]', field.sort || '');
            body.set('fields[' + index + '][criteria]', field.criteria || '');
            body.set('fields[' + index + '][aggregate]', field.aggregate || '');
            if (field.show) {
                body.set('fields[' + index + '][show]', '1');
            }
        });
        computeJoins().forEach((join, index) => {
            body.set('joins[' + index + '][from]', join.from);
            body.set('joins[' + index + '][to]', join.to);
            body.set('joins[' + index + '][type]', join.type);
            join.columns.forEach((column) => body.append('joins[' + index + '][columns][]', column));
            join.toColumns.forEach((column) => body.append('joins[' + index + '][toColumns][]', column));
        });
        body.set('distinct', document.getElementById('qb-distinct').checked ? '1' : '');
        body.set('match', document.getElementById('qb-match').value);
        body.set('limit', document.getElementById('qb-limit').value || '500');
        return body;
    }

    async function postJson(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'fetch' },
            body,
        });

        try {
            return await response.json();
        } catch (error) {
            return { ok: false, message: __c('Unexpected response from the server.') };
        }
    }

    function showView(view) {
        currentView = view;
        designView.hidden = view !== 'design';
        sqlView.hidden = view !== 'sql';
        datasheetView.hidden = view !== 'datasheet';

        viewTabs.forEach((tab) => {
            const active = tab.dataset.qbView === view;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        if (view === 'sql' && !sqlDirty) {
            buildSql();
        }
    }

    async function buildSql() {
        const version = ++buildVersion;

        if (selected.size === 0) {
            sqlError.textContent = __c('Choose at least one table.');
            sqlError.hidden = false;
            return;
        }

        const payload = await postJson(root.dataset.buildUrl, buildPayload());

        if (version !== buildVersion) {
            return;
        }

        sqlError.hidden = true;

        if (!payload.ok) {
            sqlError.textContent = payload.message || __c('Query failed.');
            sqlError.hidden = false;
            return;
        }

        sqlText.value = payload.sql || '';
        sqlDirty = false;
    }

    function showError(message) {
        errorBox.textContent = message || __c('Query failed.');
        errorBox.hidden = false;
    }

    function renderResult(payload) {
        lastPayload = payload;
        errorBox.hidden = true;
        const exportButton = document.getElementById('qb-export');
        if (exportButton) {
            exportButton.hidden = !payload.ok;
        }

        if (!payload.ok) {
            showError(payload.message);
            results.innerHTML = '';
            rowCount.hidden = true;
            return;
        }

        const table = document.createElement('table');
        table.className = 'table table--tight';
        const thead = document.createElement('thead');
        const headRow = document.createElement('tr');
        payload.columns.forEach((column) => {
            const th = document.createElement('th');
            th.textContent = column;
            headRow.append(th);
        });
        thead.append(headRow);
        table.append(thead);
        const tbody = document.createElement('tbody');

        if (payload.rows.length === 0) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = Math.max(1, payload.columns.length);
            td.className = 'empty';
            td.textContent = __c('No rows.');
            tr.append(td);
            tbody.append(tr);
        }

        payload.rows.forEach((row) => {
            const tr = document.createElement('tr');
            payload.columns.forEach((column) => {
                const td = document.createElement('td');
                const value = row[column];
                td.textContent = value === null ? __c('NULL') : String(value);
                td.className = value === null ? 'cell--null' : '';
                tr.append(td);
            });
            tbody.append(tr);
        });
        table.append(tbody);
        results.innerHTML = '';
        results.append(table);
        rowCount.textContent = payload.rows.length + ' ' + __c('rows') + (payload.truncated ? ' · ' + __c('Showing the first 500 rows.') : '');
        rowCount.hidden = false;
    }

    async function runDesign() {
        const payload = await postJson(root.dataset.runUrl, buildPayload());

        if (payload.sql) {
            sqlText.value = payload.sql;
            sqlDirty = false;
        }

        showView('datasheet');
        renderResult(payload);
    }

    async function runSql() {
        const body = new URLSearchParams();
        body.set('_token', root.dataset.csrf);
        body.set('sql', sqlText.value);
        const payload = await postJson(root.dataset.runSqlUrl, body);
        sqlError.hidden = true;

        if (!payload.ok) {
            sqlError.textContent = payload.message || __c('Query failed.');
            sqlError.hidden = false;
            showView('sql');
            return;
        }

        showView('datasheet');
        renderResult(payload);
    }

    async function applySqlToDesign() {
        const body = new URLSearchParams();
        body.set('_token', root.dataset.csrf);
        body.set('sql', sqlText.value);
        const payload = await postJson(root.dataset.parseUrl, body);
        sqlError.hidden = true;

        if (!payload.ok) {
            sqlError.textContent = payload.message || __c('Query failed.');
            sqlError.hidden = false;
            return;
        }

        const spec = payload.spec || {};
        selected.clear();
        (spec.tables || []).forEach((table) => selected.add(table));
        fields.length = 0;
        (spec.fields || []).forEach((field) => fields.push({
            table: field.table,
            column: field.column,
            aggregate: field.aggregate || '',
            show: Boolean(field.show),
            sort: field.sort || '',
            criteria: field.criteria || '',
        }));
        Object.keys(joinTypes).forEach((key) => { delete joinTypes[key]; });
        (spec.joins || []).forEach((join) => {
            if (join.key) {
                joinTypes[join.key] = join.type || 'INNER';
            }
        });
        document.getElementById('qb-match').value = spec.match || 'all';
        document.getElementById('qb-limit').value = spec.limit || '500';
        document.getElementById('qb-distinct').checked = Boolean(spec.distinct);
        sqlDirty = false;
        renderAll();
        showView('design');
    }

    function savedQueries() {
        try {
            return JSON.parse(localStorage.getItem(savedKey) || '[]');
        } catch (error) {
            return [];
        }
    }

    function renderSaved() {
        const select = document.getElementById('qb-saved');
        if (!select) {
            return;
        }
        const current = select.value;
        select.innerHTML = '<option value="">' + __c('Saved queries') + '</option>';
        savedQueries().forEach((query) => {
            const option = document.createElement('option');
            option.value = query.name;
            option.textContent = query.name;
            select.append(option);
        });
        if (current) {
            select.value = current;
        }
    }

    function snapshot() {
        return {
            selected: Array.from(selected),
            fields: fields.map((field) => ({ ...field })),
            joins: { ...joinTypes },
            match: document.getElementById('qb-match').value,
            limit: document.getElementById('qb-limit').value,
            distinct: document.getElementById('qb-distinct').checked,
        };
    }

    document.getElementById('qb-save')?.addEventListener('click', () => {
        const name = prompt(__c('Query name'));
        if (!name) {
            return;
        }
        const queries = savedQueries().filter((query) => query.name !== name);
        queries.push({ name: name, ...snapshot() });
        localStorage.setItem(savedKey, JSON.stringify(queries));
        renderSaved();
    });

    document.getElementById('qb-load')?.addEventListener('click', () => {
        const name = document.getElementById('qb-saved').value;
        const query = savedQueries().find((entry) => entry.name === name);
        if (!query) {
            return;
        }
        selected.clear();
        query.selected.forEach((table) => selected.add(table));
        fields.length = 0;
        query.fields.forEach((field) => fields.push({ aggregate: '', ...field }));
        Object.keys(joinTypes).forEach((key) => { delete joinTypes[key]; });
        Object.assign(joinTypes, query.joins || {});
        document.getElementById('qb-match').value = query.match || 'all';
        document.getElementById('qb-limit').value = query.limit || '500';
        document.getElementById('qb-distinct').checked = Boolean(query.distinct);
        renderAll();
    });

    document.getElementById('qb-delete-query')?.addEventListener('click', () => {
        const name = document.getElementById('qb-saved').value;
        if (!name) {
            return;
        }
        localStorage.setItem(savedKey, JSON.stringify(savedQueries().filter((query) => query.name !== name)));
        renderSaved();
    });

    document.getElementById('qb-copy')?.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(sqlText.value || '');
        } catch (ignored) {}
    });

    document.getElementById('qb-export')?.addEventListener('click', () => {
        if (!lastPayload?.ok) {
            return;
        }
        const escape = (value) => '"' + String(value === null ? '' : value).replace(/"/g, '""') + '"';
        const lines = [lastPayload.columns.map(escape).join(',')];
        lastPayload.rows.forEach((row) => {
            lines.push(lastPayload.columns.map((column) => escape(row[column])).join(','));
        });
        const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'query.csv';
        link.click();
        URL.revokeObjectURL(link.href);
    });

    document.getElementById('qb-add-field')?.addEventListener('click', () => {
        const options = columnOptions();
        if (options.length === 0) {
            return;
        }
        addField({ table: options[0].table, column: options[0].column, sort: '', show: true, criteria: '' });
    });

    const gridPanel = document.querySelector('.qb-grid-panel');
    gridPanel?.addEventListener('dragover', (event) => {
        if (event.dataTransfer.types.includes('application/x-cobalt-field')) {
            event.preventDefault();
            event.dataTransfer.dropEffect = 'copy';
        }
    });
    gridPanel?.addEventListener('drop', (event) => {
        const raw = event.dataTransfer.getData('application/x-cobalt-field');
        if (!raw) {
            return;
        }
        event.preventDefault();
        try {
            const field = JSON.parse(raw);
            addField({ table: field.table, column: field.column, sort: '', show: true, criteria: '' });
        } catch (ignored) {}
    });

    document.getElementById('qb-run')?.addEventListener('click', runDesign);
    document.getElementById('qb-run-datasheet')?.addEventListener('click', runDesign);
    document.getElementById('qb-run-sql')?.addEventListener('click', runSql);
    document.getElementById('qb-refresh-sql')?.addEventListener('click', buildSql);
    document.getElementById('qb-apply-sql')?.addEventListener('click', applySqlToDesign);
    sqlText?.addEventListener('input', () => { sqlDirty = true; buildVersion++; sqlError.hidden = true; });
    viewTabs.forEach((tab) => tab.addEventListener('click', () => showView(tab.dataset.qbView)));
    showView('design');
    renderSaved();
    renderAll();
})();
