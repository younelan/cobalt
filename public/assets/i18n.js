(function () {
    'use strict';

    const node = document.getElementById('cobalt-i18n');
    let strings = {};

    try {
        strings = node ? JSON.parse(node.textContent || '{}') : {};
    } catch (error) {
        strings = {};
    }

    window.__c = function (key, vars) {
        let message = Object.prototype.hasOwnProperty.call(strings, key) ? strings[key] : key;

        Object.keys(vars || {}).forEach((name) => {
            message = message.replaceAll('{' + name + '}', String(vars[name]));
        });

        return message;
    };
})();
