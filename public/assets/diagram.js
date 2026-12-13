(function () {
    'use strict';

    const erd = document.getElementById('erd');
    const dataNode = document.getElementById('erd-data');
    const columnsNode = document.getElementById('erd-columns');

    if (!erd || !dataNode) {
        return;
    }

    const data = JSON.parse(dataNode.textContent || '{"tables":[],"edges":[]}');
    const columnsByTable = columnsNode ? JSON.parse(columnsNode.textContent || '{}') : {};
    const viewport = document.getElementById('erd-viewport');
    const canvas = document.getElementById('erd-canvas');
    const cards = document.getElementById('erd-cards');
    const svg = document.getElementById('erd-edges');
    const zoomLabel = document.getElementById('erd-zoom');
    const key = 'cobalt_erd:' + location.pathname;
    const cardWidth = 230;

    const positions = {};
    let zoom = 1;
    let pan = { x: 0, y: 0 };
    let drag = null;

    const cardMap = {};

    function canvasPoint(event) {
        const rect = viewport.getBoundingClientRect();

        return {
            x: (event.clientX - rect.left - pan.x) / zoom,
            y: (event.clientY - rect.top - pan.y) / zoom,
        };
    }

    function createCard(table) {
        const card = document.createElement('div');
        card.className = 'erd-card';
        card.dataset.table = table.name;

        const head = document.createElement('div');
        head.className = 'erd-card__head';
        const name = document.createElement('span');
        name.className = 'erd-card__name';
        name.textContent = table.name;
        const rows = document.createElement('span');
        rows.className = 'erd-card__rows';
        rows.textContent = String(table.rows || 0);
        head.append(name, rows);

        const list = document.createElement('div');
        list.className = 'erd-card__columns';

        table.columns.forEach((column) => {
            const row = document.createElement('div');
            row.className = 'erd-column' + (column.pk ? ' is-pk' : '') + (column.fk ? ' is-fk' : '');
            row.dataset.column = column.name;

            const flag = document.createElement('span');
            flag.className = 'erd-column__flag';
            flag.textContent = column.pk ? 'PK' : (column.fk ? 'FK' : '');

            const label = document.createElement('span');
            label.className = 'erd-column__name';
            label.textContent = column.name;

            const type = document.createElement('span');
            type.className = 'erd-column__type';
            type.textContent = column.type;

            row.append(flag, label, type);
            list.append(row);
        });

        if (table.structureUrl) {
            const actions = document.createElement('span');
            actions.className = 'erd-card__actions';
            const structure = document.createElement('a');
            structure.href = table.structureUrl;
            structure.className = 'erd-card__link';
            structure.title = __c('Structure');
            structure.textContent = '⋯';
            structure.addEventListener('pointerdown', (event) => event.stopPropagation());
            actions.append(structure);

            if (table.addColumnUrl) {
                const addColumn = document.createElement('a');
                addColumn.href = table.addColumnUrl;
                addColumn.className = 'erd-card__link';
                addColumn.title = __c('Add column');
                addColumn.textContent = '＋';
                addColumn.addEventListener('pointerdown', (event) => event.stopPropagation());
                actions.append(addColumn);
            }

            head.append(actions);
            head.addEventListener('dblclick', () => { location.href = table.structureUrl; });
        }

        card.append(head, list);
        cards.append(card);
        cardMap[table.name] = card;

        head.addEventListener('pointerdown', (event) => {
            event.preventDefault();
            event.stopPropagation();
            drag = {
                type: 'card',
                name: table.name,
                startX: event.clientX,
                startY: event.clientY,
                origin: { ...positions[table.name] },
            };
            card.classList.add('is-dragging');
            head.setPointerCapture(event.pointerId);
        });

        table.columns.forEach((column) => {
            const row = list.querySelector('[data-column="' + (window.CSS ? CSS.escape(column.name) : column.name) + '"]');

            if (!row) {
                return;
            }

            row.addEventListener('pointerdown', (event) => {
                if (event.button !== 0) {
                    return;
                }

                event.preventDefault();
                event.stopPropagation();
                const position = positions[table.name];

                if (!position) {
                    return;
                }

                const start = {
                    x: position.x + cardWidth,
                    y: position.y + columnY(card, column.name),
                };
                const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                path.setAttribute('class', 'erd-connect');
                path.setAttribute('d', 'M ' + start.x + ' ' + start.y + ' L ' + start.x + ' ' + start.y);
                svg.append(path);
                drag = {
                    type: 'connect',
                    fromTable: table.name,
                    fromColumn: column.name,
                    fromPk: column.pk,
                    start,
                    path,
                };
            });
        });

        return card;
    }

    function layout() {
        const saved = localStorage.getItem(key);

        if (saved) {
            try {
                const parsed = JSON.parse(saved);
                Object.assign(positions, parsed);
            } catch (ignored) {}
        }

        const missing = data.tables.filter((table) => !positions[table.name]);

        if (missing.length > 0) {
            const perColumn = Math.max(1, Math.ceil(Math.sqrt(data.tables.length)));
            const columnY = [];
            let maxX = 0;

            data.tables.forEach((table, index) => {
                if (positions[table.name]) {
                    return;
                }

                const column = index % perColumn;
                const card = cardMap[table.name];
                const height = card ? card.offsetHeight : 120;
                const x = 40 + column * (cardWidth + 90);
                const y = columnY[column] || 40;
                positions[table.name] = { x, y };
                columnY[column] = y + height + 50;
                maxX = Math.max(maxX, x + cardWidth);
            });
        }

        Object.entries(positions).forEach(([name, position]) => {
            const card = cardMap[name];

            if (card) {
                card.style.left = position.x + 'px';
                card.style.top = position.y + 'px';
            }
        });

        const width = Math.max(...Object.values(positions).map((p) => p.x), 600) + cardWidth + 200;
        const height = Math.max(...Object.values(positions).map((p) => p.y), 400) + 400;
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';
        svg.setAttribute('width', String(width));
        svg.setAttribute('height', String(height));
        drawEdges();
    }

    function columnY(card, columnName) {
        if (!card) {
            return null;
        }

        const column = card.querySelector('[data-column="' + (window.CSS ? CSS.escape(columnName) : columnName) + '"]');
        const header = card.querySelector('.erd-card__head');
        const headerHeight = header ? header.offsetHeight : 34;

        if (!column) {
            return headerHeight / 2;
        }

        return headerHeight + column.offsetTop + column.offsetHeight / 2;
    }

    function drawEdges() {
        svg.innerHTML = '';
        const markerId = 'erd-arrow';
        const defs = document.createElementNS('http://www.w3.org/2000/svg', 'defs');
        defs.innerHTML = '<marker id="' + markerId + '" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto"><path d="M 0 0 L 10 5 L 0 10 z" fill="currentColor"/></marker>';
        svg.append(defs);

        data.edges.forEach((edge) => {
            const from = positions[edge.from];
            const to = positions[edge.to];
            const fromCard = cardMap[edge.from];
            const toCard = cardMap[edge.to];

            if (!from || !to || !fromCard || !toCard) {
                return;
            }

            const sourceY = columnY(fromCard, edge.fromColumns[0]);
            const targetY = columnY(toCard, edge.toColumns[0]);
            const rightward = to.x >= from.x;
            const x1 = rightward ? from.x + cardWidth : from.x;
            const x2 = rightward ? to.x : to.x + cardWidth;
            const y1 = from.y + sourceY;
            const y2 = to.y + targetY;
            const dx = Math.max(50, Math.abs(x2 - x1) * 0.45);

            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', 'M ' + x1 + ' ' + y1 + ' C ' + (x1 + (rightward ? dx : -dx)) + ' ' + y1 + ', ' + (x2 - (rightward ? dx : -dx)) + ' ' + y2 + ', ' + x2 + ' ' + y2);
            path.setAttribute('class', 'erd-edge');
            path.setAttribute('marker-end', 'url(#' + markerId + ')');

            const title = document.createElementNS('http://www.w3.org/2000/svg', 'title');
            title.textContent = edge.name + ' (' + edge.fromColumns.join(', ') + ' → ' + edge.to + '(' + edge.toColumns.join(', ') + '))';
            path.append(title);
            svg.append(path);

            const dot = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            dot.setAttribute('cx', String(x1));
            dot.setAttribute('cy', String(y1));
            dot.setAttribute('r', '2.6');
            dot.setAttribute('class', 'erd-edge-dot');
            svg.append(dot);
        });
    }

    function applyTransform() {
        canvas.style.transform = 'translate(' + pan.x + 'px, ' + pan.y + 'px) scale(' + zoom + ')';
        zoomLabel.textContent = Math.round(zoom * 100) + '%';
    }

    function savePositions() {
        try {
            localStorage.setItem(key, JSON.stringify(positions));
        } catch (ignored) {}
    }

    function fit() {
        const points = Object.values(positions);

        if (points.length === 0) {
            return;
        }

        const minX = Math.min(...points.map((p) => p.x));
        const minY = Math.min(...points.map((p) => p.y));
        const maxX = Math.max(...points.map((p) => p.x)) + cardWidth;
        const maxY = Math.max(...points.map((p) => p.y)) + 300;
        const width = maxX - minX;
        const height = maxY - minY;
        const availableW = viewport.clientWidth - 80;
        const availableH = viewport.clientHeight - 80;
        zoom = Math.max(0.3, Math.min(1.2, Math.min(availableW / width, availableH / height)));
        pan = {
            x: (viewport.clientWidth - width * zoom) / 2 - minX * zoom,
            y: (viewport.clientHeight - height * zoom) / 2 - minY * zoom,
        };
        applyTransform();
    }

    viewport.addEventListener('pointerdown', (event) => {
        if (event.target.closest('.erd-card')) {
            return;
        }
        drag = { type: 'pan', startX: event.clientX - pan.x, startY: event.clientY - pan.y };
        viewport.classList.add('is-panning');
    });

    window.addEventListener('pointermove', (event) => {
        if (!drag) {
            return;
        }

        if (drag.type === 'connect') {
            const point = canvasPoint(event);
            drag.path.setAttribute('d', 'M ' + drag.start.x + ' ' + drag.start.y + ' L ' + point.x + ' ' + point.y);
        } else if (drag.type === 'card') {
            positions[drag.name] = {
                x: drag.origin.x + (event.clientX - drag.startX) / zoom,
                y: drag.origin.y + (event.clientY - drag.startY) / zoom,
            };
            const card = cardMap[drag.name];
            card.style.left = positions[drag.name].x + 'px';
            card.style.top = positions[drag.name].y + 'px';
            drawEdges();
        } else {
            pan = { x: event.clientX - drag.startX, y: event.clientY - drag.startY };
            applyTransform();
        }
    });

    window.addEventListener('pointerup', (event) => {
        if (!drag) {
            return;
        }

        if (drag.type === 'connect') {
            drag.path.remove();
            const target = document.elementFromPoint(event.clientX, event.clientY);
            const targetColumn = target?.closest('.erd-column');
            const targetCard = targetColumn?.closest('.erd-card');

            if (targetColumn && targetCard) {
                const toTable = targetCard.dataset.table;
                const toColumn = targetColumn.dataset.column;

                if (toTable && !(toTable === drag.fromTable && toColumn === drag.fromColumn)) {
                    let fromTable = drag.fromTable;
                    let fromColumn = drag.fromColumn;
                    const toPrimary = targetColumn.classList.contains('is-pk');

                    // Dragging from a primary key to a foreign key means the relation runs the
                    // other way; swap so the foreign key is created on the child table.
                    if (drag.fromPk && !toPrimary) {
                        fromTable = toTable;
                        fromColumn = toColumn;
                        openRelationship(fromTable, fromColumn, drag.fromTable, drag.fromColumn);
                    } else {
                        openRelationship(fromTable, fromColumn, toTable, toColumn);
                    }
                }
            }

            drag = null;
            return;
        }

        if (drag.type === 'card') {
            cardMap[drag.name]?.classList.remove('is-dragging');
            savePositions();
        }

        drag = null;
        viewport.classList.remove('is-panning');
    });

    viewport.addEventListener('wheel', (event) => {
        event.preventDefault();

        // Trackpad/wheel scroll pans; Ctrl/Cmd + wheel zooms at the pointer.
        if (!event.ctrlKey && !event.metaKey) {
            pan = { x: pan.x - event.deltaX, y: pan.y - event.deltaY };
            applyTransform();
            return;
        }

        const next = Math.max(0.3, Math.min(2, zoom + (event.deltaY < 0 ? 0.1 : -0.1)));
        const rect = viewport.getBoundingClientRect();
        const px = event.clientX - rect.left;
        const py = event.clientY - rect.top;
        pan = {
            x: px - (px - pan.x) * (next / zoom),
            y: py - (py - pan.y) * (next / zoom),
        };
        zoom = next;
        applyTransform();
    }, { passive: false });

    document.getElementById('erd-zoom-in')?.addEventListener('click', () => { zoom = Math.min(2, zoom + 0.1); applyTransform(); });
    document.getElementById('erd-zoom-out')?.addEventListener('click', () => { zoom = Math.max(0.3, zoom - 0.1); applyTransform(); });
    document.getElementById('erd-fit')?.addEventListener('click', fit);
    document.getElementById('erd-reset')?.addEventListener('click', () => {
        localStorage.removeItem(key);
        location.reload();
    });

    data.tables.forEach(createCard);
    layout();
    fit();

    // Relationship form helpers
    const panel = document.getElementById('relationship-panel');
    const addButton = document.getElementById('erd-add');
    const cancelButton = document.getElementById('erd-cancel');
    const tableSelect = document.getElementById('fk-table');
    const referenceSelect = document.getElementById('fk-reference');
    const fromList = document.getElementById('fk-from-columns');
    const toList = document.getElementById('fk-to-columns');
    const nameInput = document.getElementById('fk-name');

    function fillList(list, tableName) {
        if (!list) {
            return;
        }
        list.innerHTML = '';
        (columnsByTable[tableName] || []).forEach((column) => {
            const option = document.createElement('option');
            option.value = column;
            list.append(option);
        });
    }

    function refreshSuggestions() {
        fillList(fromList, tableSelect?.value || '');
        fillList(toList, (referenceSelect?.value || '').split('.').pop());
    }

    function openRelationship(fromTable, fromColumn, toTable, toColumn) {
        if (!panel || !tableSelect || !referenceSelect || !fromList || !toList) {
            return;
        }

        panel.open = true;
        tableSelect.value = fromTable;
        fromList.innerHTML = '';

        (columnsByTable[fromTable] || []).forEach((column) => {
            const option = document.createElement('option');
            option.value = column;
            fromList.append(option);
        });

        const fromInput = document.getElementById('fk-columns');
        const targetInput = document.getElementById('fk-referenced-columns');

        if (fromInput) {
            fromInput.value = fromColumn;
        }

        const referenceOption = Array.from(referenceSelect.options).find((option) => option.value.endsWith('.' + toTable));

        if (referenceOption) {
            referenceSelect.value = referenceOption.value;
        }

        toList.innerHTML = '';
        (columnsByTable[toTable] || []).forEach((column) => {
            const option = document.createElement('option');
            option.value = column;
            toList.append(option);
        });

        if (targetInput) {
            targetInput.value = toColumn;
        }

        if (nameInput && !nameInput.value) {
            nameInput.value = ('fk_' + fromTable + '_' + fromColumn).replace(/[^A-Za-z0-9_]+/g, '_');
        }

        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    addButton?.addEventListener('click', () => {
        if (panel) {
            panel.open = true;
            panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        refreshSuggestions();
    });
    cancelButton?.addEventListener('click', () => { if (panel) { panel.open = false; } });
    tableSelect?.addEventListener('change', refreshSuggestions);
    referenceSelect?.addEventListener('change', refreshSuggestions);
    refreshSuggestions();
})();
