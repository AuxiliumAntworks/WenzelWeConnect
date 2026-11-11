(() => {
    'use strict';
    document.querySelectorAll('[data-freight-row-label]').forEach(control => {
        const label = control.querySelector('[data-base-label]');
        const from = control.querySelector('input[type="checkbox"][name^="offer_row_from["]');
        const until = control.querySelector('input[type="checkbox"][name^="offer_row_until["]');
        // „je Lademittel“ (Nutzerentscheidung 10.11.2026): nur Zusatz in der Bezeichnung, unabhängig von Ab/Bis.
        const perUnit = control.querySelector('input[type="checkbox"][data-per-unit]');
        if (!label || !from) return;
        const update = changed => {
            if (changed?.checked) {
                const other = changed === from ? until : from;
                if (other) other.checked = false;
            }
            const prefix = until?.checked ? 'bis ' : (from.checked ? 'ab ' : '');
            label.value = prefix + label.dataset.baseLabel + (perUnit?.checked ? (label.dataset.perUnitSuffix || '') : '');
            label.title = label.value;
        };
        from.addEventListener('change', () => update(from));
        until?.addEventListener('change', () => update(until));
        perUnit?.addEventListener('change', () => update());
        update();
    });
})();
