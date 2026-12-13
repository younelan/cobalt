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
    const sqlOnlyView = document.getElementById('qb-sql-only-view');
    const leaveDialog = document.getElementById('qb-leave-dialog');
    const leaveStay = document.getElementById('qb-leave-stay');
    const leaveConfirm = document.getElementById('qb-leave-confirm');
    const parseDialog = document.getElementById('qb-parse-dialog');
    const parseStay = document.getElementById('qb-parse-stay');
    const parseSwitch = document.getElementById('qb-parse-switch');
    const draftDialog = document.getElementById('qb-draft-dialog');
    const draftMeta = document.getElementById('qb-draft-meta');
    const draftRestore = document.getElementById('qb-draft-restore');
    const draftDiscard = document.getElementById('qb-draft-discard');
    const draftStatus = document.getElementById('qb-draft-status');
    const datasheetView = document.getElementById('qb-datasheet-view');
    const sqlText = document.getElementById('qb-sql-text');
    const sqlError = document.getElementById('qb-sql-error');
    const errorBox = document.getElementById('qb-error');
    const results = document.getElementById('qb-results');
    const rowCount = document.getElementById('qb-row-count');
    const checkPanel = document.getElementById('qb-check-panel');
    const checkStatus = document.getElementById('qb-check-status');
    const checkPlan = document.getElementById('qb-check-plan');
    const checkTable = document.getElementById('qb-check-table');
    const filtersEl = document.getElementById('qb-filters');
    const summaryPanel = document.getElementById('qb-summary-panel');
    const summaryGroup = document.getElementById('qb-summary-group');
    const summaryFn = document.getElementById('qb-summary-fn');
    const summaryField = document.getElementById('qb-summary-field');
    const summaryFieldWrap = document.getElementById('qb-summary-field-wrap');
    const summaryError = document.getElementById('qb-summary-error');
    const calcDialog = document.getElementById('qb-calc-dialog');
    const calcAlias = document.getElementById('qb-calc-alias');
    const calcKind = document.getElementById('qb-calc-kind');
    const calcBody = document.getElementById('qb-calc-body');
    const calcError = document.getElementById('qb-calc-error');
    const undoButton = document.getElementById('qb-undo');
    const redoButton = document.getElementById('qb-redo');
    const sqlSets = document.getElementById('qb-sql-sets');
    const typeSelect = document.getElementById('qb-query-type');
    const typePicker = document.getElementById('qb-type-picker');
    const typeCards = document.getElementById('qb-type-cards');
    const builderShell = document.getElementById('qb-builder-shell');
    const typeLabel = document.getElementById('qb-type-label');
    const flowType = document.getElementById('qb-flow-type');
    const sqlHint = document.getElementById('qb-sql-hint');
    const sqlType = document.getElementById('qb-sql-type');
    const sqlConfirmWrap = document.getElementById('qb-sql-confirm-wrap');
    const sqlConfirmText = document.getElementById('qb-sql-confirm-text');
    const sqlAckWrap = document.getElementById('qb-sql-ack-wrap');
    const sqlAck = document.getElementById('qb-sql-ack');
    const sqlConfirmRun = document.getElementById('qb-sql-confirm-run');
    const sqlConfirmCancel = document.getElementById('qb-sql-confirm-cancel');
    const viewTabs = Array.from(document.querySelectorAll('[data-qb-view]'));
    const tabsBar = viewTabs[0]?.parentElement || null;
    const workspace = document.getElementById('qb-workspace');
    const actionView = document.getElementById('qb-action-view');
    const customView = document.getElementById('qb-custom-view');
    const customTitle = document.getElementById('qb-custom-title');
    const customGraphic = document.getElementById('qb-custom-graphic');
    const customHelp = document.getElementById('qb-custom-help');
    const customForm = document.getElementById('qb-custom-form');
    const customError = document.getElementById('qb-custom-error');
    const customBuild = document.getElementById('qb-custom-build');
    const actionTable = document.getElementById('qb-action-table');
    const actionTitle = document.getElementById('qb-action-title');
    const actionHelp = document.getElementById('qb-action-help');
    const actionExample = document.getElementById('qb-action-example');
    const actionSampleWrap = document.getElementById('qb-action-sample-wrap');
    const actionSample = document.getElementById('qb-action-sample');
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
    const wizard = document.getElementById('qb-wizard');
    const wizardBody = document.getElementById('qb-wizard-body');
    const wizardError = document.getElementById('qb-wizard-error');
    const wizardSteps = document.getElementById('qb-wizard-steps');
    const wizardBack = document.getElementById('qb-wizard-back');
    const wizardNext = document.getElementById('qb-wizard-next');
    const wizardClose = document.getElementById('qb-wizard-close');
    const wizardCancel = document.getElementById('qb-wizard-cancel');
    let wizardStep = 0;
    let wizardType = 'select';
    let wizardTables = new Set();
    let wizardActionTable = '';
    let wizardFields = new Set();
    let wizardFieldsTouched = false;
    let actionType = 'select';
    let activeQueryType = 'select';
    let customModeActive = false;
    let sqlNeedsAck = false;
    let initialRenderDone = false;
    let queryDirty = false;
    let pendingHref = null;
    let history = [];
    let historyIndex = -1;
    let historyApplying = false;
    let historyTimer = null;
    let filterRoot = { match: 'all', rules: [] };
    let allowLeave = false;
    let draftRestoring = false;
    const draftKey = 'cobalt_query_builder_draft:' + (root.dataset.catalog || 'default');
    let actionSqlTimer = null;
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
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'qb-card__remove';
            const removeLabel = name === table.tableName ? __c('Remove table') : __c('Remove table copy');
            remove.title = removeLabel;
            remove.setAttribute('aria-label', removeLabel);
            remove.textContent = '×';
            remove.addEventListener('click', (event) => {
                event.stopPropagation();
                removeAlias(name);
                renderAll();
            });
            controls.push(remove);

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
            const calculated = Boolean(field.expression);

            if (calculated) {
                const label = document.createElement('span');
                label.className = 'qb-calc-field';
                label.textContent = field.alias || __c('Calculated field');
                fieldCell.append(label);
            } else {
                const select = document.createElement('select');
                select.className = 'select select--sm';
                const fieldOptions = field.column === '*'
                    ? [{ table: field.table, column: '*', label: 'COUNT(*)' }, ...options]
                    : options;
                fieldOptions.forEach((option) => {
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
            }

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
            aggregate.disabled = calculated;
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
            criteria.disabled = calculated;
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

    function appendFilterParams(body, prefix, group) {
        body.set(prefix + '[match]', group.match === 'any' ? 'any' : 'all');
        (group.rules || []).forEach((rule, index) => {
            const child = prefix + '[rules][' + index + ']';

            if (rule.kind === 'group') {
                body.set(child + '[kind]', 'group');
                appendFilterParams(body, child, rule);
                return;
            }

            body.set(child + '[kind]', 'rule');
            body.set(child + '[table]', rule.table || '');
            body.set(child + '[column]', rule.column || '');
            body.set(child + '[operator]', rule.operator || '=');
            body.set(child + '[value]', rule.value || '');
        });
    }

    function filterChanged() {
        designRevision++;
        hideCheck();
        scheduleSqlBuild();
    }

    function filterFieldOptions() {
        return columnOptions();
    }

    function filterRule(group, rule, index) {
        const line = document.createElement('div');
        line.className = 'qb-filter-rule';
        const options = filterFieldOptions();
        const field = document.createElement('select');
        field.className = 'select select--sm';
        options.forEach((option) => {
            const choice = document.createElement('option');
            choice.value = option.table + '.' + option.column;
            choice.textContent = option.label;
            choice.selected = option.table === rule.table && option.column === rule.column;
            field.append(choice);
        });
        field.addEventListener('change', () => {
            const [table, ...rest] = field.value.split('.');
            rule.table = table;
            rule.column = rest.join('.');
            filterChanged();
        });

        const operator = document.createElement('select');
        operator.className = 'select select--sm';
        ['=', '<>', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'IS NULL', 'IS NOT NULL'].forEach((value) => {
            const choice = document.createElement('option');
            choice.value = value;
            choice.textContent = value;
            choice.selected = rule.operator === value;
            operator.append(choice);
        });
        const value = document.createElement('input');
        value.className = 'input input--sm';
        value.placeholder = __c('Value');
        value.value = rule.value || '';
        const noValue = operator.value === 'IS NULL' || operator.value === 'IS NOT NULL';
        value.disabled = noValue;
        operator.addEventListener('change', () => {
            rule.operator = operator.value;
            value.disabled = rule.operator === 'IS NULL' || rule.operator === 'IS NOT NULL';
            filterChanged();
        });
        value.addEventListener('input', () => { rule.value = value.value; filterChanged(); });

        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'icon-btn icon-btn--danger';
        remove.textContent = '×';
        remove.title = __c('Remove filter');
        remove.addEventListener('click', () => {
            group.rules.splice(index, 1);
            renderFilters();
            filterChanged();
        });
        line.append(field, operator, value, remove);
        return line;
    }

    function filterGroup(group, depth = 0, root = false) {
        const box = document.createElement('div');
        box.className = 'qb-filter-group' + (depth > 0 ? ' qb-filter-group--nested' : '');
        const head = document.createElement('div');
        head.className = 'qb-filter-group__head';
        const label = document.createElement('span');
        label.textContent = __c('Show rows where');
        const match = document.createElement('select');
        match.className = 'select select--sm';
        match.innerHTML = '<option value="all">' + __c('all conditions are true') + '</option><option value="any">' + __c('any condition is true') + '</option>';
        match.value = group.match === 'any' ? 'any' : 'all';
        match.addEventListener('change', () => { group.match = match.value; filterChanged(); });
        head.append(label, match);
        if (!root) {
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'icon-btn icon-btn--danger';
            remove.textContent = '×';
            remove.title = __c('Remove group');
            remove.addEventListener('click', () => {
                removeFilterGroup(filterRoot, group);
                renderFilters();
                filterChanged();
            });
            head.append(remove);
        }
        box.append(head);

        if (group.rules.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'hint';
            empty.textContent = __c('No filters yet. All rows will be shown.');
            box.append(empty);
        }

        group.rules.forEach((rule, index) => {
            if (rule.kind === 'group') {
                box.append(filterGroup(rule, depth + 1, false));
            } else {
                box.append(filterRule(group, rule, index));
            }
        });

        const actions = document.createElement('div');
        actions.className = 'qb-filter-group__actions';
        const addRule = document.createElement('button');
        addRule.type = 'button';
        addRule.className = 'btn btn--ghost btn--sm';
        addRule.textContent = __c('Add condition');
        addRule.addEventListener('click', () => addFilterRule(group));
        const addGroup = document.createElement('button');
        addGroup.type = 'button';
        addGroup.className = 'btn btn--ghost btn--sm';
        addGroup.textContent = __c('Add group');
        addGroup.addEventListener('click', () => addFilterGroup(group));
        if (!root) {
            actions.append(addRule, addGroup);
            box.append(actions);
        }

        return box;
    }

    function removeFilterGroup(group, target) {
        (group.rules || []).forEach((rule, index) => {
            if (rule === target) {
                group.rules.splice(index, 1);
                return;
            }

            if (rule.kind === 'group') {
                removeFilterGroup(rule, target);
            }
        });
    }

    function addFilterRule(group) {
        const options = filterFieldOptions();
        if (options.length === 0) {
            return;
        }
        group.rules.push({ kind: 'rule', table: options[0].table, column: options[0].column, operator: '=', value: '' });
        renderFilters();
        filterChanged();
    }

    function addFilterGroup(group) {
        group.rules.push({ kind: 'group', match: 'all', rules: [] });
        renderFilters();
        filterChanged();
    }

    function renderFilters() {
        if (!filtersEl) {
            return;
        }
        filtersEl.replaceChildren(filterGroup(filterRoot, 0, true));
    }

    function updateSummaryFieldState() {
        const rows = summaryFn.value === 'COUNT_ROWS';
        summaryFieldWrap.hidden = rows;
        summaryField.disabled = rows;
    }

    function openSummaryPanel() {
        const options = columnOptions();
        summaryGroup.replaceChildren();
        summaryField.replaceChildren();
        const none = document.createElement('option');
        none.value = '';
        none.textContent = __c('No grouping — one total row');
        summaryGroup.append(none);
        options.forEach((option) => {
            const choice = document.createElement('option');
            choice.value = option.table + '.' + option.column;
            choice.textContent = option.label;
            summaryGroup.append(choice);
            const fieldChoice = choice.cloneNode(true);
            summaryField.append(fieldChoice);
        });

        const groupField = fields.find((field) => field.show && field.aggregate === '');
        const valueField = fields.find((field) => field.show && field.aggregate !== '');
        summaryGroup.value = groupField ? groupField.table + '.' + groupField.column : '';
        if (valueField) {
            summaryFn.value = valueField.column === '*' ? 'COUNT_ROWS' : valueField.aggregate;
            summaryField.value = valueField.column === '*' ? '' : valueField.table + '.' + valueField.column;
        }
        updateSummaryFieldState();
        summaryError.hidden = true;
        summaryPanel.hidden = false;
        summaryPanel.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    function applySummary() {
        const options = columnOptions();
        if (options.length === 0) {
            summaryError.textContent = __c('Add a field first so there is something to summarize.');
            summaryError.hidden = false;
            return;
        }

        const groupValue = summaryGroup.value;
        const calcValue = summaryField.value;
        if (summaryFn.value !== 'COUNT_ROWS' && !calcValue) {
            summaryError.textContent = __c('Choose a field to calculate.');
            summaryError.hidden = false;
            return;
        }

        fields.length = 0;

        if (groupValue) {
            const [table, ...rest] = groupValue.split('.');
            fields.push({ table, column: rest.join('.'), aggregate: '', show: true, sort: '', criteria: '' });
        }

        if (summaryFn.value === 'COUNT_ROWS') {
            fields.push({ table: options[0].table, column: '*', aggregate: 'COUNT', show: true, sort: '', criteria: '' });
        } else {
            const [table, ...rest] = calcValue.split('.');
            fields.push({ table, column: rest.join('.'), aggregate: summaryFn.value, show: true, sort: '', criteria: '' });
        }

        queryDirty = true;
        summaryPanel.hidden = true;
        renderAll();
        showView('design');
    }

    function calcSelect(options, value) {
        const select = document.createElement('select');
        select.className = 'select';
        options.forEach((option) => {
            const choice = document.createElement('option');
            choice.value = option.table + '.' + option.column;
            choice.textContent = option.label;
            choice.selected = value === choice.value;
            select.append(choice);
        });
        return select;
    }

    function calcField(labelText, options) {
        const wrapper = document.createElement('div');
        wrapper.className = 'field';
        const label = document.createElement('label');
        label.textContent = labelText;
        const select = calcSelect(options, options[0] ? options[0].table + '.' + options[0].column : '');
        wrapper.append(label, select);
        return { wrapper, select };
    }

    function renderCalcBody() {
        const options = columnOptions();
        calcBody.replaceChildren();
        calcError.hidden = true;

        if (calcKind.value === 'concat') {
            const first = calcField(__c('First field'), options);
            const separator = document.createElement('div');
            separator.className = 'field';
            separator.innerHTML = '<label>' + __c('Separator') + '</label><input class="input" id="qb-calc-separator" value=" " maxlength="10">';
            const second = calcField(__c('Second field'), options);
            calcBody.append(first.wrapper, separator, second.wrapper);
            return;
        }

        if (calcKind.value === 'round') {
            const field = calcField(__c('Number field'), options);
            const decimals = document.createElement('div');
            decimals.className = 'field';
            decimals.innerHTML = '<label>' + __c('Decimals') + '</label><input class="input" id="qb-calc-decimals" type="number" min="0" max="6" value="2">';
            calcBody.append(field.wrapper, decimals);
            return;
        }

        const field = calcField(__c('Compare field'), options);
        const operator = document.createElement('div');
        operator.className = 'field';
        operator.innerHTML = '<label>' + __c('Condition') + '</label><select class="select" id="qb-calc-operator"><option value="=">=</option><option value="<>">≠</option><option value=">">></option><option value="&gt;=">≥</option><option value="<"><</option><option value="&lt;=">≤</option><option value="LIKE">' + __c('contains') + '</option></select>';
        const value = document.createElement('div');
        value.className = 'field';
        value.innerHTML = '<label>' + __c('Value') + '</label><input class="input" id="qb-calc-value">';
        const then = document.createElement('div');
        then.className = 'field';
        then.innerHTML = '<label>' + __c('Show this when true') + '</label><input class="input" id="qb-calc-then">';
        const otherwise = document.createElement('div');
        otherwise.className = 'field';
        otherwise.innerHTML = '<label>' + __c('Otherwise show') + '</label><input class="input" id="qb-calc-else">';
        calcBody.append(field.wrapper, operator, value, then, otherwise);
    }

    function openCalcDialog() {
        const options = columnOptions();
        if (options.length === 0) {
            return;
        }
        calcAlias.value = '';
        calcKind.value = 'concat';
        renderCalcBody();
        calcError.hidden = true;
        calcDialog.hidden = false;
        calcAlias.focus();
    }

    function closeCalcDialog() {
        calcDialog.hidden = true;
    }

    function applyCalcDialog() {
        const alias = calcAlias.value.trim();
        const options = columnOptions();
        if (alias === '') {
            calcError.textContent = __c('Give this column a name.');
            calcError.hidden = false;
            return;
        }

        let expression;
        try {
            if (calcKind.value === 'concat') {
                const first = calcBody.querySelector('select');
                const second = calcBody.querySelectorAll('select')[1];
                const separator = document.getElementById('qb-calc-separator').value;
                const [firstTable, ...firstRest] = first.value.split('.');
                const [secondTable, ...secondRest] = second.value.split('.');
                expression = { kind: 'concat', parts: [
                    { field: { table: firstTable, column: firstRest.join('.') } },
                    { text: separator },
                    { field: { table: secondTable, column: secondRest.join('.') } },
                ] };
            } else if (calcKind.value === 'round') {
                const field = calcBody.querySelector('select').value.split('.');
                expression = { kind: 'round', field: { table: field[0], column: field.slice(1).join('.') }, decimals: Number(document.getElementById('qb-calc-decimals').value) };
            } else {
                const field = calcBody.querySelector('select').value.split('.');
                expression = {
                    kind: 'case',
                    field: { table: field[0], column: field.slice(1).join('.') },
                    operator: document.getElementById('qb-calc-operator').value,
                    value: document.getElementById('qb-calc-value').value,
                    then: document.getElementById('qb-calc-then').value,
                    else: document.getElementById('qb-calc-else').value,
                };
            }
        } catch (error) {
            calcError.textContent = __c('Choose valid fields for the calculated column.');
            calcError.hidden = false;
            return;
        }

        fields.push({ table: '', column: '', alias, expression, aggregate: '', show: true, sort: '', criteria: '' });
        closeCalcDialog();
        queryDirty = true;
        renderAll();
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
        hideCheck();
        if (initialRenderDone) {
            queryDirty = true;
        } else {
            initialRenderDone = true;
        }
        designRevision++;
        renderTables();
        renderCanvas();
        renderJoins();
        renderRows();
        renderFilters();
        scheduleSqlBuild();
    }

    function buildPayload() {
        const body = new URLSearchParams();
        body.set('_token', root.dataset.csrf);
        selected.forEach((alias) => body.set('tables[' + alias + ']', tableMap[alias].tableName));
        fields.forEach((field, index) => {
            if (field.expression) {
                body.set('fields[' + index + '][expression]', JSON.stringify(field.expression));
                body.set('fields[' + index + '][alias]', field.alias || '');
            } else {
                body.set('fields[' + index + '][table]', field.table);
                body.set('fields[' + index + '][column]', field.column);
            }
            body.set('fields[' + index + '][sort]', field.sort || '');
            body.set('fields[' + index + '][criteria]', field.criteria || '');
            body.set('fields[' + index + '][aggregate]', field.aggregate || '');
            if (field.show) {
                body.set('fields[' + index + '][show]', '1');
            }
        });
        appendFilterParams(body, 'filters', filterRoot);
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
        actionSampleWrap.hidden = true;
        actionSample.replaceChildren();
        actionError.hidden = true;
        actionResult.hidden = true;
        actionConfirmWrap.hidden = true;
        actionAllWrap.hidden = true;
        actionConfirm.checked = false;
        actionAll.checked = false;
        actionRun.disabled = true;
        scheduleActionSql();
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
        const whereStep = document.getElementById('qb-action-where-step');
        if (whereStep) {
            whereStep.textContent = isDelete ? '2' : '3';
        }
        actionValuesTitle.textContent = isUpdate ? __c('Set values') : __c('Values');
        actionTitle.textContent = isInsert ? __c('Insert a row') : (isUpdate ? __c('Update rows') : __c('Delete rows'));
        actionExample.textContent = isInsert
            ? __c('Example: add a row with a name and email.')
            : (isUpdate
                ? __c('Example: set status to done only where id = 3.')
                : __c('Example: delete rows only where status = test.'));
        actionHelp.textContent = isInsert
            ? __c('Choose a table and fill the new row values.')
            : (isUpdate ? __c('Choose a table, the values to change, and which rows to update.') : __c('Choose a table and the rows to delete.'));
        workspace.hidden = true;
        datasheetView.hidden = true;
        tabsBar.hidden = false;
        actionView.hidden = false;
        currentView = 'design';
        viewTabs.forEach((tab) => {
            const active = tab.dataset.qbView === 'design';
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        setFlow(2);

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
        customModeActive = false;
        tabsBar.hidden = false;
        workspace.hidden = false;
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

    async function syncActionSql() {
        if (!['update', 'delete', 'insert'].includes(actionType)
            || !['insert', 'update', 'delete'].includes(typeSelect.value)) {
            return;
        }

        if (sqlDirty && sqlText.value.trim() !== '') {
            return;
        }

        const payload = await postJson(root.dataset.actionPreviewUrl, actionBody());

        if (!payload.ok) {
            return;
        }

        setSqlText(payload.sql);
        sqlDirty = false;
        builtRevision = designRevision;
        sqlHint.textContent = __c('This SQL comes from the action form. You can edit it here and run it directly.');
        detectSqlType();
    }

    function scheduleActionSql() {
        if (!['insert', 'update', 'delete'].includes(actionType)) {
            return;
        }

        clearTimeout(actionSqlTimer);
        actionSqlTimer = setTimeout(syncActionSql, 220);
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
        setSqlText(payload.sql || '');
        sqlDirty = false;
        builtRevision = designRevision;
        sqlHint.textContent = __c('This SQL comes from the action form. You can edit it here and run it directly.');
        detectSqlType();
        actionConfirmWrap.hidden = false;
        actionAllWrap.hidden = !payload.requires_all;
        actionRequiresAll = Boolean(payload.requires_all);
        actionPreviewed = true;

        if (payload.matched !== null && payload.matched !== undefined) {
            actionMatchedNode.textContent = __c('This will affect {count} row(s).', {count: payload.matched});
            actionMatchedNode.hidden = false;
        }

        if (payload.sample && payload.sample.rows) {
            actionSample.replaceChildren(resultTable(payload.sample.columns || [], payload.sample.rows || []));
            actionSampleWrap.hidden = false;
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

    const queryKinds = [
        { value: 'select', label: 'Select', description: 'Pick tables and fields, filter, sort and run a datasheet.', mode: 'visual', group: 'read', icon: 'select', example: 'List all sites with their owners.' },
        { value: 'crosstab', label: 'Crosstab', description: 'Summarise rows against columns with totals.', mode: 'custom', group: 'read', icon: 'crosstab', example: 'Sites per owner per status.' },
        { value: 'find-duplicates', label: 'Find Duplicates', description: 'Find rows sharing the same key values.', mode: 'custom', group: 'read', icon: 'duplicate', example: 'Find the same email twice.' },
        { value: 'find-unmatched', label: 'Find Unmatched', description: 'Find rows with no matching row in another table.', mode: 'custom', group: 'read', icon: 'unmatched', example: 'Users without any site.' },
        { value: 'union', label: 'Union', description: 'Combine two or more SELECT results.', mode: 'custom', group: 'read', icon: 'union', example: 'Combine archived and active lists.' },
        { value: 'insert', label: 'Insert', description: 'Add a new row by filling in values.', mode: 'visual', group: 'change', icon: 'append', example: 'Add a new site record.' },
        { value: 'append', label: 'Append', description: 'Add rows from one table into another table.', mode: 'console-flow', group: 'change', icon: 'append', example: 'Archive finished tasks.' },
        { value: 'update', label: 'Update', description: 'Change values in existing rows.', mode: 'visual', group: 'change', icon: 'update', example: 'Set selected tasks to done.' },
        { value: 'delete', label: 'Delete', description: 'Remove rows from one table.', mode: 'visual', group: 'change', icon: 'delete', example: 'Remove test rows.' },
        { value: 'make-table', label: 'Make Table', description: 'Create a new table from a query.', mode: 'console-flow', group: 'change', icon: 'table', example: 'Save a snapshot of results.' },
        { value: 'pass-through', label: 'Pass-Through', description: 'Send SQL directly to the database.', mode: 'sql', group: 'advanced', icon: 'code', example: 'Run database-specific SQL.' },
        { value: 'console', label: 'SQL / Console', description: 'Paste SELECT, INSERT, UPDATE, DELETE or DDL. The type is detected automatically.', mode: 'console-flow', group: 'advanced', icon: 'code', example: 'Paste SQL and run it.' },
    ];

    const groupInfo = {
        read: ['Read & analyse', 'Get answers without changing data.'],
        change: ['Change data', 'Add, edit or remove rows.'],
        advanced: ['Advanced', 'Write SQL directly.'],
    };

    const typeIcons = {
        select: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M9 9v11"/>',
        crosstab: '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 3v18M15 3v18"/>',
        duplicate: '<rect x="7" y="7" width="14" height="14" rx="2"/><path d="M7 3H4a1 1 0 0 0-1 1v14M3 3h14a1 1 0 0 1 1 1v3"/>',
        unmatched: '<path d="M10 13a5 5 0 0 0 7 0l2-2a5 5 0 0 0-7-7l-1 1"/><path d="M14 11a5 5 0 0 0-7 0l-2 2a5 5 0 0 0 7 7l1-1"/><path d="M2 2l20 20"/>',
        union: '<path d="M4 6h10a4 4 0 0 1 0 8H8"/><path d="M11 17l-3-3 3-3"/><path d="M20 6v12"/>',
        append: '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><rect x="4" y="17" width="16" height="4" rx="1"/>',
        update: '<path d="M4 20h4l11-11a2.8 2.8 0 0 0-4-4L4 16v4Z"/><path d="M13.5 6.5l4 4"/>',
        delete: '<path d="M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14M10 11v6M14 11v6"/>',
        table: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M12 9v11"/><path d="M18 3v6M15 6h6"/>',
        code: '<path d="M8 8l-4 4 4 4M16 8l4 4-4 4M13 4l-2 16"/>',
    };

    function typeIcon(name) {
        return '<svg class="qb-type-card__icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (typeIcons[name] || typeIcons.select) + '</svg>';
    }

    function modeBadge(mode) {
        if (mode === 'visual' || mode === 'custom') {
            return 'Guided';
        }
        if (mode === 'console' || mode === 'console-flow') {
            return 'Console';
        }
        return 'SQL';
    }

    function sqlTemplate(type) {
        const table = tables[0]?.name || 'table';
        const column = tables[0]?.columns?.[0]?.name || 'column';
        const second = tables[1]?.name || table;
        const templates = {
            crosstab: `SELECT \`${column}\` AS row_label, COUNT(*) AS total\nFROM \`${table}\`\nGROUP BY \`${column}\`\nORDER BY total DESC`,
            'find-duplicates': `SELECT \`${column}\`, COUNT(*) AS copies\nFROM \`${table}\`\nGROUP BY \`${column}\`\nHAVING COUNT(*) > 1`,
            'find-unmatched': `SELECT a.*\nFROM \`${table}\` AS a\nLEFT JOIN \`${second}\` AS b ON b.\`${column}\` = a.\`${column}\`\nWHERE b.\`${column}\` IS NULL`,
            union: `SELECT * FROM \`${table}\`\nUNION ALL\nSELECT * FROM \`${second}\``,
            'pass-through': `-- Edit and run this SQL directly.\nSELECT * FROM \`${table}\` LIMIT 100`,
                append: `INSERT INTO \`${table}\` (\n  \`${column}\`\n)\nSELECT \`${column}\`\nFROM \`${second}\``,
                'make-table': `CREATE TABLE \`new_table\` AS\nSELECT *\nFROM \`${table}\``,
        };
        return templates[type] || '';
    }

    function openQueryType(type) {
        const kind = queryKinds.find((entry) => entry.value === type);

        if (!kind) {
            return;
        }

        setConsoleChrome(false);

        if (kind.mode === 'console-flow') {
            openConsoleFlow(type);
            return;
        }

        if (kind.mode === 'custom') {
            activeQueryType = type;
            showCustomType(type);
            return;
        }

        typePicker.hidden = true;
        builderShell.hidden = false;
        activeQueryType = type;
        customModeActive = false;
        typeLabel.textContent = kind.label;
        setFlow(2);
        const url = new URL(location.href);
        url.searchParams.set('type', type);
        history.replaceState(null, '', url);

        if (kind.mode === 'visual' && ['insert', 'update', 'delete'].includes(type)) {
            typeSelect.value = type;
            showAction(type);
            return;
        }

        typeSelect.value = 'select';
        hideAction();

        if (kind.mode === 'sql') {
            setSqlText(sqlTemplate(type));
            sqlDirty = true;
            builtRevision = designRevision;
            sqlHint.textContent = __c('This query type starts as SQL. Edit the template, then run it.');
            showView('sql');
            return;
        }

        sqlHint.textContent = __c('Simple SELECT queries can be applied back to Design; unsupported SQL stays SQL-only.');
        showView('design');
        resetHistory();
    }

    function showTypePicker() {
        typePicker.hidden = false;
        builderShell.hidden = true;
        customView.hidden = true;
        setFlow(0);
        const url = new URL(location.href);
        url.searchParams.delete('type');
        history.replaceState(null, '', url);
    }

    function renderTypePicker() {
        typeCards.replaceChildren();
        ['read', 'change', 'advanced'].forEach((group) => {
            const [title, subtitle] = groupInfo[group];
            const section = document.createElement('section');
            section.className = 'qb-type-group';
            const heading = document.createElement('div');
            heading.className = 'qb-type-group__head';
            heading.innerHTML = '<h3>' + __c(title) + '</h3><p>' + __c(subtitle) + '</p>';
            const grid = document.createElement('div');
            grid.className = 'qb-type-grid';

            queryKinds.filter((kind) => kind.group === group).forEach((kind) => {
                const card = document.createElement('button');
                card.type = 'button';
                card.className = 'qb-type-card qb-type-card--' + kind.mode;
                card.innerHTML = '<span class="qb-type-card__icon">' + typeIcon(kind.icon) + '</span>'
                    + '<span class="qb-type-card__body"><strong>' + __c(kind.label) + '</strong>'
                    + '<span>' + __c(kind.description) + '</span>'
                    + '<em>' + __c(kind.example) + '</em></span>'
                    + '<small class="qb-type-card__badge">' + __c(modeBadge(kind.mode)) + '</small>';
                card.addEventListener('click', () => openQueryType(kind.value));
                grid.append(card);
            });

            section.append(heading, grid);
            typeCards.append(section);
        });
    }

    let customType = 'crosstab';

    function customField(parent, labelText, options, selected, helpText) {
        const field = document.createElement('div');
        field.className = 'field';
        const label = document.createElement('label');
        label.textContent = labelText;
        const select = document.createElement('select');
        select.className = 'select';

        options.forEach(([value, text]) => {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = text;
            option.selected = value === selected;
            select.append(option);
        });

        field.append(label, select);

        if (helpText) {
            const help = document.createElement('p');
            help.className = 'field-help';
            help.textContent = helpText;
            field.append(help);
        }

        parent.append(field);
        return select;
    }

    function customTableOptions() {
        return tables.map((table) => [table.name, table.name]);
    }

    function customColumnOptions(tableName) {
        const table = tables.find((entry) => entry.name === tableName) || tables[0];
        return (table?.columns || []).map((column) => [column.name, column.name]);
    }

    function resetSelectOptions(select, options) {
        select.replaceChildren();
        options.forEach(([value, text]) => {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = text;
            select.append(option);
        });
    }

    function customGraphicHtml(type) {
        if (type === 'crosstab') {
            return '<div class="qb-crosstab-art">'
                + '<div class="qb-crosstab-art__corner"></div>'
                + '<div class="qb-crosstab-art__head">Active</div><div class="qb-crosstab-art__head">Paused</div>'
                + '<div class="qb-crosstab-art__row">Owner</div><div class="qb-crosstab-art__cell">12</div><div class="qb-crosstab-art__cell">3</div>'
                + '<div class="qb-crosstab-art__row">Team</div><div class="qb-crosstab-art__cell">8</div><div class="qb-crosstab-art__cell">1</div>'
                + '</div><p class="qb-custom-graphic__caption">Rows down the side, categories across the top, totals inside.</p>';
        }

        if (type === 'find-duplicates') {
            return '<div class="qb-dup-art">'
                + '<div class="qb-dup-art__row is-dup"><span>ada@example.com</span><b>2x</b></div>'
                + '<div class="qb-dup-art__row is-dup"><span>ada@example.com</span><b>2x</b></div>'
                + '<div class="qb-dup-art__row"><span>sam@example.com</span><b>1x</b></div>'
                + '</div><p class="qb-custom-graphic__caption">Rows with the same key are shown together.</p>';
        }

        if (type === 'union') {
            return '<div class="qb-match-art"><div class="qb-match-art__table"><strong>Table A</strong><span>row 1</span><span>row 2</span></div><div class="qb-match-art__gap" style="color:var(--accent);border-color:var(--accent)">union all</div><div class="qb-match-art__table"><strong>Table B</strong><span>row 3</span></div></div><p class="qb-custom-graphic__caption">Both result sets are stacked together.</p>';
        }

        return '<div class="qb-match-art">'
            + '<div class="qb-match-art__table"><strong>Users</strong><span>ada</span><span>sam</span></div>'
            + '<div class="qb-match-art__gap">no match</div>'
            + '<div class="qb-match-art__table"><strong>Sites</strong><span>ada</span></div>'
            + '</div><p class="qb-custom-graphic__caption">Left rows with no partner on the right are returned.</p>';
    }

    function setConsoleChrome() {
        // Every type keeps the Design/SQL/Datasheet tabs and the "Open in designer" action.
    }

    function openConsoleFlow(type = 'console') {
        const kind = queryKinds.find((entry) => entry.value === type);
        typePicker.hidden = true;
        builderShell.hidden = false;
        activeQueryType = 'console';
        setFlow(2);
        typeSelect.value = 'select';
        hideAction();
        customView.hidden = true;
        tabsBar.hidden = false;
        workspace.hidden = false;
        typeLabel.textContent = kind ? __c(kind.label) : __c('SQL Console');
        const existing = sqlText.value.trim();
        const seeded = ['append', 'make-table'].includes(type) ? sqlTemplate(type) : '';
        setSqlText(seeded || existing || '-- Type any SQL: SELECT, INSERT, UPDATE, DELETE or DDL.\n');
        sqlDirty = true;
        builtRevision = designRevision;
        sqlHint.textContent = __c('The statement type is detected when you run it. Writes ask for confirmation.');
        setConsoleChrome(true);
        detectSqlType();
        showView('sql');
    }

    function detectSqlType() {
        if (!sqlType) {
            return;
        }

        const match = sqlText.value.match(/^\s*([a-zA-Z]+)/);
        const first = match ? match[1].toUpperCase() : '';
        const map = {
            SELECT: 'SELECT', SHOW: 'SELECT', DESCRIBE: 'SELECT', EXPLAIN: 'SELECT',
            INSERT: 'INSERT', REPLACE: 'INSERT', UPDATE: 'UPDATE', DELETE: 'DELETE',
            CREATE: 'CREATE', ALTER: 'ALTER', DROP: 'DROP', TRUNCATE: 'TRUNCATE', WITH: 'WITH',
        };
        sqlType.textContent = map[first] || (first === '' ? __c('Auto') : first);
    }

    function showCustomType(type) {
        customType = type;
        const kind = queryKinds.find((entry) => entry.value === type);
        typePicker.hidden = true;
        builderShell.hidden = false;
        workspace.hidden = true;
        datasheetView.hidden = true;
        tabsBar.hidden = false;
        actionView.hidden = true;
        customView.hidden = false;
        customModeActive = true;
        currentView = 'design';
        viewTabs.forEach((tab) => {
            const active = tab.dataset.qbView === 'design';
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        customError.hidden = true;
        typeLabel.textContent = kind ? kind.label : '';
        setFlow(2);
        customTitle.textContent = kind ? kind.label : '';
        customForm.replaceChildren();
        customGraphic.innerHTML = customGraphicHtml(type);
        customHelp.textContent = type === 'crosstab'
            ? __c('Choose the row, column and value fields, then build the query.')
            : (type === 'find-duplicates'
                ? __c('Choose a table and the fields that must be duplicated.')
                : __c('Choose two tables and the key fields that should match.'));

        const tableOptions = customTableOptions();
        const table = customField(customForm, __c('Table'), tableOptions, tables[0]?.name || '', __c('Start with the table that holds the data.'));

        if (type === 'crosstab') {
            const row = customField(customForm, __c('Row field'), customColumnOptions(table.value), '', __c('Each value becomes a row heading.'));
            const column = customField(customForm, __c('Column field'), customColumnOptions(table.value), '', __c('Each value becomes a column heading.'));
            const value = customField(customForm, __c('Value field'), customColumnOptions(table.value), '', __c('The number to summarise.'));
            customField(customForm, __c('Aggregate'), [['COUNT', 'COUNT'], ['SUM', 'SUM'], ['AVG', 'AVG'], ['MIN', 'MIN'], ['MAX', 'MAX']], 'COUNT', __c('How the values are combined.'));

            table.addEventListener('change', () => {
                const options = customColumnOptions(table.value);
                resetSelectOptions(row, options);
                resetSelectOptions(column, options);
                resetSelectOptions(value, options);
            });
            return;
        }

        if (type === 'union') {
            const firstTable = table.value;
            const second = customField(customForm, __c('Second table'), tableOptions, tables[1]?.name || firstTable, __c('The other table to combine.'));
            customForm.insertAdjacentHTML('beforeend', '<p class="field-help">' + __c('Both tables should have compatible columns. Use the SQL tab to adjust the field list.') + '</p>');
            return;
        }

        if (type === 'find-duplicates') {
            const box = document.createElement('div');
            box.className = 'field';
            const label = document.createElement('label');
            label.textContent = __c('Duplicate fields');
            const help = document.createElement('p');
            help.className = 'field-help';
            help.textContent = __c('Rows sharing these values are duplicates.');
            const checks = document.createElement('div');
            box.append(label, help, checks);
            customForm.append(box);
            const fill = () => {
                checks.replaceChildren();
                customColumnOptions(table.value).forEach(([value]) => {
                    const check = document.createElement('label');
                    check.className = 'checkline';
                    const input = document.createElement('input');
                    input.type = 'checkbox';
                    input.className = 'checkbox';
                    input.value = value;
                    check.append(input, document.createTextNode(' ' + value));
                    checks.append(check);
                });
            };
            fill();
            table.addEventListener('change', fill);
            return;
        }

        const rightTable = customField(customForm, __c('Right table'), tableOptions, tables[1]?.name || tables[0]?.name || '', __c('The table you are checking against.'));
        const leftKey = customField(customForm, __c('Left key'), customColumnOptions(table.value), '', __c('The field in the first table.'));
        const rightKey = customField(customForm, __c('Right key'), customColumnOptions(rightTable.value), '', __c('The field that should match in the second table.'));

        table.addEventListener('change', () => resetSelectOptions(leftKey, customColumnOptions(table.value)));
        rightTable.addEventListener('change', () => resetSelectOptions(rightKey, customColumnOptions(rightTable.value)));
    }

    function buildCustomType(navigate = true) {
        const selects = [...customForm.querySelectorAll('select')];
        const table = selects[0]?.value;
        let sql = '';

        if (customType === 'crosstab') {
            const row = selects[1]?.value;
            const column = selects[2]?.value;
            const value = selects[3]?.value;
            const aggregate = selects[4]?.value || 'COUNT';

            if (!row || !column || !value) {
                customError.textContent = __c('Choose the row, column and value fields.');
                customError.hidden = false;
                return;
            }

            sql = `SELECT \`${row}\` AS row_label, \`${column}\` AS column_label, ${aggregate}(\`${value}\`) AS total\nFROM \`${table}\`\nGROUP BY \`${row}\`, \`${column}\`\nORDER BY \`${row}\`, \`${column}\``;
        } else if (customType === 'union') {
            const second = selects[1]?.value;

            if (!table || !second) {
                customError.textContent = __c('Choose both tables.');
                customError.hidden = false;
                return;
            }

            sql = `SELECT * FROM \`${table}\`
UNION ALL
SELECT * FROM \`${second}\``;
        } else if (customType === 'find-duplicates') {
            const fields = [...customForm.querySelectorAll('input[type=checkbox]:checked')].map((input) => input.value);

            if (fields.length === 0) {
                customError.textContent = __c('Choose at least one duplicate field.');
                customError.hidden = false;
                return;
            }

            const list = fields.map((field) => '`' + field + '`').join(', ');
            sql = `SELECT ${list}, COUNT(*) AS copies\nFROM \`${table}\`\nGROUP BY ${list}\nHAVING COUNT(*) > 1`;
        } else {
            const right = selects[1]?.value;
            const leftKey = selects[2]?.value;
            const rightKey = selects[3]?.value;

            if (!right || !leftKey || !rightKey) {
                customError.textContent = __c('Choose both tables and the key fields.');
                customError.hidden = false;
                return;
            }

            sql = `SELECT a.*\nFROM \`${table}\` AS a\nLEFT JOIN \`${right}\` AS b ON b.\`${rightKey}\` = a.\`${leftKey}\`\nWHERE b.\`${rightKey}\` IS NULL`;
        }

        customError.hidden = true;
        customView.hidden = true;
        workspace.hidden = false;
        tabsBar.hidden = false;
        customModeActive = true;
        typeSelect.value = 'select';
        setSqlText(sql);
        sqlDirty = true;
        builtRevision = designRevision;
        sqlHint.textContent = __c('Review the generated SQL, then run it.');
        detectSqlType();
        if (navigate) {
            showView('sql');
        }
    }

    function loadDraft() {
        try {
            const draft = JSON.parse(localStorage.getItem(draftKey) || 'null');
            return draft && draft.version === 1 ? draft : null;
        } catch (error) {
            return null;
        }
    }

    function updateDraftStatus(saved = true) {
        if (!draftStatus) {
            return;
        }
        if (!saved) {
            draftStatus.hidden = true;
            return;
        }
        draftStatus.textContent = __c('Draft saved');
        draftStatus.hidden = false;
    }

    function saveDraft() {
        if (draftRestoring || !isQueryDirty()) {
            return;
        }

        const draft = {
            version: 1,
            catalog: root.dataset.catalog || '',
            type: activeQueryType,
            saved_at: Date.now(),
            sql: sqlText.value,
            sqlDirty: sqlDirty,
            select: snapshot(),
            action: ['insert', 'update', 'delete'].includes(activeQueryType)
                ? {
                    table: actionTable.value,
                    values: actionValuesState.map((row) => ({ ...row })),
                    where: actionWhereState.map((row) => ({ ...row })),
                    match: actionMatch.value,
                }
                : null,
        };

        try {
            localStorage.setItem(draftKey, JSON.stringify(draft));
            updateDraftStatus(true);
        } catch (error) {
            // Storage can be unavailable; the query remains usable.
        }
    }

    function clearDraft() {
        try {
            localStorage.removeItem(draftKey);
        } catch (error) {
            // Ignore.
        }
        updateDraftStatus(false);
    }

    function draftHasContent(draft) {
        return Boolean((draft.sql || '').trim())
            || (draft.select?.selected?.length || 0) > 0
            || (draft.action?.values?.length || 0) > 0;
    }

    function restoreSelectState(select) {
        if (!select) {
            return;
        }

        selected.clear();
        Object.keys(tableMap).forEach((alias) => {
            if (!tables.some((table) => table.name === alias)) {
                delete tableMap[alias];
            }
        });
        (select.selected || []).forEach((alias) => {
            const base = select.aliases?.[alias] || alias;
            if (!tableMap[alias]) {
                const table = tables.find((candidate) => candidate.name === base);
                if (table) {
                    tableMap[alias] = { ...table, name: alias, tableName: base };
                }
            }
            selected.add(alias);
        });
        fields.length = 0;
        (select.fields || []).forEach((field) => fields.push({ aggregate: '', ...field }));
        customJoins.length = 0;
        (select.customJoins || []).forEach((join) => customJoins.push({ ...join }));
        removedAutoJoins.length = 0;
        (select.removedAutoJoins || []).forEach((join) => removedAutoJoins.push({ ...join }));
        Object.keys(joinTypes).forEach((key) => { delete joinTypes[key]; });
        Object.assign(joinTypes, select.joins || {});
        document.getElementById('qb-match').value = select.match || 'all';
        document.getElementById('qb-limit').value = select.limit || '500';
        document.getElementById('qb-distinct').checked = Boolean(select.distinct);
        filterRoot = select.filters && Array.isArray(select.filters.rules) ? select.filters : { match: 'all', rules: [] };
        renderAll();
    }

    function restoreDraftState(draft) {
        draftRestoring = true;
        draftDialog.hidden = true;

        if (['insert', 'update', 'delete'].includes(draft.type) && draft.action) {
            typeSelect.value = draft.type;
            activeQueryType = draft.type;
            actionType = draft.type;
            showAction(draft.type);
            actionTable.value = draft.action.table;
            actionValuesState = (draft.action.values || []).map((row) => ({ ...row }));
            actionWhereState = (draft.action.where || []).map((row) => ({ ...row }));
            actionMatch.value = draft.action.match || 'all';
            renderActionRows();
            showView('design');
        } else if (draft.type === 'select') {
            openQueryType('select');
            restoreSelectState(draft.select);
            showView('design');
        } else {
            openQueryType(draft.type || 'select');
            showView(['console', 'append', 'make-table', 'pass-through'].includes(draft.type) ? 'sql' : 'design');
        }

        if (draft.sql) {
            setSqlText(draft.sql);
            sqlDirty = Boolean(draft.sqlDirty);
        }

        queryDirty = true;
        draftRestoring = false;
        updateDraftStatus(true);
    }

    function isQueryDirty() {
        return queryDirty || (sqlDirty && sqlText.value.trim() !== '');
    }

    function showLeaveDialog(href) {
        pendingHref = href;
        leaveDialog.hidden = false;
    }

    function showParseDialog() {
        parseDialog.hidden = false;
    }

    function hideCheck() {
        if (checkPanel) {
            checkPanel.hidden = true;
        }
    }

    async function checkQuery() {
        hideCheck();
        const payload = await postJson(root.dataset.checkUrl, buildPayload());
        checkPanel.hidden = false;
        checkPlan.hidden = true;
        checkStatus.className = 'alert ' + (payload.ok ? 'alert--success' : 'alert--error');
        checkStatus.textContent = payload.ok
            ? __c('Query looks valid.') + ((payload.warnings || []).length ? ' ' + payload.warnings.join(' ') : '')
            : (payload.message || __c('Query failed.'));

        if (payload.ok && payload.rows && payload.rows.length > 0) {
            checkTable.replaceChildren(resultTable(payload.columns || Object.keys(payload.rows[0]), payload.rows));
            checkPlan.hidden = false;
        }

        if (payload.sql) {
            // Keep the generated SQL visible in the SQL tab without marking it as user-edited.
            setSqlText(payload.sql);
        }
    }

    function updateHistoryButtons() {
        if (undoButton) {
            undoButton.disabled = historyIndex <= 0;
        }
        if (redoButton) {
            redoButton.disabled = historyIndex >= history.length - 1;
        }
    }

    function recordHistory() {
        if (historyApplying || activeQueryType !== 'select' || actionView.hidden === false || customView.hidden === false) {
            return;
        }

        const state = snapshot();
        const serialized = JSON.stringify(state);

        if (historyIndex >= 0 && JSON.stringify(history[historyIndex]) === serialized) {
            return;
        }

        history = history.slice(0, historyIndex + 1);
        history.push(state);
        historyIndex = history.length - 1;

        if (history.length > 40) {
            history.shift();
            historyIndex--;
        }

        updateHistoryButtons();
    }

    function resetHistory() {
        history = [];
        historyIndex = -1;
        updateHistoryButtons();
        recordHistory();
    }

    function undoDesign() {
        recordHistory();
        if (historyIndex <= 0) {
            return;
        }

        historyIndex--;
        historyApplying = true;
        restoreSelectState(history[historyIndex]);
        historyApplying = false;
        hideCheck();
        updateHistoryButtons();
    }

    function redoDesign() {
        if (historyIndex >= history.length - 1) {
            return;
        }

        historyIndex++;
        historyApplying = true;
        restoreSelectState(history[historyIndex]);
        historyApplying = false;
        hideCheck();
        updateHistoryButtons();
    }

    function setFlow(step) {
        document.querySelectorAll('[data-flow-step]').forEach((item) => {
            const value = Number(item.dataset.flowStep);
            item.classList.toggle('is-active', value === step);
            item.classList.toggle('is-done', value < step);
        });
    }

    function wizardStepsForType() {
        return [__c('Type')];
    }

    function wizardTableList() {
        return wizardType === 'select'
            ? tables.filter((table) => wizardTables.has(table.name))
            : tables.filter((table) => table.name === wizardActionTable);
    }

    function wizardAllFieldKeys() {
        const keys = new Set();
        wizardTableList().forEach((table) => {
            table.columns.forEach((column) => {
                if (!column.generated) {
                    keys.add(table.name + '.' + column.name);
                }
            });
        });
        return keys;
    }

    function wizardRenderSteps() {
        wizardSteps.replaceChildren();
        wizardStepsForType().forEach((label, index) => {
            const item = document.createElement('span');
            item.className = 'qb-wizard__step';
            item.dataset.step = String(index + 1);
            item.textContent = label;
            item.classList.toggle('is-active', index === wizardStep);
            item.classList.toggle('is-done', index < wizardStep);
            wizardSteps.append(item);
        });
        wizardBack.disabled = wizardStep === 0;
        const last = wizardStep === wizardStepsForType().length - 1;
        wizardNext.textContent = last ? __c('Continue') : __c('Next');
    }

    function wizardChoice(type, title, description) {
        const label = document.createElement('label');
        label.className = 'qb-wizard__choice';
        const input = document.createElement('input');
        input.type = 'radio';
        input.name = 'qb-wizard-type';
        input.value = type;
        input.checked = wizardType === type;
        input.addEventListener('change', () => {
            wizardType = type;
            wizardFieldsTouched = false;
            wizardStep = 0;
            wizardRender();
        });
        const strong = document.createElement('strong');
        strong.textContent = title;
        const text = document.createElement('p');
        text.textContent = description;
        label.append(input, strong, text);
        return label;
    }

    function wizardRender() {
        wizardRenderSteps();
        wizardBody.replaceChildren();
        wizardError.hidden = true;
        wizardError.textContent = '';
        const steps = wizardStepsForType();

        if (wizardStep === 0) {
            const heading = document.createElement('p');
            heading.className = 'hint';
            heading.textContent = __c('Choose the kind of query. You will build it on the next screen.');
            const grid = document.createElement('div');
            grid.className = 'qb-wizard__choice-grid';
            grid.append(
                wizardChoice('select', __c('Select data'), __c('Choose tables and fields, then filter and sort.')),
                wizardChoice('insert', __c('Insert data'), __c('Add a new row to one table.')),
                wizardChoice('update', __c('Update data'), __c('Change values in existing rows.')),
                wizardChoice('delete', __c('Delete data'), __c('Remove rows from one table.')),
            );
            wizardBody.append(heading, grid);
            return;
        }

        if (wizardStep === 1) {
            if (wizardType === 'select') {
                const hint = document.createElement('p');
                hint.className = 'hint';
                hint.textContent = __c('Choose one or more tables. Foreign-key joins are added automatically.');
                const checks = document.createElement('div');
                checks.className = 'qb-wizard__checks';
                tables.forEach((table) => {
                    const label = document.createElement('label');
                    label.className = 'qb-wizard__check';
                    const input = document.createElement('input');
                    input.type = 'checkbox';
                    input.checked = wizardTables.has(table.name);
                    input.addEventListener('change', () => {
                        input.checked ? wizardTables.add(table.name) : wizardTables.delete(table.name);
                        wizardFieldsTouched = false;
                        wizardFields = new Set();
                    });
                    label.append(input, document.createTextNode(table.name));
                    checks.append(label);
                });
                wizardBody.append(hint, checks);
            } else {
                const hint = document.createElement('p');
                hint.className = 'hint';
                hint.textContent = __c('Choose the table this action should change.');
                const select = document.createElement('select');
                select.className = 'select';
                tables.forEach((table) => {
                    const option = document.createElement('option');
                    option.value = table.name;
                    option.textContent = table.name;
                    option.selected = table.name === wizardActionTable;
                    select.append(option);
                });
                select.addEventListener('change', () => { wizardActionTable = select.value; });
                wizardBody.append(hint, select);
            }
            return;
        }

        if (wizardStep === 2 && wizardType === 'select') {
            if (!wizardFieldsTouched) {
                const all = wizardAllFieldKeys();
                wizardFields = all;
                wizardFieldsTouched = true;
            }

            const hint = document.createElement('p');
            hint.className = 'hint';
            hint.textContent = __c('Untick any fields you do not need. All selected fields are shown.');
            wizardBody.append(hint);

            wizardTableList().forEach((table) => {
                const section = document.createElement('div');
                section.className = 'qb-wizard__section';
                section.textContent = table.name;
                const checks = document.createElement('div');
                checks.className = 'qb-wizard__checks';
                table.columns.forEach((column) => {
                    if (column.generated) {
                        return;
                    }
                    const label = document.createElement('label');
                    label.className = 'qb-wizard__check';
                    const input = document.createElement('input');
                    input.type = 'checkbox';
                    input.value = table.name + '.' + column.name;
                    input.checked = wizardFields.has(input.value);
                    input.addEventListener('change', () => {
                        input.checked ? wizardFields.add(input.value) : wizardFields.delete(input.value);
                    });
                    label.append(input, document.createTextNode(column.name));
                    checks.append(label);
                });
                wizardBody.append(section, checks);
            });
            return;
        }

        const summary = document.createElement('dl');
        summary.className = 'qb-wizard__summary';
        const add = (term, value) => {
            const dt = document.createElement('dt');
            dt.textContent = term;
            const dd = document.createElement('dd');
            dd.textContent = value;
            summary.append(dt, dd);
        };
        add(__c('Type'), wizardType);
        add(__c('Table'), wizardTableList().map((table) => table.name).join(', '));
        if (wizardType === 'select') {
            add(__c('Fields'), String(wizardFields.size));
        }
        wizardBody.append(summary);
    }

    function openWizard() {
        wizardType = ['select', 'insert', 'update', 'delete'].includes(typeSelect.value) ? typeSelect.value : 'select';
        wizardStep = 0;
        wizardTables = new Set(selected.keys());
        wizardActionTable = actionTable.value || tables[0]?.name || '';
        wizardFieldsTouched = false;
        wizardFields = new Set();
        wizard.hidden = false;
        setFlow(1);
        wizardRender();
    }

    function closeWizard() {
        wizard.hidden = true;
    }

    function wizardCanAdvance() {
        if (wizardStep === 0) {
            return ['select', 'insert', 'update', 'delete'].includes(wizardType);
        }
        if (wizardStep === 1) {
            const ok = wizardType === 'select' ? wizardTables.size > 0 : wizardActionTable !== '';

            if (!ok) {
                wizardError.textContent = wizardType === 'select'
                    ? __c('Choose at least one table.')
                    : __c('Choose a table.');
                wizardError.hidden = false;
            }

            return ok;
        }
        if (wizardStep === 2 && wizardType === 'select') {
            const ok = wizardFields.size > 0;

            if (!ok) {
                wizardError.textContent = __c('Choose at least one field.');
                wizardError.hidden = false;
            }

            return ok;
        }
        return true;
    }

    function wizardFinish() {
        closeWizard();
        typeSelect.value = wizardType;

        if (wizardType === 'select') {
            hideAction();
            showView('design');
        } else {
            showAction(wizardType);
        }

        setFlow(2);
    }

    async function buildSql() {
        const version = ++buildVersion;
        const payload = await postJson(root.dataset.buildUrl, buildPayload());

        if (version !== buildVersion) {
            return;
        }

        if (!payload.ok) {
            sqlError.textContent = payload.message || __c('Query failed.');
            sqlError.hidden = false;
            return;
        }

        setSqlText(payload.sql);
        sqlDirty = false;
        builtRevision = designRevision;
        sqlError.hidden = true;
        sqlError.textContent = '';
    }

    let autoBuildTimer = null;

    function scheduleSqlBuild() {
        clearTimeout(autoBuildTimer);
        autoBuildTimer = setTimeout(() => {
            if (!sqlDirty && actionView.hidden && selected.size > 0
                && fields.some((field) => field.show && (Boolean(field.expression) || field.column !== ''))) {
                buildSql();
            }
        }, 180);
    }

    function showView(view) {
        currentView = view;
        const actionMode = ['insert', 'update', 'delete'].includes(actionType) && typeSelect.value === actionType;
        const sqlOnly = ['console', 'append', 'make-table', 'pass-through'].includes(activeQueryType)
            && !actionMode && !customModeActive;

        if (sqlOnly && view === 'design') {
            sqlOnlyView.hidden = false;
            workspace.hidden = true;
            datasheetView.hidden = true;
            actionView.hidden = true;
            designView.hidden = true;
            sqlView.hidden = true;
        } else if (sqlOnly) {
            sqlOnlyView.hidden = true;
            workspace.hidden = false;
            actionView.hidden = true;
            customView.hidden = true;
            designView.hidden = true;
            sqlView.hidden = view !== 'sql';
            datasheetView.hidden = view !== 'datasheet';
        } else if (customModeActive && !actionMode) {
            sqlOnlyView.hidden = true;
            customView.hidden = view !== 'design';
            workspace.hidden = view === 'design';
            datasheetView.hidden = view !== 'datasheet';
            designView.hidden = true;
            sqlView.hidden = view !== 'sql';
        } else if (actionMode) {
            sqlOnlyView.hidden = true;
            actionView.hidden = view !== 'design';
            workspace.hidden = view === 'design';
            datasheetView.hidden = view !== 'datasheet';
            designView.hidden = true;
            sqlView.hidden = view !== 'sql';
        } else {
            sqlOnlyView.hidden = true;
            workspace.hidden = false;
            actionView.hidden = true;
            designView.hidden = view !== 'design';
            sqlView.hidden = view !== 'sql';
            datasheetView.hidden = view !== 'datasheet';
        }

        viewTabs.forEach((tab) => {
            const active = tab.dataset.qbView === view;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        if (view === 'design' && !actionMode) {
            renderCanvas();
            scheduleSqlBuild();
        }

        if (actionMode && view === 'sql') {
            syncActionSql();
        }

        if (customModeActive && view === 'sql') {
            buildCustomType(false);
        }

        if (!actionMode && !customModeActive && view === 'sql' && selected.size > 0
            && fields.some((field) => field.show && (Boolean(field.expression) || field.column !== ''))
            && (!sqlDirty || sqlText.value.trim() === '' || builtRevision !== designRevision)) {
            buildSql();
        }

        setFlow(view === 'datasheet' ? 3 : 2);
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
        setFlow(3);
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
            tab.textContent = '#' + (index + 1) + ' · ' + (set.type || 'SQL');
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

    async function runSql(confirmed = false) {
        const body = new URLSearchParams();
        body.set('_token', root.dataset.csrf);
        body.set('sql', sqlText.value);
        body.set('console', '1');
        if (confirmed) {
            body.set('confirm', '1');
            body.set('ack', '1');
        }

        const payload = await postJson(root.dataset.runSqlUrl, body);
        sqlError.hidden = true;
        sqlError.textContent = '';

        if (payload.types && payload.types.length > 0) {
            sqlType.textContent = payload.types.join(', ');
        }

        if (payload.needs_confirm) {
            sqlConfirmWrap.hidden = false;
            sqlConfirmText.textContent = payload.message || __c('Confirm this write before running it.');
            sqlNeedsAck = Boolean(payload.needs_ack);
            sqlAckWrap.hidden = !sqlNeedsAck;
            sqlAck.checked = false;
            sqlConfirmRun.disabled = sqlNeedsAck;
            return;
        }

        sqlConfirmWrap.hidden = true;

        if (payload.sets) {
            setFlow(3);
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

    function applyActionSpec(spec) {
        const type = String(spec.type || '');
        if (!['insert', 'update', 'delete'].includes(type)) {
            return false;
        }

        typeSelect.value = type;
        activeQueryType = type;
        actionType = type;
        queryDirty = true;
        customModeActive = false;
        showAction(type);
        actionTable.value = String(spec.table || '');
        actionValuesState = (spec.values || []).map((row) => ({
            column: String(row.column || ''),
            value: row.value === null || row.value === undefined ? '' : String(row.value),
            is_null: Boolean(row.is_null),
        }));
        actionWhereState = (spec.where || []).map((row) => ({
            column: String(row.column || ''),
            operator: String(row.operator || '='),
            value: row.value === null || row.value === undefined ? '' : String(row.value),
        }));
        actionMatch.value = spec.match === 'any' ? 'any' : 'all';
        typeLabel.textContent = type === 'insert' ? __c('Insert') : (type === 'update' ? __c('Update') : __c('Delete'));
        tabsBar.hidden = false;
        renderActionRows();
        sqlDirty = false;
        showView('design');
        setFlow(2);

        return true;
    }

    async function applySqlToDesign() {
        const body = new URLSearchParams();
        body.set('_token', root.dataset.csrf);
        body.set('sql', sqlText.value);
        const payload = await postJson(root.dataset.parseUrl, body);
        sqlError.hidden = true;
        sqlError.textContent = '';

        if (!payload.ok) {
            const actionPayload = await postJson(root.dataset.actionParseUrl, body);

            if (actionPayload.ok && applyActionSpec(actionPayload.spec || {})) {
                sqlError.hidden = true;
                return;
            }

            sqlError.textContent = actionPayload.message || payload.message || __c('Query failed.');
            sqlError.hidden = false;
            showParseDialog();
            return false;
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
        filterRoot = { match: 'all', rules: [] };
        sqlDirty = false;
        activeQueryType = 'select';
        customModeActive = false;
        typeSelect.value = 'select';
        actionType = 'select';
        actionView.hidden = true;
        typeLabel.textContent = __c('Select');
        setConsoleChrome(false);
        tabsBar.hidden = false;
        renderAll();
        showView('design');
        return true;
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
            filters: JSON.parse(JSON.stringify(filterRoot)),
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
        queryDirty = false;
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
        filterRoot = query.filters && Array.isArray(query.filters.rules) ? query.filters : { match: 'all', rules: [] };
        renderAll();
        queryDirty = false;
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

    undoButton?.addEventListener('click', undoDesign);
    redoButton?.addEventListener('click', redoDesign);
    document.getElementById('qb-check')?.addEventListener('click', checkQuery);
    document.addEventListener('keydown', (event) => {
        const target = event.target;
        const typing = target instanceof HTMLElement
            && (target.matches('input, textarea, select') || target.isContentEditable);

        if (!typing && (event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'z') {
            event.preventDefault();
            if (event.shiftKey) {
                redoDesign();
            } else {
                undoDesign();
            }
        }
    });

    document.getElementById('qb-toggle-criteria')?.addEventListener('click', (event) => {
        const grid = document.getElementById('qb-grid');
        const toolbar = document.querySelector('.qb-toolbar');
        const simple = grid?.classList.toggle('qb-grid--simple') ?? false;
        toolbar?.classList.toggle('qb-toolbar--advanced', !simple);
        event.currentTarget.textContent = simple ? __c('Advanced criteria') : __c('Hide advanced criteria');
    });
    const moreMenu = document.getElementById('qb-more-menu');
    moreMenu?.querySelectorAll('button').forEach((button) => {
        button.addEventListener('click', () => { moreMenu.open = false; });
    });
    document.addEventListener('click', (event) => {
        if (moreMenu?.open && !moreMenu.contains(event.target)) {
            moreMenu.open = false;
        }
    });
    document.getElementById('qb-calc')?.addEventListener('click', openCalcDialog);
    document.getElementById('qb-calc-cancel')?.addEventListener('click', closeCalcDialog);
    document.getElementById('qb-calc-close')?.addEventListener('click', closeCalcDialog);
    document.getElementById('qb-calc-apply')?.addEventListener('click', applyCalcDialog);
    calcKind?.addEventListener('change', renderCalcBody);
    calcDialog?.addEventListener('click', (event) => { if (event.target === calcDialog) closeCalcDialog(); });
    document.getElementById('qb-summarize')?.addEventListener('click', openSummaryPanel);
    document.getElementById('qb-summary-close')?.addEventListener('click', () => { summaryPanel.hidden = true; });
    summaryFn?.addEventListener('change', updateSummaryFieldState);
    document.getElementById('qb-summary-apply')?.addEventListener('click', applySummary);
    document.getElementById('qb-filter-add')?.addEventListener('click', () => addFilterRule(filterRoot));
    document.getElementById('qb-filter-group')?.addEventListener('click', () => addFilterGroup(filterRoot));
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

    document.addEventListener('input', (event) => {
        if (event.target.closest('#qb-design-view')) {
            hideCheck();
        }
        if (event.target.closest('#qb-action-view, #qb-custom-view, #qb-design-view')) {
            queryDirty = true;
        }
    });
    document.addEventListener('change', (event) => {
        if (event.target.closest('#qb-design-view')) {
            hideCheck();
        }
        if (event.target.closest('#qb-action-view, #qb-custom-view, #qb-design-view')) {
            queryDirty = true;
        }
    });
    document.addEventListener('click', (event) => {
        if (event.target.closest('#qb-action-view button, #qb-custom-view button, #qb-design-view button')) {
            queryDirty = true;
        }
    });
    actionView?.addEventListener('input', () => { queryDirty = true; });
    actionView?.addEventListener('change', () => { queryDirty = true; });
    actionView?.addEventListener('click', (event) => {
        if (event.target.closest('button')) {
            queryDirty = true;
        }
    });
    customView?.addEventListener('input', () => { queryDirty = true; });
    customView?.addEventListener('change', () => { queryDirty = true; });
    customView?.addEventListener('click', (event) => {
        if (event.target.closest('button')) {
            queryDirty = true;
        }
    });

    actionTable?.addEventListener('change', () => {
        resetActionRows();
        if (actionType === 'update') {
            actionExample.textContent = __c('Example: set status to done only where id = 3.');
        } else if (actionType === 'delete') {
            actionExample.textContent = __c('Example: delete rows only where status = test.');
        }
    });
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
    customBuild?.addEventListener('click', buildCustomType);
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

    flowType?.addEventListener('click', showTypePicker);
    document.getElementById('qb-help-select')?.addEventListener('click', () => openQueryType('select'));
    document.getElementById('qb-wizard-open')?.addEventListener('click', openWizard);
    document.getElementById('qb-wizard-close')?.addEventListener('click', closeWizard);
    document.getElementById('qb-wizard-cancel')?.addEventListener('click', closeWizard);
    wizardBack?.addEventListener('click', () => {
        if (wizardStep > 0) {
            wizardStep--;
            wizardRender();
        }
    });
    wizardNext?.addEventListener('click', () => {
        if (!wizardCanAdvance()) {
            return;
        }

        if (wizardStep === wizardStepsForType().length - 1) {
            wizardFinish();
        } else {
            wizardStep++;
            wizardRender();
        }
    });
    wizard?.addEventListener('click', (event) => {
        if (event.target === wizard) {
            closeWizard();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && wizard && !wizard.hidden) {
            closeWizard();
        }
    });

    document.getElementById('qb-sql-only-open')?.addEventListener('click', () => showView('sql'));
    document.getElementById('qb-run')?.addEventListener('click', runDesign);
    document.getElementById('qb-run-datasheet')?.addEventListener('click', runDesign);
    document.getElementById('qb-run-sql')?.addEventListener('click', () => runSql(false));
    sqlConfirmRun?.addEventListener('click', () => runSql(true));
    sqlConfirmCancel?.addEventListener('click', () => {
        sqlConfirmWrap.hidden = true;
        sqlAck.checked = false;
    });
    sqlAck?.addEventListener('change', () => {
        sqlConfirmRun.disabled = sqlNeedsAck && !sqlAck.checked;
    });
    document.getElementById('qb-refresh-sql')?.addEventListener('click', buildSql);
    document.getElementById('qb-apply-sql')?.addEventListener('click', applySqlToDesign);
    sqlText?.addEventListener('input', () => {
        sqlDirty = true;
        queryDirty = true;
        buildVersion++;
        sqlError.hidden = true;
        sqlConfirmWrap.hidden = true;
        hideCheck();
        detectSqlType();
    });
    viewTabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const view = tab.dataset.qbView;

            if (view === 'design' && currentView === 'sql' && sqlDirty) {
                applySqlToDesign();
                return;
            }

            showView(view);
        });
    });
    document.addEventListener('click', (event) => {
        const anchor = event.target.closest('a[href]');

        if (!anchor || anchor.closest('.qb-leave-dialog') || anchor.hasAttribute('download')
            || anchor.target === '_blank' || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        if (!isQueryDirty() || anchor.href.startsWith('javascript:') || anchor.href.endsWith('#')) {
            return;
        }

        event.preventDefault();
        showLeaveDialog(anchor.href);
    });

    window.addEventListener('beforeunload', (event) => {
        saveDraft();
        if (!allowLeave && isQueryDirty()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    draftRestore?.addEventListener('click', () => {
        const draft = loadDraft();
        if (draft) {
            restoreDraftState(draft);
        }
        draftDialog.hidden = true;
    });
    draftDiscard?.addEventListener('click', () => {
        clearDraft();
        draftDialog.hidden = true;
    });
    leaveStay?.addEventListener('click', () => { leaveDialog.hidden = true; pendingHref = null; });
    leaveConfirm?.addEventListener('click', () => {
        if (pendingHref) {
            clearDraft();
            allowLeave = true;
            location.href = pendingHref;
        }
    });
    parseStay?.addEventListener('click', () => { parseDialog.hidden = true; });
    parseSwitch?.addEventListener('click', () => {
        parseDialog.hidden = true;
        sqlDirty = false;
        showView('design');
    });

    historyTimer = window.setInterval(recordHistory, 700);
    resetHistory();
    renderTypePicker();
    renderSaved();
    renderAll();
    const initialType = new URLSearchParams(location.search).get('type');
    if (initialType && queryKinds.some((entry) => entry.value === initialType)) {
        openQueryType(initialType);
    } else {
        showView('design');
        showTypePicker();
    }

    const savedDraft = loadDraft();
    if (savedDraft && draftHasContent(savedDraft)) {
        const draftKind = queryKinds.find((entry) => entry.value === savedDraft.type);
        draftMeta.textContent = __c('Draft saved') + ' · ' + new Date(savedDraft.saved_at).toLocaleString() + ' · ' + __c(draftKind ? draftKind.label : (savedDraft.type || 'Select'));
        draftDialog.hidden = false;
    }

    window.setInterval(() => {
        if (!draftDialog.hidden) {
            return;
        }
        saveDraft();
    }, 1800);

    const draft = root.dataset.draftSql || '';
    if (draft.trim() !== '') {
        setSqlText(draft);
        sqlDirty = true;
        builtRevision = designRevision;
        showView('sql');
    }
})();
