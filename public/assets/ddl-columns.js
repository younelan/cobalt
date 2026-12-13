(function () {
    'use strict';

    document.querySelectorAll('[data-column-editor]').forEach((editor) => {
        const rows = editor.querySelector('[data-column-rows]');
        const template = editor.querySelector('template[data-column-template]');
        const add = editor.querySelector('[data-add-column]');

        if (!rows || !template || !add) {
            return;
        }

        let next = Number(rows.dataset.nextIndex || rows.children.length);

        const resetRow = (row) => {
            row.querySelectorAll('input').forEach((input) => {
                if (input.type === 'checkbox') {
                    input.checked = false;
                } else {
                    input.value = '';
                }
            });
            row.querySelectorAll('select').forEach((select) => { select.selectedIndex = 0; });
        };

        const bindRemove = (row) => {
            row.querySelector('[data-remove-column]')?.addEventListener('click', () => {
                if (rows.children.length <= 1) {
                    resetRow(row);
                    return;
                }
                row.remove();
            });
        };

        rows.querySelectorAll(':scope > tr').forEach(bindRemove);

        add.addEventListener('click', () => {
            const wrapper = document.createElement('tbody');
            wrapper.innerHTML = template.innerHTML.trim().replaceAll('__INDEX__', String(next++));
            const row = wrapper.firstElementChild;

            if (!row) {
                return;
            }

            rows.append(row);
            bindRemove(row);
            row.querySelector('input[name*="[name]"]')?.focus();
        });
    });
})();
