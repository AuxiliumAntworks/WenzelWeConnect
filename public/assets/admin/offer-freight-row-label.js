(() => {
    'use strict';
    document.querySelectorAll('[data-freight-row-label]').forEach(control => {
        const label = control.querySelector('[data-base-label]');
        const from = control.querySelector('input[type="checkbox"][name^="offer_row_from["]');
        const until = control.querySelector('input[type="checkbox"][name^="offer_row_until["]');
        if (!label || !from) return;
        const update = changed => {
            if (changed?.checked) {
                const other = changed === from ? until : from;
                if (other) other.checked = false;
            }
            const prefix = until?.checked ? 'bis ' : (from.checked ? 'ab ' : '');
            label.value = prefix + label.dataset.baseLabel;
            label.title = label.value;
        };
        from.addEventListener('change', () => update(from));
        until?.addEventListener('change', () => update(until));
        update();
    });
})();
