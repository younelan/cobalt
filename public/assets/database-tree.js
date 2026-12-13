(function () {
    'use strict';

    const input = document.getElementById('db-filter');
    const tree = document.querySelector('.db-tree-wrap');
    const empty = document.getElementById('db-no-results');

    if (!input || !tree) {
        return;
    }

    const items = Array.from(tree.querySelectorAll('.db-tree__item'));
    const groups = Array.from(tree.querySelectorAll('.db-tree__group'));

    const filter = () => {
        const query = input.value.trim().toLowerCase();
        const matchingGroups = groups.filter((group) => (group.dataset.group || '').toLowerCase().includes(query));

        items.forEach((item) => {
            const nameMatches = (item.dataset.name || '').includes(query);
            const groupMatches = matchingGroups.some((group) => group.contains(item));
            item.hidden = query !== '' && !nameMatches && !groupMatches;
        });

        groups.slice().reverse().forEach((group) => {
            const visible = group.querySelectorAll('.db-tree__item:not([hidden])').length;
            group.hidden = query !== '' && visible === 0;

            const details = group.querySelector(':scope > details');
            if (query !== '' && visible > 0 && details) {
                details.open = true;
            }
        });

        if (empty) {
            empty.hidden = !(query !== '' && items.every((item) => item.hidden));
        }
    };

    input.addEventListener('input', filter);
    input.addEventListener('search', filter);
})();
