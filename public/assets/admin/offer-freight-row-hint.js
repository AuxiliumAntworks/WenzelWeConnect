// Nutzerentscheidung 12.11.2026: Spalte „Hinweis“ der Angebotsmatrix nachträglich ergänzen.
// Die Schaltfläche blendet die Spalte ein; Prüfung wie serverseitig (FreightMatrixRowHint::error).
(() => {
    'use strict';
    const form = document.getElementById('customerMatrixForm');
    const add = document.querySelector('[data-matrix-hint-add]');
    if (!form) return;
    const inputs = () => [...form.querySelectorAll('[data-matrix-hint-input]')];
    const columns = () => [...form.querySelectorAll('[data-matrix-hint-col]')];
    const MAX = 500;

    // scrollIntoView ignores the sticky first column: place the field start right next to it.
    function reveal(input) {
        input.scrollIntoView({block: 'center', inline: 'nearest', behavior: 'auto'});
        const scroller = input.closest('.w-customer-matrix-scroll');
        const sticky = input.closest('tr')?.querySelector('.w-matrix-row-cell');
        if (scroller && sticky) {
            scroller.scrollLeft += input.getBoundingClientRect().left - sticky.getBoundingClientRect().right - 8;
        }
        input.focus({preventScroll: true});
    }
    function showColumn() {
        columns().forEach(cell => { cell.hidden = false; });
        if (add) add.hidden = true;
    }
    function message(value) {
        const text = value.replace(/\s+/g, ' ').trim();
        if (text.length > MAX) return `Hinweis ist länger als ${MAX} Zeichen.`;
        if (/[<>\u0000-\u001f\u007f]/.test(text)) return 'Hinweis enthält unzulässige Zeichen (< >).';
        return '';
    }
    function mark(input, text) {
        const error = document.getElementById(`${input.id}-error`);
        if (error) { error.textContent = text; error.hidden = !text; }
        if (text) {
            input.setAttribute('aria-invalid', 'true');
            if (error) input.setAttribute('aria-describedby', error.id);
        } else {
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
        }
        return !text;
    }
    function validate(focus) {
        let first = null;
        inputs().forEach(input => {
            if (!mark(input, message(input.value)) && !first) first = input;
        });
        if (first) {
            showColumn();
            if (focus) reveal(first);
        }
        return !first;
    }

    if (add) {
        add.querySelector('[data-matrix-hint-add-button]')?.addEventListener('click', () => {
            showColumn();
            const target = inputs()[0];
            if (target) reveal(target);
        });
    }
    // Restored drafts (after a server-side error) keep their hints visible and marked.
    if (inputs().some(input => input.value.trim() !== '')) showColumn();
    validate(false);
    form.addEventListener('input', event => {
        if (event.target.matches?.('[data-matrix-hint-input]') && event.target.getAttribute('aria-invalid') === 'true') {
            mark(event.target, message(event.target.value));
        }
    });
    form.addEventListener('submit', event => {
        const action = event.submitter?.value || form.querySelector('[name="action"]')?.value || '';
        if (!/^(save_offer_matrix|finish_offer_matrix)/.test(action)) return;
        if (!validate(true)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    });
})();
