(function () {
    'use strict';

    var app = document.querySelector('[data-wemail-app]');
    if (!app) return;
    var toggle = app.querySelector('[data-wemail-folders-toggle]');
    var closeButtons = document.querySelectorAll('[data-wemail-folders-close]');
    var storageKey = 'wemail.folder-pane-collapsed';

    function isCompact() {
        return window.matchMedia('(max-width: 900px)').matches;
    }

    function setOpen(open) {
        app.classList.toggle('is-folders-collapsed', !open && !isCompact());
        app.classList.toggle('is-folders-open', open && isCompact());
        if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (!isCompact()) localStorage.setItem(storageKey, open ? '0' : '1');
    }

    if (!isCompact() && localStorage.getItem(storageKey) === '1') setOpen(false);
    if (toggle) toggle.addEventListener('click', function () {
        setOpen(isCompact() ? !app.classList.contains('is-folders-open') : app.classList.contains('is-folders-collapsed'));
    });
    closeButtons.forEach(function (button) { button.addEventListener('click', function () { setOpen(false); }); });
    window.addEventListener('resize', function () {
        if (!isCompact()) app.classList.remove('is-folders-open');
    });
})();
