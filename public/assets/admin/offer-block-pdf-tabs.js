(() => {
    'use strict';
    document.querySelectorAll('[data-block-pdf-tabs]').forEach(root => {
        const tabs = [...root.querySelectorAll('[data-pdf-tab]')];
        const activate = tab => {
            tabs.forEach(item => {
                const active = item === tab;
                item.setAttribute('aria-selected', String(active));
                item.tabIndex = active ? 0 : -1;
                if (active) item.setAttribute('aria-current', 'page');
                else item.removeAttribute('aria-current');
                document.getElementById(item.getAttribute('aria-controls')).hidden = !active;
            });
        };
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', event => {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                activate(tab);
            });
            tab.addEventListener('keydown', event => {
                let next;
                if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                else if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
                else if (event.key === 'Home') next = 0;
                else if (event.key === 'End') next = tabs.length - 1;
                else return;
                event.preventDefault();
                activate(tabs[next]);
                tabs[next].focus();
            });
        });
        root.querySelectorAll('[data-pdf-template-form]').forEach(form => {
            form.addEventListener('submit', async event => {
                event.preventDefault();
                const button = form.querySelector('[type=submit]');
                if (button.disabled) return;
                const status = form.querySelector('[data-pdf-template-status]');
                button.disabled = true;
                try {
                    const intro = form.elements.namedItem('intro_content');
                    if (intro && intro._wenzelEditorJS) {
                        await intro._wenzelEditorJS.isReady;
                        intro.value = JSON.stringify(await intro._wenzelEditorJS.save());
                    }
                    const response = await fetch(form.action, {
                        method: 'POST', body: new FormData(form), credentials: 'same-origin',
                        headers: { Accept: 'application/json' }
                    });
                    const result = await response.json();
                    if (!response.ok || !result.ok) throw new Error(result.message || 'Speichern fehlgeschlagen. Bitte Sitzung und Berechtigung prüfen.');
                    ['context', 'signature'].forEach(name => { form.elements.namedItem(name).value = result.form[name]; });
                    status.className = 'uk-alert-success';
                    status.textContent = result.message;
                } catch (error) {
                    status.className = 'uk-alert-danger';
                    status.textContent = error instanceof SyntaxError ? 'Speichern konnte nicht bestätigt werden. Bitte Sitzung und Berechtigung prüfen; Eingaben bleiben erhalten.' : error.message;
                } finally {
                    status.hidden = false;
                    button.disabled = false;
                }
            });
        });
    });
})();
