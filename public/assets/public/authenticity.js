(() => {
    'use strict';
    const root = document.querySelector('[data-authenticity]');
    if (!root) return;
    const mailForm = root.querySelector('[data-check-mail]');
    const fileForm = root.querySelector('[data-check-file]');
    const codeInput = root.querySelector('#check-code');
    const fileInput = root.querySelector('#check-file');
    const mailResult = root.querySelector('[data-mail-result]');
    const fileResult = root.querySelector('[data-file-result]');
    let fileRun = 0, mailRun = 0, worker = null;

    function status(element, message, variant = 'info') {
        element.replaceChildren();
        element.className = 'uk-margin-top uk-text-break wc-alert wc-alert--' + variant;
        element.hidden = false;
        const icon = document.createElement('span'); icon.setAttribute('aria-hidden', 'true'); icon.textContent = variant === 'success' ? '✓' : 'i';
        const content = document.createElement('div'); content.className = 'uk-width-expand';
        const p = document.createElement('p'); p.className = 'uk-margin-remove-top'; p.textContent = message; content.append(p); element.append(icon, content);
    }
    function details(element, values) {
        const list = document.createElement('dl'); list.className = 'uk-description-list uk-text-break';
        for (const [label, value] of values) {
            const dt = document.createElement('dt'), dd = document.createElement('dd');
            dt.textContent = label; dd.textContent = value; if (label === 'SHA-256') dd.className = 'wc-integrity-hash'; list.append(dt, dd);
        }
        element.lastElementChild.append(list);
    }
    async function verify(kind, value) {
        const response = await fetch('/check/verify', {
            method: 'POST', credentials: 'same-origin', cache: 'no-store',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
            body: new URLSearchParams({_csrf: root.dataset.csrf, kind, value})
        });
        if (response.status === 419) throw new Error('Die Sitzung ist abgelaufen. Bitte die Seite neu laden.');
        let data;
        try { data = await response.json(); } catch (_) { throw new Error('Die Prüfung ist derzeit nicht verfügbar. Bitte versuchen Sie es später erneut.'); }
        if (!response.ok || data.error) throw new Error(data.error || 'Die Prüfung ist derzeit nicht verfügbar.');
        if (!Array.isArray(data.matches)) throw new Error('Die Prüfung ist derzeit nicht verfügbar. Bitte versuchen Sie es später erneut.');
        return data.matches;
    }
    codeInput.addEventListener('input', () => { mailRun++; mailResult.hidden = true; mailForm.querySelector('button').disabled = false; });
    mailForm.addEventListener('submit', async event => {
        event.preventDefault();
        const code = codeInput.value.replace(/[\s-]/g, '').toUpperCase();
        if (!/^[A-F0-9]{32}$/.test(code)) { status(mailResult, 'Bitte den vollständigen Prüfcode aus der E-Mail eingeben.', 'warning'); return; }
        const run = ++mailRun, button = mailForm.querySelector('button'); button.disabled = true;
        status(mailResult, 'Der Versandnachweis wird geprüft …');
        try {
            const matches = await verify('mail', code);
            if (run !== mailRun) return;
            if (!matches.length) { status(mailResult, 'Kein Versandnachweis gefunden. Bitte Code und Prüfadresse kontrollieren. Das allein bedeutet nicht, dass die E-Mail gefälscht ist.', 'warning'); return; }
            const match = matches[0];
            status(mailResult, 'Versandnachweis gefunden. Bitte diese Angaben mit Ihrer E-Mail vergleichen.', 'success');
            const date = new Date(match.sent_at.replace(' ', 'T') + 'Z');
            details(mailResult, [['Unternehmen', match.company], ['Versanddatum', date.toLocaleString('de-AT', {timeZone: 'Europe/Vienna'}) + ' (Europe/Vienna)'], ['Betreff', match.subject], ['Absender', match.sender]]);
        } catch (error) { if (run === mailRun) status(mailResult, error.message, 'warning'); }
        finally { if (run === mailRun) button.disabled = false; }
    });
    fileInput.addEventListener('change', () => {
        fileRun++; if (worker) { worker.terminate(); worker = null; }
        fileResult.hidden = true; fileForm.querySelector('button').disabled = false;
    });
    fileForm.addEventListener('submit', async event => {
        event.preventDefault(); const file = fileInput.files[0]; if (!file) return;
        const run = ++fileRun, button = fileForm.querySelector('button'); button.disabled = true;
        status(fileResult, 'Fingerabdruck wird auf Ihrem Gerät berechnet …');
        try {
            const hash = await new Promise((resolve, reject) => {
                worker = new Worker(root.dataset.worker);
                worker.onmessage = event => {
                    if (event.data.hash) { worker.terminate(); worker = null; resolve(event.data.hash); }
                    else if (event.data.error) { worker.terminate(); worker = null; reject(new Error('Die Datei konnte nicht gelesen werden. Bitte erneut auswählen.')); }
                    else status(fileResult, 'Fingerabdruck wird auf Ihrem Gerät berechnet … ' + event.data.progress + ' %');
                };
                worker.onerror = () => { worker.terminate(); worker = null; reject(new Error('Die Dateiprüfung konnte nicht gestartet werden. Bitte die Seite neu laden.')); };
                worker.postMessage(file);
            });
            if (run !== fileRun) return;
            status(fileResult, 'Der Dateinachweis wird geprüft …');
            const matches = await verify('file', hash);
            if (run !== fileRun) return;
            if (!matches.length) { status(fileResult, 'Kein Dateinachweis gefunden. Die Datei ist möglicherweise noch nicht erfasst oder wurde nachträglich verändert. Das allein bedeutet nicht, dass sie gefälscht ist.', 'warning'); return; }
            status(fileResult, 'Datei stimmt exakt überein.', 'success');
            details(fileResult, [['Datei auf Ihrem Gerät', file.name], ['Bereitgestellt von', matches.map(match => match.company).join(', ')], ['SHA-256', hash]]);
        } catch (error) { if (run === fileRun) status(fileResult, error.message, 'warning'); }
        finally { if (run === fileRun) button.disabled = false; }
    });
})();
