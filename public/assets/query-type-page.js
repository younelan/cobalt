(function () {
    'use strict';

    const root = document.getElementById('qb-types');
    const cards = document.getElementById('qb-type-cards');
    if (!root || !cards) {
        return;
    }

    const base = root.dataset.databaseUrl || '/query/database';
    const types = [
        ['select', 'Select', 'Pick tables and fields, filter, sort and run a datasheet.', 'read', 'select', 'List all sites with their owners.', 'Guided'],
        ['crosstab', 'Crosstab', 'Summarise rows against columns with totals.', 'read', 'crosstab', 'Sites per owner per status.', 'Guided'],
        ['find-duplicates', 'Find Duplicates', 'Find rows sharing the same key values.', 'read', 'duplicate', 'Find the same email twice.', 'Guided'],
        ['find-unmatched', 'Find Unmatched', 'Find rows with no matching row in another table.', 'read', 'unmatched', 'Users without any site.', 'Guided'],
        ['union', 'Union', 'Combine two or more SELECT results.', 'read', 'union', 'Combine archived and active lists.', 'Guided'],
        ['insert', 'Insert', 'Add a new row by filling in values.', 'change', 'append', 'Add a new site record.', 'Guided'],
        ['append', 'Append', 'Add rows from one table into another table.', 'change', 'append', 'Archive finished tasks.', 'SQL'],
        ['update', 'Update', 'Change values in existing rows.', 'change', 'update', 'Set selected tasks to done.', 'Guided'],
        ['delete', 'Delete', 'Remove rows from one table.', 'change', 'delete', 'Remove test rows.', 'Guided'],
        ['make-table', 'Make Table', 'Create a new table from a query.', 'change', 'table', 'Save a snapshot of results.', 'SQL'],
        ['pass-through', 'Pass-Through', 'Send SQL directly to the database.', 'advanced', 'code', 'Run database-specific SQL.', 'SQL'],
        ['console', 'SQL / Console', 'Paste SELECT, INSERT, UPDATE, DELETE or DDL. The type is detected automatically.', 'advanced', 'code', 'Paste SQL and run it.', 'Console'],
    ];

    const groups = {
        read: ['Read & analyse', 'Get answers without changing data.'],
        change: ['Change data', 'Add, edit or remove rows.'],
        advanced: ['Advanced', 'Write SQL directly.'],
    };

    const icons = {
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

    function icon(name) {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (icons[name] || icons.select) + '</svg>';
    }

    Object.keys(groups).forEach((group) => {
        const section = document.createElement('section');
        section.className = 'qb-type-group';
        const heading = document.createElement('div');
        heading.className = 'qb-type-group__head';
        const title = document.createElement('h3');
        title.textContent = __c(groups[group][0]);
        const subtitle = document.createElement('p');
        subtitle.textContent = __c(groups[group][1]);
        heading.append(title, subtitle);
        const grid = document.createElement('div');
        grid.className = 'qb-type-grid';

        types.filter((item) => item[3] === group).forEach(([value, label, description, , iconName, example, badge]) => {
            const link = document.createElement('a');
            link.className = 'qb-type-card qb-type-card--' + (badge === 'Console' ? 'console-flow' : badge === 'SQL' ? 'sql' : 'visual');
            link.href = base + '?type=' + encodeURIComponent(value);
            link.innerHTML = '<span class="qb-type-card__icon">' + icon(iconName) + '</span>'
                + '<span class="qb-type-card__body"><strong>' + __c(label) + '</strong>'
                + '<span>' + __c(description) + '</span><em>' + __c(example) + '</em></span>'
                + '<small class="qb-type-card__badge">' + __c(badge) + '</small>';
            grid.append(link);
        });

        section.append(heading, grid);
        cards.append(section);
    });
})();
