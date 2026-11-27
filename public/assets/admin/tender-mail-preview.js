/* Mail-Vorschau der Ausschreibungsabgabe (Nutzerauftrag 26.11.2026): nur lesend, kein Versand. */
(function () {
    'use strict';
    document.querySelectorAll('[data-tender-mail-preview-open]').forEach(function (button) {
        var form = button.closest('form');
        var modal = document.getElementById(button.getAttribute('aria-controls') || '');
        if (!form || !modal) return;
        var status = modal.querySelector('[data-tender-mail-preview-status]');
        var meta = modal.querySelector('[data-tender-mail-preview-meta]');
        var frame = modal.querySelector('[data-tender-mail-preview-frame]');
        var recipient = modal.querySelector('[data-tender-mail-preview-recipient]');
        var subject = modal.querySelector('[data-tender-mail-preview-subject]');
        var request = 0;

        function alertBox(text, type) {
            var box = document.createElement('div');
            box.className = 'wc-alert wc-alert--' + type;
            box.setAttribute('role', type === 'danger' ? 'alert' : 'status');
            var icon = document.createElement('span');
            icon.setAttribute('aria-hidden', 'true');
            icon.setAttribute('uk-icon', { danger: 'ban', warning: 'warning', info: 'info' }[type] || 'info');
            var message = document.createElement('div');
            message.textContent = text;
            box.append(icon, message);
            return box;
        }

        function editorBody() {
            var textarea = form.querySelector('textarea[name="body"]');
            if (!textarea) return Promise.resolve('');
            var editor = textarea._wenzelEditorJS;
            if (!editor) return Promise.resolve(textarea.value);
            return editor.isReady.then(function () { return editor.save(); }).then(function (data) { return JSON.stringify(data); });
        }

        button.addEventListener('click', function () {
            var current = ++request;
            status.replaceChildren(alertBox('Vorschau wird erstellt …', 'info'));
            meta.hidden = true;
            frame.hidden = true;
            frame.srcdoc = '';
            if (window.UIkit) window.UIkit.modal(modal).show();
            editorBody().then(function (body) {
                var data = new FormData(form);
                data.set('body', body);
                return fetch(button.dataset.previewUrl, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
            }).then(function (response) {
                return response.json().catch(function () { return { error: 'Die Vorschau konnte nicht erstellt werden.' }; });
            }).then(function (result) {
                if (current !== request) return;
                if (!result || result.error) {
                    status.replaceChildren(alertBox((result && result.error) || 'Die Vorschau konnte nicht erstellt werden.', 'danger'));
                    return;
                }
                status.replaceChildren.apply(status, (result.hints || []).map(function (hint) { return alertBox(hint, 'warning'); }));
                recipient.textContent = result.recipient || 'Kein Kundenansprechpartner ausgewählt';
                subject.textContent = result.subject || '';
                meta.hidden = false;
                // Links bleiben in der Vorschau ohne Funktion; sandbox="" sperrt Skripte.
                var style = '<meta charset="utf-8"><style>a{pointer-events:none;cursor:default}</style>';
                var html = String(result.html || '');
                frame.srcdoc = /<head[^>]*>/i.test(html) ? html.replace(/<head[^>]*>/i, function (head) { return head + style; }) : '<!doctype html><html><head>' + style + '</head><body>' + html + '</body></html>';
                frame.hidden = false;
            }).catch(function () {
                if (current !== request) return;
                status.replaceChildren(alertBox('Die Vorschau konnte nicht erstellt werden.', 'danger'));
            });
        });
    });
})();
