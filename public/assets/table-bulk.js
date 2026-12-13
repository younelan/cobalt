(function () {
    'use strict';

    const form = document.getElementById('table-bulk');
    if (!form) {
        return;
    }

    const boxes = () => Array.from(form.querySelectorAll('.table-select'));
    const all = document.getElementById('table-select-all');
    const count = document.getElementById('table-bulk-count');
    const bar = document.getElementById('table-bulk-bar');
    const hint = document.getElementById('table-bulk-hint');
    const action = document.getElementById('table-bulk-action');
    const target = document.getElementById('table-bulk-target');
    const includeData = form.querySelector('[name="include_data"]');
    const includeForeignKeys = form.querySelector('[name="include_foreign_keys"]');
    const includeTriggers = form.querySelector('[name="include_triggers"]');
    const clear = form.querySelector('[data-bulk-clear]');

    const refresh = () => {
        const selected = boxes().filter((box) => box.checked).length;
        if (count) {
            count.textContent = String(selected);
        }
        if (bar) {
            bar.hidden = selected === 0;
        }
        if (hint) {
            hint.hidden = selected === 0;
        }
        if (all) {
            all.checked = selected > 0 && selected === boxes().length;
            all.indeterminate = selected > 0 && selected < boxes().length;
        }
    };

    all?.addEventListener('change', () => {
        boxes().forEach((box) => { box.checked = all.checked; });
        refresh();
    });

    boxes().forEach((box) => box.addEventListener('change', refresh));

    clear?.addEventListener('click', () => {
        boxes().forEach((box) => { box.checked = false; });
        if (all) {
            all.checked = false;
            all.indeterminate = false;
        }
        refresh();
    });

    action?.addEventListener('change', () => {
        const copying = ['copy', 'move'].includes(action.value);
        if (target) {
            target.disabled = !copying;
        }
        if (includeData) {
            includeData.disabled = action.value !== 'copy';
        }
        if (includeForeignKeys) {
            includeForeignKeys.disabled = action.value !== 'copy';
        }
        if (includeTriggers) {
            includeTriggers.disabled = action.value !== 'copy';
        }
    });

    action?.dispatchEvent(new Event('change'));
    refresh();
})();
