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
    const customJoins = [];
    const removedAutoJoins = [];
    const list = document.getElementById('qb-table-list');
    const picker = document.getElementById('qb-table-select');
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
    const sqlSets = document.getElementById('qb-sql-sets');
    const typeSelect = document.getElementById('qb-query-type');
    const viewTabs = Array.from(document.querySelectorAll('[data-qb-view]'));
    const tabsBar = viewTabs[0]?.parentElement || null;
    const actionView = document.getElementById('qb-action-view');
    const actionTable = document.getElementById('qb-action-table');
    const actionTitle = document.getElementById('qb-action-title');
    const actionHelp = document.getElementById('qb-action-help');
    const actionValuesBlock = document.getElementById('qb-action-values-block');
    const actionValuesTitle = document.getElementById('qb-action-values-title');
    const actionValues = document.getElementById('qb-action-values');
    const actionWhereBlock = document.getElementById('qb-action-where-block');
    const actionWhere = document.getElementById('qb-action-where');
    const actionMatch = document.getElementById('qb-action-match');
    const actionNowhere = document.getElementById('qb-action-nowhere');
    const actionSql = document.getElementById('qb-action-sql');
    const actionMatchedNode = document.getElementById('qb-action-matched');
    const actionError = document.getElementById('qb-action-error');
    const actionResult = document.getElementById('qb-action-result');
    const actionConfirmWrap = document.getElementById('qb-action-confirm-wrap');
    const actionConfirm = document.getElementById('qb-action-confirm');
    const actionAllWrap = document.getElementById('qb-action-all-wrap');
    const actionAll = document.getElementById('qb-action-all');
    const actionRun = document.getElementById('qb-action-run');
    let actionType = 'select';
    let actionValuesState = [];
    let actionWhereState = [];
    let actionPreviewed = false;
    let actionRequiresAll = false;
    let actionMatched = null;
    const cardWidth = 210;
    const joinTypes = {};
    const savedKey = 'cobalt_query_builder_saved';
    const joinDialog = document.getElementById('qb-join-dialog');
    const joinSummary = document.getElementById('qb-join-summary');
    const joinTarget = document.getElementById('qb-join-target');
    let pendingJoin = null;
    let lastPayload = null;
    let currentView = 'design';
    let sqlDirty = false;
    let buildVersion = 0;
    let designRevision = 0;
    let builtRevision = -1;

    const tableMap = {};
    tables.forEach((table) => {
        tableMap[table.name] = { ...table, tableName: table.name };
    });

    function toast(message, tone) {
        const element = document.createElement('div');
        element.className = 'toast toast--' + (tone || 'ok');
        element.textContent = message;
        document.body.appendChild(element);
        setTimeout(() => element.remove(), 3200);
    }

    function ensureBase(baseName) {
        if (!tableMap[baseName]) {
            const base = tables.find((table) => table.name === baseName);
            tableMap[baseName] = { ...base, name: baseName, tableName: baseName };
        }
    }

    function makeAlias(baseName) {
        let index = 2;
        let alias = baseName + '_' + index;

        while (tableMap[alias] || selected.has(alias)) {
            index++;
            alias = baseName + '_' + index;
        }

        const base = tables.find((table) => table.name === baseName);
        tableMap[alias] = { ...base, name: alias, tableName: baseName };

        return alias;
    }

    function selectedAliasesFor(baseName) {
        return Array.from(selected).filter((alias) => tableMap[alias]?.tableName === baseName);
    }

    function moveTable(alias, delta) {
        const order = Array.from(selected);
        const index = order.indexOf(alias);
        const target = index + delta;

        if (index < 0 || target < 0 || target >= order.length) {
            return;
        }

        [order[index], order[target]] = [order[target], order[index]];
        selected.clear();
        order.forEach((name) => selected.add(name));
        renderAll();
    }

    function removeAlias(alias) {
        selected.delete(alias);
        fields.splice(0, fields.length, ...fields.filter((field) => field.table !== alias));

        for (let index = customJoins.length - 1; index >= 0; index--) {
            if (customJoins[index].from === alias || customJoins[index].to === alias) {
                delete joinTypes[customJoins[index].key];
                customJoins.splice(index, 1);
            }
        }

        for (let index = removedAutoJoins.length - 1; index >= 0; index--) {
            if (removedAutoJoins[index].to === alias) {
                removedAutoJoins.splice(index, 1);
            }
        }

        delete tableMap[alias];
    }

    function addDuplicate(baseName) {
        ensureBase(baseName);

        if (selectedAliasesFor(baseName).length === 0) {
            selected.add(baseName);
        }

        const alias = makeAlias(baseName);
        selected.add(alias);
        renderAll();
        return alias;
    }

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

        if (selected.size === 0) {
            const empty = document.createElement('p');
            empty.className = 'hint';
            empty.textContent = __c('No tables selected yet.');
            list.append(empty);
        }

        selected.forEach((alias) => {
            const table = tableMap[alias];

            if (!table) {
                return;
            }

            const row = document.createElement('div');
            row.className = 'qb-selected-table';
            const name = document.createElement('span');
            name.className = 'qb-selected-table__name mono';
            name.textContent = alias;
            const base = document.createElement('span');
            base.className = 'qb-selected-table__base muted';
            base.textContent = alias === table.tableName ? '' : table.tableName;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'qb-selected-table__remove';
            remove.title = __c('Remove table');
            remove.setAttribute('aria-label', __c('Remove table'));
            remove.textContent = '×';
            remove.addEventListener('click', () => {
                removeAlias(alias);
                renderAll();
            });
            row.append(name, base, remove);
            list.append(row);
        });

        const current = picker.value;
        picker.innerHTML = '';
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = __c('Add a table…');
        picker.append(placeholder);

        tables.forEach((table) => {
            const option = document.createElement('option');
            option.value = table.name;
            const count = selectedAliasesFor(table.name).length;
            option.textContent = table.name + (count > 0 ? ' (' + count + ')' : '');
            picker.append(option);
        });

        picker.value = current && tables.some((table) => table.name === current) ? current : '';
    }

    function addTable(baseName) {
        ensureBase(baseName);

        if (selectedAliasesFor(baseName).length === 0) {
            selected.add(baseName);
        } else {
            selected.add(makeAlias(baseName));
        }

        picker.value = '';
        renderAll();
    }

    function renderCanvas() {
        cards.innerHTML = '';
        empty.hidden = selected.size > 0;
        const positions = {};
        let index = 0;
        let maxCardHeight = 0;

        selected.forEach((name) => {
            const table = tableMap[name];
            const card = document.createElement('div');
            card.className = 'qb-card';
            card.dataset.table = name;
            card.style.left = (index * (cardWidth + 50)) + 'px';
            card.style.top = '20px';
            positions[name] = { x: index * (cardWidth + 50), y: 20 };

            const head = document.createElement('div');
            head.className = 'qb-card__head';
            const title = document.createElement('span');
            title.className = 'qb-card__title';
            title.textContent = name === table.tableName ? name : name + ' · ' + table.tableName;
            const duplicate = document.createElement('button');
            duplicate.type = 'button';
            duplicate.className = 'qb-card__duplicate';
            duplicate.title = __c('Duplicate table');
            duplicate.setAttribute('aria-label', __c('Duplicate table'));
            duplicate.textContent = '＋';
            duplicate.addEventListener('click', (event) => {
                event.stopPropagation();
                addDuplicate(table.tableName);
            });

            const left = document.createElement('button');
            left.type = 'button';
            left.className = 'qb-card__move';
            left.title = __c('Move table left');
            left.setAttribute('aria-label', __c('Move table left'));
            left.textContent = '‹';
            left.disabled = index === 0;
            left.addEventListener('click', (event) => {
                event.stopPropagation();
                moveTable(name, -1);
            });

            const right = document.createElement('button');
            right.type = 'button';
            right.className = 'qb-card__move';
            right.title = __c('Move table right');
            right.setAttribute('aria-label', __c('Move table right'));
            right.textContent = '›';
            right.disabled = index === selected.size - 1;
            right.addEventListener('click', (event) => {
                event.stopPropagation();
                moveTable(name, 1);
            });

            const controls = [left, right];

            if (name !== table.tableName) {
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'qb-card__remove';
                remove.title = __c('Remove table copy');
                remove.setAttribute('aria-label', __c('Remove table copy'));
                remove.textContent = '×';
                remove.addEventListener('click', (event) => {
                    event.stopPropagation();
                    removeAlias(name);
                    renderAll();
                });
                controls.push(remove);
            }

            head.append(title, ...controls, duplicate);
            card.append(head);

            (table?.columns || []).forEach((column) => {
                const row = document.createElement('button');
                row.type = 'button';
                row.className = 'qb-column' + (column.pk ? ' is-pk' : '');
                row.dataset.table = name;
                row.dataset.column = column.name;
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
                    event.dataTransfer.effectAllowed = 'all';
                    event.dataTransfer.setData('application/x-cobalt-field', JSON.stringify({ table: name, column: column.name }));
                });
                row.addEventListener('dragover', (event) => {
                    if (event.dataTransfer.types.includes('application/x-cobalt-field')) {
                        event.preventDefault();
                        event.dataTransfer.dropEffect = 'link';
                    }
                });
                row.addEventListener('drop', (event) => {
                    const raw = event.dataTransfer.getData('application/x-cobalt-field');
                    if (!raw) {
                        return;
                    }
                    event.preventDefault();
                    try {
                        const source = JSON.parse(raw);
                        event.stopPropagation();
                        if (source.table !== name) {
                            openJoinDialog(source, { table: name, column: column.name });
                        } else {
                            toast(__c('Duplicate the table to join it to itself.'), 'error');
                        }
                    } catch (ignored) {}
                });
                card.append(row);
            });

            card.addEventListener('dragover', (event) => {
                if (event.target.closest('.qb-column')) {
                    return;
                }
                if (event.dataTransfer.types.includes('application/x-cobalt-field')) {
                    event.preventDefault();
                    event.dataTransfer.dropEffect = 'link';
                }
            });
            card.addEventListener('drop', (event) => {
                if (event.target.closest('.qb-column')) {
                    return;
                }
                const raw = event.dataTransfer.getData('application/x-cobalt-field');
                if (!raw) {
                    return;
                }
                event.preventDefault();
                try {
                    const source = JSON.parse(raw);
                    if (source.table !== name) {
                        openJoinDialog(source, {table: name, column: (table?.columns?.[0]?.name) || ''});
                    }
                } catch (ignored) {}
            });

            cards.append(card);
            maxCardHeight = Math.max(maxCardHeight, card.offsetHeight);
            index++;
        });

        const canvas = document.getElementById('qb-canvas');
        canvas.style.height = (selected.size > 0 ? Math.max(220, maxCardHeight + 60) : 120) + 'px';
        drawJoins(positions);
    }

    function fieldPoint(alias, column) {
        const card = Array.from(cards.children).find((element) => element.dataset.table === alias);
        if (!card) {
            return null;
        }

        const row = Array.from(card.querySelectorAll('.qb-column')).find((element) => element.dataset.column === column);
        if (!row) {
            return null;
        }

        const canvas = document.getElementById('qb-canvas');
        const canvasRect = canvas.getBoundingClientRect();
        const cardRect = card.getBoundingClientRect();
        const rowRect = row.getBoundingClientRect();

        return {
            left: cardRect.left - canvasRect.left,
            right: cardRect.right - canvasRect.left,
            y: rowRect.top - canvasRect.top + rowRect.height / 2,
        };
    }

    function drawJoins(positions) {
        edges.innerHTML = '';
        const joins = computeJoins();
        const canvas = document.getElementById('qb-canvas');
        edges.setAttribute('width', String(Math.max(600, canvas.scrollWidth)));
        edges.setAttribute('height', String(Math.max(240, canvas.scrollHeight)));

        joins.forEach((join) => {
            if (!positions[join.from] || !positions[join.to]) {
                return;
            }

            join.columns.forEach((column, index) => {
                const targetColumn = join.toColumns[index];
                if (!targetColumn) {
                    return;
                }

                const source = fieldPoint(join.from, column);
                const target = fieldPoint(join.to, targetColumn);
                if (!source || !target) {
                    return;
                }

                const rightward = positions[join.to].x > positions[join.from].x;
                const x1 = rightward ? source.right : source.left;
                const x2 = rightward ? target.left : target.right;
                const y1 = source.y;
                const y2 = target.y;
                const bend = Math.max(36, Math.abs(x2 - x1) / 2);

                const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                path.setAttribute('d', 'M ' + x1 + ' ' + y1 + ' C ' + (rightward ? x1 + bend : x1 - bend) + ' ' + y1 + ', ' + (rightward ? x2 - bend : x2 + bend) + ' ' + y2 + ', ' + x2 + ' ' + y2);
                path.setAttribute('class', 'qb-edge');
                edges.append(path);
            });
        });
    }

    function addField(field) {
        fields.push(field);
        designRevision++;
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
                designRevision++;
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
            aggregate.addEventListener('change', () => { field.aggregate = aggregate.value; designRevision++; });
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
            sort.addEventListener('change', () => { field.sort = sort.value; designRevision++; });
            sortCell.append(sort);

            const showCell = document.createElement('td');
            const show = document.createElement('input');
            show.type = 'checkbox';
            show.className = 'checkbox';
            show.checked = field.show;
            show.addEventListener('change', () => { field.show = show.checked; designRevision++; });
            showCell.append(show);

            const criteriaCell = document.createElement('td');
            const criteria = document.createElement('input');
            criteria.className = 'input input--sm';
            criteria.placeholder = "> 5 or LIKE '%x%'";
            criteria.value = field.criteria;
            criteria.addEventListener('input', () => { field.criteria = criteria.value; designRevision++; });
            criteriaCell.append(criteria);

            const removeCell = document.createElement('td');
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'icon-btn icon-btn--danger';
            remove.textContent = '✕';
            remove.addEventListener('click', () => { fields.splice(index, 1); designRevision++; renderRows(); });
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
        const customPairs = new Set();
        customJoins.forEach((join) => {
            customPairs.add(join.from + '|' + join.to);
            customPairs.add(join.to + '|' + join.from);
            joins.push({ ...join, type: joinTypes[join.key] || join.type || 'INNER' });
        });

        selected.forEach((name) => {
            const table = tableMap[name];

            (table?.fks || []).forEach((fk) => {
                const target = selectedAliasesFor(fk.to).find((alias) => alias !== name);

                if (!target || customPairs.has(name + '|' + target)) {
                    return;
                }

                const key = name + '|' + fk.name + '|' + target;

                if (removedAutoJoins.some((removed) => removed.key === key)) {
                    return;
                }

                joins.push({
                    key: key,
                    from: name,
                    columns: fk.columns,
                    to: target,
                    toColumns: fk.toColumns,
                    type: joinTypes[key] || 'INNER',
                });
            });
        });

        return joins;
    }

    function openJoinDialog(source, target) {
        if (!source?.table || !source?.column || !target?.table || !target?.column || source.table === target.table) {
            return;
        }

        const table = tableMap[target.table];

        if (!table) {
            return;
        }

        pendingJoin = { source: source, targetTable: target.table };
        joinTarget.innerHTML = '';
        (table.columns || []).forEach((column) => {
            const option = document.createElement('option');
            option.value = column.name;
            option.textContent = column.name;
            option.selected = column.name === target.column;
            joinTarget.append(option);
        });

        if (joinTarget.options.length === 0) {
            return;
        }

        joinSummary.textContent = source.table + '.' + source.column + ' → ' + target.table + '.' + joinTarget.value;
        joinTarget.onchange = () => {
            joinSummary.textContent = source.table + '.' + source.column + ' → ' + target.table + '.' + joinTarget.value;
        };
        joinDialog.hidden = false;
        joinDialog.querySelector('[data-join-type]')?.focus();
    }

    function closeJoinDialog() {
        joinDialog.hidden = true;
        pendingJoin = null;
    }

    function confirmJoin(type) {
        if (!pendingJoin || !joinTarget.value) {
            return;
        }

        addCustomJoin(pendingJoin.source, {table: pendingJoin.targetTable, column: joinTarget.value}, type);
        closeJoinDialog();
    }

    function addCustomJoin(source, target, type) {
        if (!source?.table || !source?.column || !target?.table || !target?.column || source.table === target.table) {
            return;
        }

        const key = 'custom|' + source.table + '|' + source.column + '|' + target.table + '|' + target.column;

        if (customJoins.some((join) => (
            (join.from === source.table && join.to === target.table)
            || (join.from === target.table && join.to === source.table)
        ))) {
            return;
        }

        customJoins.push({
            from: source.table,
            columns: [source.column],
            to: target.table,
            toColumns: [target.column],
            type: type || 'INNER',
            key: key,
        });
        joinTypes[key] = type || 'INNER';
        renderAll();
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
                designRevision++;
            });
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'qb-join-remove';
            remove.title = __c('Remove join');
            remove.setAttribute('aria-label', __c('Remove join'));
            remove.textContent = '×';
            remove.addEventListener('click', () => removeJoin(join));
            row.append(label, type, remove);
            container.append(row);
        });
    }

    function removeJoin(join) {
        if (join.key.startsWith('custom|')) {
            const index = customJoins.findIndex((custom) => custom.key === join.key);
            if (index >= 0) {
                customJoins.splice(index, 1);
            }
        } else if (join.key) {
            const target = tableMap[join.to] ? join.to : '';
            removedAutoJoins.push({key: join.key, to: target});
        }

        delete joinTypes[join.key];
        renderAll();
    }

    function renderAll() {
        designRevision++;
        renderTables();
        renderCanvas();
        renderJoins();
        renderRows();
    }

    function buildPayload() {
        const body = new URLSearchParams();
        body.set('_token', root.dataset.csrf);
        selected.forEach((alias) => body.set('tables[' + alias + ']', tableMap[alias].tableName));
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
        [...new Set(removedAutoJoins.map((join) => join.to).filter(Boolean))].forEach((alias) => {
            body.append('no_auto_joins[]', alias);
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

        const raw = await response.text();

        try {
            return JSON.parse(raw);
        } catch (error) {
            return {
                ok: false,
                message: __c('Unexpected response from the server.') + ' HTTP ' + response.status,
            };
        }
    }

    function setSqlText(value) {
        sqlText.value = value || '';
        sqlText.dispatchEvent(new Event('cobalt-sql-updated'));
    }

    function actionTableColumns() {
        const table = tables.find((candidate) => candidate.name === actionTable?.value);
        return (table?.columns || []).filter((column) => !column.generated && column.family !== 'binary');
    }

    function updateActionRunState() {
        if (!actionRun) {
            return;
        }

        actionRun.disabled = !actionPreviewed;
    }

    function actionReset() {
        actionPreviewed = false;
        actionRequiresAll = false;
        actionMatched = null;
        actionSql.hidden = true;
        actionSql.textContent = '';
        actionMatchedNode.hidden = true;
        actionMatchedNode.textContent = '';
        actionError.hidden = true;
        actionResult.hidden = true;
        actionConfirmWrap.hidden = true;
        actionAllWrap.hidden = true;
        actionConfirm.checked = false;
        actionAll.checked = false;
        actionRun.disabled = true;
    }

    function removeActionRow(list, index) {
        list.splice(index, 1);
        actionReset();
        renderActionRows();
    }

    function renderActionValues() {
        actionValues.replaceChildren();
        const columns = actionTableColumns();

        if (actionValuesState.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'empty';
            empty.textContent = __c('Add at least one value.');
            actionValues.append(empty);
            return;
        }

        actionValuesState.forEach((row, index) => {
            const line = document.createElement('div');
            line.className = 'qb-action-row';
            const column = document.createElement('select');
            column.className = 'select select--sm';
            columns.forEach((candidate) => {
                const option = document.createElement('option');
                option.value = candidate.name;
                option.textContent = candidate.name;
                option.selected = candidate.name === row.column;
                column.append(option);
            });
            column.addEventListener('change', () => { row.column = column.value; actionReset(); });

            const value = document.createElement('input');
            value.className = 'input input--sm';
            value.placeholder = __c('Value');
            value.value = row.value || '';
            value.disabled = row.is_null;
            value.addEventListener('input', () => { row.value = value.value; actionReset(); });

            const nullLabel = document.createElement('label');
            nullLabel.className = 'checkline';
            const nullBox = document.createElement('input');
            nullBox.type = 'checkbox';
            nullBox.className = 'checkbox';
            nullBox.checked = row.is_null;
            nullBox.addEventListener('change', () => {
                row.is_null = nullBox.checked;
                value.disabled = row.is_null;
                actionReset();
            });
            nullLabel.append(nullBox, document.createTextNode(' ' + __c('NULL')));

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'icon-btn icon-btn--danger';
            remove.textContent = '×';
            remove.addEventListener('click', () => removeActionRow(actionValuesState, index));
            line.append(column, value, nullLabel, remove);
            actionValues.append(line);
        });
    }

    function renderActionWhere() {
        actionWhere.replaceChildren();
        const columns = actionTableColumns();
        const operators = ['=', '<>', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'IS NULL', 'IS NOT NULL'];

        if (actionWhereState.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'empty';
            empty.textContent = __c('No conditions. Every row will match.');
            actionWhere.append(empty);
        }

        actionWhereState.forEach((row, index) => {
            const line = document.createElement('div');
            line.className = 'qb-action-row';
            const column = document.createElement('select');
            column.className = 'select select--sm';
            columns.forEach((candidate) => {
                const option = document.createElement('option');
                option.value = candidate.name;
                option.textContent = candidate.name;
                option.selected = candidate.name === row.column;
                column.append(option);
            });
            column.addEventListener('change', () => { row.column = column.value; actionReset(); });

            const operator = document.createElement('select');
            operator.className = 'select select--sm';
            operators.forEach((candidate) => {
                const option = document.createElement('option');
                option.value = candidate;
                option.textContent = candidate;
                option.selected = candidate === row.operator;
                operator.append(option);
            });
            const value = document.createElement('input');
            value.className = 'input input--sm';
            value.placeholder = __c('Value');
            value.value = row.value || '';
            value.disabled = row.operator === 'IS NULL' || row.operator === 'IS NOT NULL';
            operator.addEventListener('change', () => {
                row.operator = operator.value;
                value.disabled = row.operator === 'IS NULL' || row.operator === 'IS NOT NULL';
                actionReset();
            });
            value.addEventListener('input', () => { row.value = value.value; actionReset(); });

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'icon-btn icon-btn--danger';
            remove.textContent = '×';
            remove.addEventListener('click', () => removeActionRow(actionWhereState, index));
            line.append(column, operator, value, remove);
            actionWhere.append(line);
        });
    }

    function renderActionRows() {
        renderActionValues();
        renderActionWhere();
        const empty = actionWhereState.length === 0;
        actionNowhere.hidden = actionType === 'insert' || !empty;
    }

    function resetActionRows() {
        const columns = actionTableColumns();
        const settable = columns.find((column) => !column.auto) || columns[0];
        actionValuesState = actionType === 'delete' || !settable
            ? []
            : [{column: settable.name, value: '', is_null: false}];
        actionWhereState = actionType === 'insert' || columns.length === 0
            ? []
            : [{column: columns[0].name, operator: '=', value: ''}];
        actionMatch.value = 'all';
        actionReset();
        renderActionRows();
    }

    function showAction(type) {
        actionType = type;
        const isInsert = type === 'insert';
        const isUpdate = type === 'update';
        const isDelete = type === 'delete';
        actionValuesBlock.hidden = isDelete;
        actionWhereBlock.hidden = isInsert;
        actionValuesTitle.textContent = isUpdate ? __c('Set values') : __c('Values');
        actionTitle.textContent = isInsert ? __c('Insert a row') : (isUpdate ? __c('Update rows') : __c('Delete rows'));
        actionHelp.textContent = isInsert
            ? __c('Choose a table and fill the new row values.')
            : (isUpdate ? __c('Choose a table, the values to change, and which rows to update.') : __c('Choose a table and the rows to delete.'));
        tabsBar.hidden = true;
        designView.hidden = true;
        sqlView.hidden = true;
        datasheetView.hidden = true;
        actionView.hidden = false;

        if (actionTable.options.length === 0) {
            tables.forEach((table) => {
                const option = document.createElement('option');
                option.value = table.name;
                option.textContent = table.name;
                actionTable.append(option);
            });
        }

        resetActionRows();
    }

    function hideAction() {
        actionType = 'select';
        actionView.hidden = true;
        tabsBar.hidden = false;
        showView('design');
    }

    function actionBody() {
        const body = new URLSearchParams();
        body.set('_token', root.dataset.csrf);
        body.set('type', actionType);
        body.set('table', actionTable.value);
        body.set('match', actionMatch.value);

        actionValuesState.forEach((row, index) => {
            body.set('values[' + index + '][column]', row.column);
            body.set('values[' + index + '][value]', row.value || '');
            if (row.is_null) {
                body.set('values[' + index + '][is_null]', '1');
            }
        });
        actionWhereState.forEach((row, index) => {
            body.set('where[' + index + '][column]', row.column);
            body.set('where[' + index + '][operator]', row.operator);
            body.set('where[' + index + '][value]', row.value || '');
        });

        return body;
    }

    async function previewAction() {
        actionReset();
        actionRun.disabled = true;
        const payload = await postJson(root.dataset.actionPreviewUrl, actionBody());

        if (!payload.ok) {
            actionError.textContent = payload.message || __c('Query failed.');
            actionError.hidden = false;
            return;
        }

        actionSql.textContent = payload.sql || '';
        actionSql.hidden = false;
        actionConfirmWrap.hidden = false;
        actionAllWrap.hidden = !payload.requires_all;
        actionRequiresAll = Boolean(payload.requires_all);
        actionPreviewed = true;

        if (payload.matched !== null && payload.matched !== undefined) {
            actionMatchedNode.textContent = __c('This will affect {count} row(s).', {count: payload.matched});
            actionMatchedNode.hidden = false;
        }
        updateActionRunState();

        if (payload.warnings && payload.warnings.length > 0) {
            actionNowhere.hidden = false;
        }
    }

    async function runAction() {
        if (!actionPreviewed) {
            return;
        }

        actionError.hidden = true;
        actionError.textContent = '';

        if (!actionConfirm.checked) {
            actionError.textContent = __c('Check the confirmation box before running this action.');
            actionError.hidden = false;
            actionConfirm.focus();
            return;
        }

        if (actionRequiresAll && !actionAll.checked) {
            actionError.textContent = __c('Acknowledge that this action affects every row.');
            actionError.hidden = false;
            actionAll.focus();
            return;
        }

        const body = actionBody();
        body.set('confirm', '1');
        if (actionAll.checked) {
            body.set('ack_all', '1');
        }

        const payload = await postJson(root.dataset.actionRunUrl, body);

        if (!payload.ok) {
            actionError.textContent = payload.message || __c('Query failed.');
            actionError.hidden = false;
            return;
        }

        actionResult.textContent = (payload.affected || 0) + ' ' + __c('rows affected.');
        actionResult.hidden = false;
        actionError.hidden = true;
        actionError.textContent = '';
        actionPreviewed = false;
        actionRun.disabled = true;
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

        if (view === 'design') {
            renderCanvas();
        }

        if (view === 'sql' && (!sqlDirty || sqlText.value.trim() === '' || builtRevision !== designRevision)) {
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
        sqlError.textContent = '';

        if (!payload.ok) {
            sqlError.textContent = payload.message || __c('Query failed.');
            sqlError.hidden = false;
            return;
        }

        setSqlText(payload.sql || '');
        sqlDirty = false;
        builtRevision = designRevision;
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
            setSqlText(payload.sql);
            sqlDirty = false;
            builtRevision = designRevision;
        }

        showView('datasheet');
        renderResult(payload);
    }

    function resultTable(columns, rows) {
        const table = document.createElement('table');
        table.className = 'table table--tight';
        const head = document.createElement('thead');
        const headRow = document.createElement('tr');
        columns.forEach((column) => {
            const th = document.createElement('th');
            th.textContent = column;
            headRow.append(th);
        });
        head.append(headRow);
        table.append(head);
        const body = document.createElement('tbody');

        if (rows.length === 0) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = Math.max(1, columns.length);
            td.className = 'empty';
            td.textContent = __c('No rows.');
            tr.append(td);
            body.append(tr);
        }

        rows.forEach((row) => {
            const tr = document.createElement('tr');
            columns.forEach((column) => {
                const value = row[column];
                const td = document.createElement('td');
                td.textContent = value === null ? __c('NULL') : String(value);
                td.className = value === null ? 'cell--null' : '';
                tr.append(td);
            });
            body.append(tr);
        });

        table.append(body);

        return table;
    }

    function renderSqlSets(payload) {
        if (!sqlSets) {
            return;
        }

        sqlSets.replaceChildren();
        sqlSets.hidden = false;
        const tabs = document.createElement('div');
        tabs.className = 'tabs qb-sql-set-tabs';
        const panes = document.createElement('div');
        const sets = payload.sets || [];
        lastPayload = payload;

        sets.forEach((set, index) => {
            const tab = document.createElement('button');
            tab.type = 'button';
            tab.className = 'tab' + (index === 0 ? ' is-active' : '');
            tab.textContent = '#' + (index + 1);
            const pane = document.createElement('div');
            pane.className = 'qb-sql-set';
            pane.hidden = index !== 0;
            const meta = document.createElement('p');
            meta.className = 'hint';
            meta.textContent = set.affected
                ? String(set.affected) + ' ' + __c('rows affected')
                : String(set.count || 0) + ' ' + __c('rows') + (set.truncated ? ' · ' + __c('Showing the first 500 rows.') : '');
            pane.append(meta);

            if (set.error) {
                const error = document.createElement('p');
                error.className = 'alert alert--error';
                error.textContent = '#' + (index + 1) + ': ' + set.error;
                pane.append(error);
            } else {
                pane.append(resultTable(set.columns || [], set.rows || []));
            }

            tab.addEventListener('click', () => {
                tabs.querySelectorAll('.tab').forEach((item) => item.classList.toggle('is-active', item === tab));
                panes.querySelectorAll('.qb-sql-set').forEach((item) => { item.hidden = item !== pane; });
            });
            tabs.append(tab);
            panes.append(pane);
        });

        sqlSets.append(tabs, panes);

        if (!payload.ok && payload.message) {
            sqlError.textContent = payload.message;
            sqlError.hidden = false;
        }
    }

    async function runSql() {
        const body = new URLSearchParams();
        body.set('_token', root.dataset.csrf);
        body.set('sql', sqlText.value);
        const payload = await postJson(root.dataset.runSqlUrl, body);
        sqlError.hidden = true;
        sqlError.textContent = '';

        if (payload.sets) {
            renderSqlSets(payload);
            return;
        }

        if (!payload.ok) {
            sqlError.textContent = payload.message || __c('Query failed.');
            sqlError.hidden = false;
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
        sqlError.textContent = '';

        if (!payload.ok) {
            sqlError.textContent = payload.message || __c('Query failed.');
            sqlError.hidden = false;
            return;
        }

        const spec = payload.spec || {};
        selected.clear();
        customJoins.length = 0;
        removedAutoJoins.length = 0;
        (spec.tables || []).forEach((table) => {
            ensureBase(table);
            selected.add(table);
        });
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
            if (!join.key) {
                return;
            }

            joinTypes[join.key] = join.type || 'INNER';

            if (join.key.startsWith('custom|')) {
                customJoins.push({
                    from: join.from,
                    columns: join.columns,
                    to: join.to,
                    toColumns: join.toColumns,
                    type: join.type || 'INNER',
                    key: join.key,
                });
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
        const aliases = {};
        selected.forEach((alias) => { aliases[alias] = tableMap[alias]?.tableName || alias; });

        return {
            selected: Array.from(selected),
            aliases,
            customJoins: customJoins.map((join) => ({ ...join })),
            removedAutoJoins: removedAutoJoins.map((join) => ({ ...join })),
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
        Object.keys(tableMap).forEach((alias) => {
            if (!tables.some((table) => table.name === alias)) {
                delete tableMap[alias];
            }
        });
        query.selected.forEach((alias) => {
            const base = query.aliases?.[alias] || alias;
            if (!tableMap[alias]) {
                const table = tables.find((candidate) => candidate.name === base);
                if (table) {
                    tableMap[alias] = { ...table, name: alias, tableName: base };
                }
            }
            selected.add(alias);
        });
        fields.length = 0;
        query.fields.forEach((field) => fields.push({ aggregate: '', ...field }));
        customJoins.length = 0;
        (query.customJoins || []).forEach((join) => customJoins.push({ ...join }));
        removedAutoJoins.length = 0;
        (query.removedAutoJoins || []).forEach((join) => removedAutoJoins.push({ ...join }));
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

    picker?.addEventListener('change', () => {
        if (picker.value) {
            addTable(picker.value);
        }
    });

    document.getElementById('qb-distinct')?.addEventListener('change', () => { designRevision++; });
    document.getElementById('qb-match')?.addEventListener('change', () => { designRevision++; });
    document.getElementById('qb-limit')?.addEventListener('input', () => { designRevision++; });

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

    joinDialog?.querySelectorAll('[data-join-type]').forEach((button) => {
        button.addEventListener('click', () => confirmJoin(button.dataset.joinType));
    });
    document.getElementById('qb-join-cancel')?.addEventListener('click', closeJoinDialog);
    joinDialog?.addEventListener('click', (event) => {
        if (event.target === joinDialog) {
            closeJoinDialog();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && joinDialog && !joinDialog.hidden) {
            closeJoinDialog();
        }
    });

    typeSelect?.addEventListener('change', () => {
        if (typeSelect.value === 'console') {
            const suffix = sqlText.value.trim() !== '' ? '&sql=' + encodeURIComponent(sqlText.value) : '';
            location.href = root.dataset.consoleUrl + suffix;
            return;
        }

        if (['insert', 'update', 'delete'].includes(typeSelect.value)) {
            showAction(typeSelect.value);
            return;
        }

        hideAction();
    });

    actionTable?.addEventListener('change', resetActionRows);
    actionMatch?.addEventListener('change', actionReset);
    document.getElementById('qb-action-add-value')?.addEventListener('click', () => {
        const columns = actionTableColumns();
        if (columns.length > 0) {
            actionValuesState.push({column: columns[0].name, value: '', is_null: false});
            actionReset();
            renderActionRows();
        }
    });
    document.getElementById('qb-action-add-where')?.addEventListener('click', () => {
        const columns = actionTableColumns();
        if (columns.length > 0) {
            actionWhereState.push({column: columns[0].name, operator: '=', value: ''});
            actionReset();
            renderActionRows();
        }
    });
    document.getElementById('qb-action-preview')?.addEventListener('click', previewAction);
    actionRun?.addEventListener('click', runAction);
    actionConfirm?.addEventListener('change', () => { actionError.hidden = true; updateActionRunState(); });
    actionAll?.addEventListener('change', () => { actionError.hidden = true; updateActionRunState(); });

    document.getElementById('qb-console-link')?.addEventListener('click', (event) => {
        const sql = sqlText.value.trim();

        if (sql !== '') {
            event.preventDefault();
            location.href = root.dataset.consoleUrl + '&sql=' + encodeURIComponent(sql);
        }
    });

    document.getElementById('qb-run')?.addEventListener('click', runDesign);
    document.getElementById('qb-run-datasheet')?.addEventListener('click', runDesign);
    document.getElementById('qb-run-sql')?.addEventListener('click', runSql);
    document.getElementById('qb-refresh-sql')?.addEventListener('click', buildSql);
    document.getElementById('qb-apply-sql')?.addEventListener('click', applySqlToDesign);
    sqlText?.addEventListener('input', () => { sqlDirty = true; buildVersion++; sqlError.hidden = true; });
    viewTabs.forEach((tab) => tab.addEventListener('click', () => {
        const view = tab.dataset.qbView;

        if (view === 'design' && currentView === 'sql' && sqlDirty) {
            applySqlToDesign();
            return;
        }

        showView(view);
    }));
    showView('design');
    renderSaved();
    renderAll();

    const draft = root.dataset.draftSql || '';
    if (draft.trim() !== '') {
        setSqlText(draft);
        sqlDirty = true;
        builtRevision = designRevision;
        showView('sql');
    }
})();
