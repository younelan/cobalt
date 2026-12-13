(function () {
    'use strict';

    const toggle = document.getElementById('mobile-nav-toggle');
    const app = document.querySelector('.app');
    const sidebar = document.getElementById('app-sidebar');
    const backdrop = document.querySelector('.sidebar-backdrop');

    if (!toggle || !app || !sidebar) {
        return;
    }

    const setOpen = (open) => {
        app.classList.toggle('nav-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.textContent = open ? '✕' : '☰';
        document.body.classList.toggle('nav-open', open);
    };

    toggle.addEventListener('click', () => setOpen(!app.classList.contains('nav-open')));
    backdrop?.addEventListener('click', () => setOpen(false));
    sidebar.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => setOpen(false)));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            setOpen(false);
        }
    });
    window.addEventListener('resize', () => {
        if (window.innerWidth > 860) {
            setOpen(false);
        }
    });
})();
