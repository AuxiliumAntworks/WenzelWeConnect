(function () {
    'use strict';
    if (!window.fetch || !window.FormData) return;
    document.querySelectorAll('form[data-tender-document-upload]').forEach(form => {
        if (form.dataset.tenderUploadReady === '1') return;
        form.dataset.tenderUploadReady = '1';
        let pending = false;
        let completed = false;
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (pending || completed) return;
            const body = new FormData(form);
            const buttons = Array.from(form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]'));
            const previous = buttons.map(button => button.disabled);
            let alert = form.querySelector('[data-tender-upload-error]');
            if (!alert) {
                alert = document.createElement('div');
                alert.className = 'uk-alert-danger';
                alert.setAttribute('role', 'alert');
                alert.setAttribute('tabindex', '-1');
                alert.dataset.tenderUploadError = '';
                form.prepend(alert);
            }
            alert.hidden = true;
            pending = true;
            form.setAttribute('aria-busy', 'true');
            buttons.forEach(button => { button.disabled = true; });
            try {
                const response = await fetch(form.action, {method: 'POST', body, credentials: 'same-origin', headers: {Accept: 'application/json'}});
                const isJson = (response.headers.get('Content-Type') || '').includes('application/json');
                const result = isJson ? await response.json() : null;
                if (!response.ok || !result || typeof result.redirect !== 'string') {
                    throw new Error(result && typeof result.error === 'string' ? result.error : 'Der Upload konnte nicht bestätigt werden. Bitte prüfen Sie den Dokumentstand vor einem erneuten Versuch.');
                }
                const target = new URL(result.redirect, window.location.href);
                if (target.origin !== window.location.origin) throw new Error('Ungültige Antwort beim Hochladen. Bitte den Dokumentstand prüfen.');
                completed = true;
                form.dispatchEvent(new CustomEvent('tender-document-uploaded', {bubbles: true}));
                window.location.assign(target.href);
            } catch (error) {
                alert.textContent = error instanceof Error ? error.message : 'Upload fehlgeschlagen. Bitte erneut prüfen.';
                alert.hidden = false;
                alert.focus();
            } finally {
                pending = false;
                form.removeAttribute('aria-busy');
                if (!completed) buttons.forEach((button, index) => { button.disabled = previous[index]; });
            }
        });
    });
})();
