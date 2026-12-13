(function () {
    'use strict';

    const input = document.getElementById('qb-db-filter');
    const grid = document.getElementById('qb-db-grid');
    const count = document.getElementById('qb-db-count');

    if (!input || !grid) {
        return;
    }

    const cards = Array.from(grid.querySelectorAll('.qb-db-card'));
    const total = cards.length;

    input.addEventListener('input', () => {
        const needle = input.value.trim().toLowerCase();
        let visible = 0;

        cards.forEach((card) => {
            const match = needle === '' || (card.dataset.name || '').includes(needle);
            card.hidden = !match;
            if (match) {
                visible++;
            }
        });

        if (count) {
            count.textContent = visible + ' / ' + total;
        }
    });
})();
