(function () {
    'use strict';

    const boxes = () => Array.from(document.querySelectorAll('.column-select'));
    const selectAll = document.getElementById('columns-select-all');
    const count = document.getElementById('columns-count');
    const clear = document.getElementById('columns-clear');
    const index = document.getElementById('columns-index');

    if (!selectAll || !count) {
        return;
    }

    const refresh = () => {
        count.textContent = String(boxes().filter((box) => box.checked).length);
    };

    selectAll.addEventListener('change', () => {
        boxes().forEach((box) => { box.checked = selectAll.checked; });
        refresh();
    });

    boxes().forEach((box) => box.addEventListener('change', refresh));

    clear?.addEventListener('click', () => {
        boxes().forEach((box) => { box.checked = false; });
        selectAll.checked = false;
        refresh();
    });

    index?.addEventListener('click', () => {
        const columns = boxes().filter((box) => box.checked).map((box) => box.value);
        if (columns.length === 0) {
            return;
        }
        location.href = index.dataset.url + '?columns=' + encodeURIComponent(columns.join(','));
    });
})();
