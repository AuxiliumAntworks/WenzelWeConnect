(function () {
    'use strict';
    document.querySelectorAll('[data-wemail-mailbox-switch]').forEach(function (select) {
        select.addEventListener('change', function () {
            var target = new URL(select.value, window.location.origin);
            if (target.origin === window.location.origin && target.pathname === '/mail') {
                window.location.assign(target.href);
            }
        });
    });
}());
