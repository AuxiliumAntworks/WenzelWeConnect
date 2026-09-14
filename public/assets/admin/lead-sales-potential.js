(() => {
    'use strict';
    document.querySelectorAll('[data-lead-revenue]').forEach(input => {
        if (input.dataset.revenueReady) return;
        input.dataset.revenueReady = '1';
        function format(final = false) {
            const before = input.value;
            const cursor = input.selectionStart ?? before.length;
            const logicalCursor = before.slice(0, cursor).replace(/[.\s]/g, '').length;
            const raw = before.replace(/[.\s]/g, '');
            input.setCustomValidity('');
            if (raw === '') { input.value = ''; return; }
            if (!/^\d+(?:,\d*)?$/.test(raw)) {
                input.setCustomValidity('Bitte einen positiven Betrag eingeben, z. B. 25.000,00.'); return;
            }
            let [whole, fraction] = raw.split(',');
            if (whole.replace(/^0+/, '').length > 13 || (fraction ?? '').length > 2) {
                input.setCustomValidity('Höchstens 9.999.999.999.999,99 EUR und zwei Nachkommastellen.');
            }
            if (final && input.validity.valid) {
                whole = whole.replace(/^0+(?=\d)/, '');
                fraction = (fraction ?? '').padEnd(2, '0');
            }
            input.value = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (fraction === undefined ? '' : ',' + fraction);
            if (!final) {
                let position = 0, seen = 0;
                while (position < input.value.length && seen < logicalCursor) {
                    if (input.value[position] !== '.') seen++;
                    position++;
                }
                input.setSelectionRange(position, position);
            }
        }
        input.addEventListener('input', () => format());
        input.addEventListener('blur', () => format(true));
        input.form?.addEventListener('submit', () => format(true));
        input.addEventListener('beforeinput', event => {
            const start = input.selectionStart, end = input.selectionEnd;
            if (event.data === '.') {
                event.preventDefault(); input.setRangeText(',', start, end, 'end'); format();
            } else if (start === end && event.inputType === 'deleteContentBackward' && input.value[start - 1] === '.') {
                event.preventDefault(); input.setRangeText('', start - 2, start, 'end'); format();
            } else if (start === end && event.inputType === 'deleteContentForward' && input.value[start] === '.') {
                event.preventDefault(); input.setRangeText('', start, start + 2, 'end'); format();
            }
        });
        input.addEventListener('paste', event => {
            let text = event.clipboardData?.getData('text/plain');
            if (!text) return;
            text = text.trim().replace(/\s/g, '');
            // Accept decimal-point clipboard values too; typed grouping always stays German.
            if (/^\d+\.\d{1,2}$/.test(text)) text = text.replace('.', ',');
            else if (/^\d{1,3}(?:,\d{3})+\.\d{1,2}$/.test(text)) text = text.replace(/,/g, '').replace('.', ',');
            event.preventDefault();
            input.setRangeText(text, input.selectionStart, input.selectionEnd, 'end'); format();
        });
    });
})();
