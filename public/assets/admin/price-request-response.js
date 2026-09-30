(() => {
    'use strict';
    function money(raw) {
        const currency = /USD|\$/i.test(raw) ? 'USD' : (/CHF/i.test(raw) ? 'CHF' : 'EUR');
        let value = raw.replace(/EUR|USD|CHF|€|\$/gi, '').trim();
        if (!/^[0-9.,\s]+$/.test(value)) return null;
        value = value.replace(/\s/g, '');
        const comma = value.lastIndexOf(','), dot = value.lastIndexOf('.');
        if (comma >= 0 && dot >= 0) {
            value = comma > dot ? value.replace(/\./g, '').replace(/,/g, '.') : value.replace(/,/g, '');
        } else if (comma >= 0) {
            value = value.replace(/,/g, '.');
        } else if ((value.match(/\./g) || []).length > 1) {
            value = value.slice(0, dot).replace(/\./g, '') + value.slice(dot);
        }
        const amount = Number(value);
        return value && Number.isFinite(amount) && amount >= 0 ? {amount, currency} : null;
    }
    document.querySelectorAll('[data-price-response]').forEach(form => {
        if (form.dataset.priceResponseReady) return;
        form.dataset.priceResponseReady = '1';
        const mode = form.elements.response_price_mode;
        const total = form.elements.response_price;
        const fields = Array.from(form.querySelectorAll('[data-response-position]'));
        const hint = form.querySelector('[data-response-calculation]');
        const label = form.querySelector('[data-response-total-label]');
        let manualTotal = total.value;
        function update(fromPositions = false) {
            let sum = 0, currency = null, filled = 0, invalid = false;
            fields.forEach(field => {
                field.setCustomValidity('');
                if (!field.value.trim()) return;
                filled++;
                const parsed = money(field.value);
                if (!parsed || (currency !== null && parsed.currency !== currency)) {
                    invalid = true;
                    field.setCustomValidity('Bitte gültige, nicht negative Preise in derselben Währung eingeben.');
                    return;
                }
                currency = parsed.currency;
                sum += parsed.amount * Number(field.dataset.quantity);
            });
            invalid = invalid || !Number.isFinite(sum);
            const positions = mode.value === 'positions';
            total.readOnly = positions;
            label.textContent = positions ? 'Summe der Positionspreise' : 'Gesamtpreis';
            if (positions || fromPositions || !manualTotal) {
                total.value = filled && !invalid ? sum.toLocaleString('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' ' + currency : '';
                if (!positions) manualTotal = total.value;
            } else {
                total.value = manualTotal;
            }
            hint.textContent = invalid ? 'Bitte Preise und Währungen prüfen.' : filled
                ? `${filled} von ${fields.length} Positionspreisen erfasst · Summe aus Einzelpreis × Anzahl.`
                : positions ? 'Bitte Preise je Position eingeben.' : 'Gesamtpreis frei eingeben oder aus Positionspreisen berechnen lassen.';
        }
        total.addEventListener('input', () => {
            if (total.readOnly) return;
            manualTotal = total.value;
            const parsed = money(total.value);
            const quantity = fields.reduce((sum, field) => sum + Number(field.dataset.quantity), 0);
            if (parsed && quantity > 0) {
                const unit = (parsed.amount / quantity).toFixed(8).replace(/\.?0+$/, '') + ' ' + parsed.currency;
                fields.forEach(field => { field.value = unit; field.setCustomValidity(''); });
            } else if (!total.value.trim()) {
                fields.forEach(field => { field.value = ''; field.setCustomValidity(''); });
            }
            hint.textContent = 'Positionswerte dienen nur der internen Aufteilung. Im Angebot gilt ausschließlich der Gesamtpreis für die gesamte Leistung.';
        });
        fields.forEach(field => field.addEventListener('input', () => update(true)));
        mode.addEventListener('change', () => update(true));
        update();
    });
})();
