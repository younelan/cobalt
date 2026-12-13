(function () {
    'use strict';

    const name = document.getElementById('object-name');
    const definition = document.getElementById('object-definition');

    if (!name || !definition || name.readOnly) {
        return;
    }

    let previous = name.value;

    name.addEventListener('input', () => {
        const next = name.value.trim() || previous;

        if (next !== previous) {
            definition.value = definition.value.split(previous).join(next);
            previous = next;
        }
    });
})();
