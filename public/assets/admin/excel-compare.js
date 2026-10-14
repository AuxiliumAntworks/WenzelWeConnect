(() => {
    'use strict';
    const form = document.getElementById('excel-compare-form');
    const result = document.getElementById('excel-compare-result');
    if (!form || !result) return;
    let busy = false;
    form.addEventListener('change', () => { result.replaceChildren(); });
    form.addEventListener('submit', async event => {
        if (busy) { event.preventDefault(); return; }
        if (event.submitter?.value === 'xlsx') return;
        event.preventDefault();
        const data = new FormData(form);
        data.set('output', 'preview');
        busy = true;
        form.setAttribute('aria-busy', 'true');
        const controls = Array.from(form.querySelectorAll('button, input[type="file"]'));
        controls.forEach(control => { control.disabled = true; });
        const status = document.createElement('p');
        status.textContent = 'Excel-Dateien werden verglichen …';
        result.replaceChildren(status);
        try {
            const response = await fetch(form.action, {method: 'POST', body: data, credentials: 'same-origin'});
            if (!response.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Der Vergleich wurde unterbrochen. Bitte Anmeldung und Uploadgrenzen prüfen.');
            }
            const payload = await response.json();
            if (typeof payload.html !== 'string') throw new Error('Der Vergleichsbericht konnte nicht geladen werden.');
            // Only server-rendered, escaped report markup; workbook data never becomes executable HTML.
            result.innerHTML = payload.html;
        } catch (error) {
            const alert = document.createElement('div');
            alert.className = 'uk-alert-danger';
            alert.setAttribute('role', 'alert');
            alert.textContent = error.message || 'Der Vergleich konnte nicht geladen werden.';
            result.replaceChildren(alert);
        } finally {
            busy = false;
            form.removeAttribute('aria-busy');
            controls.forEach(control => { control.disabled = false; });
        }
    });
})();
