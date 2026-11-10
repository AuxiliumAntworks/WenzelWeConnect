// "Fenster schließen" für Seiten, die in einem eigenen Tab/Fenster geöffnet wurden.
// Lässt der Browser das Schließen per Skript nicht zu (z. B. Tab ohne Opener mit mehreren
// Verlaufseinträgen), wird der zugehörige Hinweis [data-window-close-hint] eingeblendet.
(function () {
    'use strict';
    document.querySelectorAll('[data-window-close]').forEach(function (button) {
        button.addEventListener('click', function () {
            window.close();
            window.setTimeout(function () {
                if (window.closed) return;
                const scope = button.closest('[data-window-close-scope]') || document;
                const hint = scope.querySelector('[data-window-close-hint]');
                if (hint) hint.hidden = false;
            }, 300);
        });
    });
})();
