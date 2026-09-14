(() => {
    'use strict';
    // datetime-local values are wall-clock times: calculate without browser timezone conversion.
    function oneHourLater(value) {
        if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) return '';
        const date = new Date(value + ':00Z');
        if (!Number.isFinite(date.getTime()) || date.toISOString().slice(0, 16) !== value) return '';
        date.setUTCHours(date.getUTCHours() + 1);
        return date.getUTCFullYear() <= 9999 ? date.toISOString().slice(0, 16) : '';
    }
    document.querySelectorAll('#leadEditorForm, [data-lead-master-form]').forEach(form => {
        const start = form.querySelector('[name="start_at"]');
        const end = form.querySelector('[name="end_at"]');
        if (!start || !end || start.dataset.endDefaultReady) return;
        start.dataset.endDefaultReady = '1';
        let automatic = !end.value || end.value === oneHourLater(start.value);
        let lastDefault = end.value;
        let updating = false;
        function update() {
            if (!automatic || (end.value && end.value !== lastDefault)) return;
            const value = oneHourLater(start.value);
            if (!value || !start.validity.valid) return;
            end.value = value;
            lastDefault = value;
            updating = true;
            end.dispatchEvent(new Event('input', {bubbles:true}));
            end.dispatchEvent(new Event('change', {bubbles:true}));
            updating = false;
        }
        function edited() {
            if (updating) return;
            automatic = end.value === '';
            lastDefault = end.value;
        }
        start.addEventListener('input', update);
        start.addEventListener('change', update);
        end.addEventListener('input', edited);
        end.addEventListener('change', edited);
        form.addEventListener('reset', () => {
            // Native reset restores values after the reset event.
            setTimeout(() => {
                automatic = !end.value || end.value === oneHourLater(start.value);
                lastDefault = end.value;
            }, 0);
        });
        // New leads already have a suggested start. Existing records stay unchanged on opening.
        if (form.getAttribute('id') === 'leadEditorForm' && form.querySelector('[name="id"]')?.value === '0' && !end.value) update();
    });
})();
